<?php

namespace App\Services\Admin;

use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Menu;
use App\Models\Reservation;
use App\Services\Ai\MenuForecastService;
use App\Services\Ai\NoShowScoreService;
use App\Services\QuotaService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Menyiapkan data dashboard analitik owner: ringkasan statistik, tren
 * reservasi, heatmap jam sibuk (QuotaService), ranking menu (6.3), dan
 * daftar risiko no-show (6.3). Semua query agregasi berada di service ini.
 */
class AnalyticsDashboardService
{
    private const NO_SHOW_SCAN_LIMIT = 15;

    private const HIGH_RISK_DISPLAY_LIMIT = 8;

    public function __construct(
        private readonly QuotaService $quotaService,
        private readonly MenuForecastService $menuForecastService,
        private readonly NoShowScoreService $noShowScoreService,
    ) {}

    /**
     * @return array{
     *     branches: Collection<int, Branch>,
     *     selectedBranch: ?Branch,
     *     summary: array{daily: int, weekly: int, monthly: int, high_risk: int, total_guests_today: int},
     *     trend: array{days: int, total: int, max_count: int, points: list<array{date: string, label: string, count: int, height_pct: int}>},
     *     heatmap: array{date: string, has_data: bool, slots: list<string>, rows: list<array{branch: Branch, cells: array<string, ?array{occupancy_pct: int, level: string, label: string, badge_variant: string, cell_class: string, booked_guests: int, estimated_walk_in: int, max_quota: int, remaining_quota: int, drilldown_url: string}>}>},
     *     menuForecast: array{branch_name: ?string, method: string, source: string, cold_start: bool, service_unavailable: bool, horizon_days: int, items: list<array{rank: int, name: string, category: string, forecast_next_period: ?float, suggested_stock: ?int, is_best_seller: bool}>},
     *     noShow: array{available: bool, model: ?string, trained_rows: int, scanned_count: int, total_high_risk: int, items: list<array{id: int, reservation_code: string, customer_name: string, customer_phone: string, branch_name: string, reservation_date: string, slot_time: string, guest_count: int, score: float, score_pct: int, risk_label: string, status_label: string, show_url: string}>},
     *     branchSummaries: list<array{branch: Branch, daily: int, weekly: int, monthly: int, guests_today: int}>
     * }
     */
    public function build(?int $branchId, int $periodDays, string $heatmapDate): array
    {
        $branches = Branch::query()->orderBy('name')->get();
        $selectedBranch = $branchId !== null ? $branches->firstWhere('id', $branchId) : null;

        $today = today();
        // Samakan definisi 7 hari & 30 hari terakhir dengan Dashboard operasional
        // dan grafik tren agar angka antar halaman admin konsisten.
        $weekStart = $today->copy()->subDays(6);
        $weekEnd = $today->copy();
        $monthStart = $today->copy()->subDays(29);
        $monthEnd = $today->copy();

        $daily = $this->activeReservationsQuery($branchId)
            ->whereDate('reservation_date', $today)
            ->count();

        $weekly = $this->activeReservationsBetween($branchId, $weekStart, $weekEnd)->count();

        $monthly = $this->activeReservationsBetween($branchId, $monthStart, $monthEnd)->count();

        $guestsToday = (int) $this->activeReservationsQuery($branchId)
            ->whereDate('reservation_date', $today)
            ->sum('guest_count');

        $noShow = $this->buildNoShowRisks($branchId);

        return [
            'branches' => $branches,
            'selectedBranch' => $selectedBranch,
            'summary' => [
                'daily' => $daily,
                'weekly' => $weekly,
                'monthly' => $monthly,
                'high_risk' => $noShow['total_high_risk'],
                'total_guests_today' => $guestsToday,
            ],
            'trend' => $this->buildTrend($branchId, $periodDays, $today),
            'heatmap' => $this->buildHeatmap($branches, $selectedBranch, $branchId, $heatmapDate),
            'menuForecast' => $this->buildMenuForecast($branches, $selectedBranch, $periodDays),
            'noShow' => $noShow,
            'branchSummaries' => $this->buildBranchSummaries(
                $selectedBranch !== null ? collect([$selectedBranch]) : $branches,
                $today,
                $weekStart,
                $weekEnd,
                $monthStart,
                $monthEnd,
            ),
        ];
    }

    /**
     * Ringkasan operasional untuk halaman `/admin/dashboard` dengan definisi
     * status aktif, pending, risiko no-show, dan rentang tanggal yang selaras
     * dengan halaman Analitik.
     *
     * @return array{
     *     stats: list<array{label: string, value: int|string, detail: string}>,
     *     branchRows: list<array{name: string, today: int, week: int, month: int}>,
     *     hasReservations: bool
     * }
     */
    public function buildOperationalOverview(?int $branchId, bool $scopeToSingleBranch = false): array
    {
        if ($scopeToSingleBranch && $branchId === null) {
            return [
                'stats' => $this->formatOperationalStats(0, 0, 0, 0, ['available' => true, 'items' => []]),
                'branchRows' => [],
                'hasReservations' => false,
            ];
        }

        $branches = Branch::query()
            ->when($branchId !== null, fn (Builder $query) => $query->where('id', $branchId))
            ->orderBy('name')
            ->get();

        $today = today();
        $sevenDaysStart = $today->copy()->subDays(6);
        $thirtyDaysStart = $today->copy()->subDays(29);

        $daily = $this->activeReservationsQuery($branchId)
            ->whereDate('reservation_date', $today)
            ->count();

        $guestsToday = (int) $this->activeReservationsQuery($branchId)
            ->whereDate('reservation_date', $today)
            ->sum('guest_count');

        $pending = Reservation::query()
            ->needsAction()
            ->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId))
            ->count();

        $lastSevenDays = $this->activeReservationsBetween($branchId, $sevenDaysStart, $today)->count();

        $noShow = $this->buildNoShowRisks($branchId);

        $branchSummaries = $this->buildBranchSummaries(
            $branches,
            $today,
            $sevenDaysStart,
            $today,
            $thirtyDaysStart,
            $today,
        );

        $branchRows = array_map(static fn (array $row): array => [
            'name' => $row['branch']->name,
            'today' => $row['daily'],
            'week' => $row['weekly'],
            'month' => $row['monthly'],
        ], $branchSummaries);

        $hasReservations = Reservation::query()
            ->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId))
            ->exists();

        return [
            'stats' => $this->formatOperationalStats($daily, $guestsToday, $pending, $lastSevenDays, $noShow),
            'branchRows' => $branchRows,
            'hasReservations' => $hasReservations,
        ];
    }

    /**
     * @param  array{available: bool, items: list<array<string, mixed>>}  $noShow
     * @return list<array{label: string, value: int|string, detail: string}>
     */
    private function formatOperationalStats(
        int $daily,
        int $guestsToday,
        int $pending,
        int $lastSevenDays,
        array $noShow,
    ): array {
        return [
            [
                'label' => 'Reservasi hari ini',
                'value' => $daily,
                'detail' => $guestsToday > 0 ? "{$guestsToday} tamu terjadwal hari ini" : 'Kunjungan terjadwal',
            ],
            [
                'label' => 'Pending',
                'value' => $pending,
                'detail' => 'Menunggu konfirmasi',
            ],
            [
                'label' => '7 hari terakhir',
                'value' => $lastSevenDays,
                'detail' => 'Berdasarkan tanggal kunjungan',
            ],
            [
                'label' => 'Risiko no-show tinggi',
                'value' => $noShow['available'] ? count($noShow['items']) : '—',
                'detail' => $noShow['available'] ? 'Perlu konfirmasi H-1' : 'Layanan skor AI belum aktif',
            ],
        ];
    }

    /**
     * @return Builder<Reservation>
     */
    private function activeReservationsQuery(?int $branchId): Builder
    {
        return Reservation::query()
            ->where('status', '!=', ReservationStatus::Canceled->value)
            ->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId));
    }

    /**
     * @return Builder<Reservation>
     */
    private function activeReservationsBetween(?int $branchId, Carbon $start, Carbon $end): Builder
    {
        return $this->activeReservationsQuery($branchId)
            ->whereDate('reservation_date', '>=', $start->toDateString())
            ->whereDate('reservation_date', '<=', $end->toDateString());
    }

    /**
     * @return array{days: int, total: int, max_count: int, points: list<array{date: string, label: string, count: int, height_pct: int}>}
     */
    private function buildTrend(?int $branchId, int $periodDays, Carbon $today): array
    {
        $start = $today->copy()->subDays($periodDays - 1);

        $rows = $this->activeReservationsBetween($branchId, $start, $today)
            ->select(DB::raw('DATE(reservation_date) as day'), DB::raw('COUNT(*) as total'))
            ->groupBy('day')
            ->pluck('total', 'day');

        $points = [];
        $maxCount = 0;
        $total = 0;

        foreach (CarbonPeriod::create($start, $today) as $date) {
            $key = $date->format('Y-m-d');
            $count = (int) ($rows[$key] ?? 0);
            $maxCount = max($maxCount, $count);
            $total += $count;

            $points[] = [
                'date' => $key,
                'label' => $periodDays === 7 ? $date->translatedFormat('D d') : $date->format('d/m'),
                'count' => $count,
                'height_pct' => 0,
            ];
        }

        if ($maxCount > 0) {
            foreach ($points as $index => $point) {
                $points[$index]['height_pct'] = $point['count'] > 0
                    ? max(10, (int) round(($point['count'] / $maxCount) * 100))
                    : 4;
            }
        }

        return [
            'days' => $periodDays,
            'total' => $total,
            'max_count' => $maxCount,
            'points' => $points,
        ];
    }

    /**
     * @param  Collection<int, Branch>  $branches
     * @return array{date: string, has_data: bool, slots: list<string>, rows: list<array{branch: Branch, cells: array<string, ?array{occupancy_pct: int, level: string, label: string, badge_variant: string, cell_class: string, booked_guests: int, estimated_walk_in: int, max_quota: int, remaining_quota: int, drilldown_url: string}>}>}
     */
    private function buildHeatmap(Collection $branches, ?Branch $selectedBranch, ?int $branchId, string $heatmapDate): array
    {
        $slots = CapacitySlot::query()
            ->whereDate('date', $heatmapDate)
            ->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId))
            ->orderBy('start_time')
            ->get();

        $slotLabels = $slots
            ->map(fn (CapacitySlot $slot) => substr((string) $slot->start_time, 0, 5))
            ->unique()
            ->values()
            ->all();

        $availabilityBySlot = $this->quotaService->checkAvailabilityBatch($slots);
        $slotsByBranch = $slots->groupBy('branch_id');
        $targetBranches = $selectedBranch !== null ? collect([$selectedBranch]) : $branches;

        $rows = [];

        foreach ($targetBranches as $branch) {
            $branchSlots = ($slotsByBranch->get($branch->id) ?? collect())
                ->keyBy(fn (CapacitySlot $slot) => substr((string) $slot->start_time, 0, 5));

            $cells = [];

            foreach ($slotLabels as $timeLabel) {
                $slot = $branchSlots->get($timeLabel);

                if ($slot === null) {
                    $cells[$timeLabel] = null;

                    continue;
                }

                $availability = $availabilityBySlot[$slot->id] ?? $this->quotaService->checkAvailability($slot);
                $occupancyPct = min(100, max(0, (int) round(((float) $availability['density']) * 100)));
                $classification = $availability['is_closed']
                    ? ['level' => 'closed', 'label' => 'Tutup', 'badge_variant' => 'grey', 'cell_class' => 'bg-grey text-grey-ink border-line']
                    : $this->classifyOccupancy($occupancyPct);

                $cells[$timeLabel] = [
                    'occupancy_pct' => $occupancyPct,
                    'level' => $classification['level'],
                    'label' => $classification['label'],
                    'badge_variant' => $classification['badge_variant'],
                    'cell_class' => $classification['cell_class'],
                    'booked_guests' => (int) $availability['booked_guests'],
                    'estimated_walk_in' => (int) $availability['estimated_walk_in'],
                    'max_quota' => (int) $availability['max_quota'],
                    'remaining_quota' => (int) $availability['remaining_quota'],
                    'drilldown_url' => route('admin.reservations.index', [
                        'date' => $heatmapDate,
                        'branch_id' => $branch->id,
                        'capacity_slot_id' => $slot->id,
                    ]),
                ];
            }

            $rows[] = [
                'branch' => $branch,
                'cells' => $cells,
            ];
        }

        return [
            'date' => $heatmapDate,
            'has_data' => count($slotLabels) > 0 && count($rows) > 0,
            'slots' => $slotLabels,
            'rows' => $rows,
        ];
    }

    /**
     * Selaras dengan ambang kepadatan SlotAvailabilityService pada form reservasi:
     * Ramai (>70%), Sedang (41–70%), Sepi (≤40%).
     *
     * @return array{level: string, label: string, badge_variant: string, cell_class: string}
     */
    private function classifyOccupancy(int $occupancyPct): array
    {
        if ($occupancyPct > 70) {
            return [
                'level' => 'high',
                'label' => 'Ramai',
                'badge_variant' => 'blush',
                'cell_class' => 'bg-blush text-blush-ink border-red/20',
            ];
        }

        if ($occupancyPct > 40) {
            return [
                'level' => 'medium',
                'label' => 'Sedang',
                'badge_variant' => 'gold',
                'cell_class' => 'bg-gold text-gold-ink border-gold-ink/20',
            ];
        }

        return [
            'level' => 'low',
            'label' => 'Sepi',
            'badge_variant' => 'sage',
            'cell_class' => 'bg-sage text-sage-ink border-sage-ink/20',
        ];
    }

    /**
     * @param  Collection<int, Branch>  $branches
     * @return array{branch_name: ?string, method: string, source: string, cold_start: bool, service_unavailable: bool, horizon_days: int, items: list<array{rank: int, name: string, category: string, forecast_next_period: ?float, suggested_stock: ?int, is_best_seller: bool}>}
     */
    private function buildMenuForecast(Collection $branches, ?Branch $selectedBranch, int $periodDays): array
    {
        $horizonDays = $periodDays === 30 ? 30 : 7;

        if ($selectedBranch !== null) {
            return $this->buildSingleBranchMenuForecast($selectedBranch, $horizonDays);
        }

        if ($branches->isEmpty()) {
            return [
                'branch_name' => null,
                'method' => 'admin_best_seller',
                'source' => 'laravel_fallback',
                'cold_start' => true,
                'service_unavailable' => true,
                'horizon_days' => $horizonDays,
                'items' => [],
            ];
        }

        // Mode "Semua cabang": gabungkan hasil forecast semua cabang per nama menu unik
        // alih-alih diam-diam hanya menampilkan cabang pertama.
        $aggregated = [];
        $allColdStart = true;
        $method = 'admin_best_seller';
        $source = 'laravel_fallback';

        $allServiceUnavailable = true;

        foreach ($branches as $branch) {
            $branchResult = $this->buildSingleBranchMenuForecast($branch, $horizonDays);

            if (! $branchResult['service_unavailable']) {
                $allServiceUnavailable = false;
            }
            if (! $branchResult['cold_start']) {
                $allColdStart = false;
                $method = $branchResult['method'];
                $source = $branchResult['source'];
            } elseif (! $branchResult['service_unavailable']) {
                $source = $branchResult['source'];
                $method = $branchResult['method'];
            }

            foreach ($branchResult['items'] as $entry) {
                $key = mb_strtolower(trim($entry['name']));

                if (! isset($aggregated[$key])) {
                    $aggregated[$key] = [
                        'name' => $entry['name'],
                        'category' => $entry['category'],
                        'forecast_next_period' => $entry['forecast_next_period'],
                        'suggested_stock' => $entry['suggested_stock'],
                        'is_best_seller' => $entry['is_best_seller'],
                        'best_rank' => $entry['rank'],
                    ];

                    continue;
                }

                if ($entry['forecast_next_period'] !== null) {
                    $aggregated[$key]['forecast_next_period'] = round(
                        (float) ($aggregated[$key]['forecast_next_period'] ?? 0.0) + $entry['forecast_next_period'],
                        2
                    );
                }
                if ($entry['suggested_stock'] !== null) {
                    $aggregated[$key]['suggested_stock'] = (int) ($aggregated[$key]['suggested_stock'] ?? 0) + $entry['suggested_stock'];
                }
                $aggregated[$key]['is_best_seller'] = $aggregated[$key]['is_best_seller'] || $entry['is_best_seller'];
                $aggregated[$key]['best_rank'] = min($aggregated[$key]['best_rank'], $entry['rank']);
            }
        }

        $ranked = array_values($aggregated);
        usort($ranked, static function (array $a, array $b): int {
            $hasA = $a['forecast_next_period'] !== null ? 1 : 0;
            $hasB = $b['forecast_next_period'] !== null ? 1 : 0;
            if ($hasA !== $hasB) {
                return $hasB <=> $hasA;
            }
            if ($hasA === 1 && $a['forecast_next_period'] !== $b['forecast_next_period']) {
                return $b['forecast_next_period'] <=> $a['forecast_next_period'];
            }
            if ($a['is_best_seller'] !== $b['is_best_seller']) {
                return ($b['is_best_seller'] ? 1 : 0) <=> ($a['is_best_seller'] ? 1 : 0);
            }
            if ($a['best_rank'] !== $b['best_rank']) {
                return $a['best_rank'] <=> $b['best_rank'];
            }

            return strcasecmp($a['name'], $b['name']);
        });

        $items = [];
        foreach (array_slice($ranked, 0, 5) as $idx => $entry) {
            $items[] = [
                'rank' => $idx + 1,
                'name' => $entry['name'],
                'category' => $entry['category'],
                'forecast_next_period' => $entry['forecast_next_period'],
                'suggested_stock' => $entry['suggested_stock'],
                'is_best_seller' => $entry['is_best_seller'],
            ];
        }

        return [
            'branch_name' => 'Semua cabang',
            'method' => $method,
            'source' => $source,
            'cold_start' => $allColdStart,
            'service_unavailable' => $allServiceUnavailable,
            'horizon_days' => $horizonDays,
            'items' => $items,
        ];
    }

    /**
     * @return array{branch_name: string, method: string, source: string, cold_start: bool, service_unavailable: bool, horizon_days: int, items: list<array{rank: int, name: string, category: string, forecast_next_period: ?float, suggested_stock: ?int, is_best_seller: bool}>}
     */
    private function buildSingleBranchMenuForecast(Branch $targetBranch, int $horizonDays): array
    {
        $forecast = $this->menuForecastService->rankingForBranch($targetBranch, $horizonDays);
        $topRanking = array_slice($forecast['ranking'] ?? [], 0, 5);

        $menuIds = array_column($topRanking, 'menu_id');
        $menus = $menuIds !== []
            ? Menu::query()->whereIn('id', $menuIds)->get()->keyBy('id')
            : collect();

        $items = [];

        foreach ($topRanking as $entry) {
            $menu = $menus->get($entry['menu_id']);

            if ($menu === null) {
                continue;
            }

            $items[] = [
                'rank' => (int) $entry['rank'],
                'name' => $menu->name,
                'category' => Menu::CATEGORY_LABELS[$menu->category] ?? $menu->category,
                'forecast_next_period' => isset($entry['forecast_next_period']) ? (float) $entry['forecast_next_period'] : null,
                'suggested_stock' => isset($entry['suggested_stock']) ? (int) $entry['suggested_stock'] : null,
                'is_best_seller' => (bool) ($entry['is_best_seller'] ?? false),
            ];
        }

        $source = (string) ($forecast['source'] ?? 'laravel_fallback');

        return [
            'branch_name' => $targetBranch->name,
            'method' => (string) ($forecast['method'] ?? 'admin_best_seller'),
            'source' => $source,
            'cold_start' => (bool) ($forecast['cold_start'] ?? true),
            'service_unavailable' => $source !== 'ai_service',
            'horizon_days' => $horizonDays,
            'items' => $items,
        ];
    }

    /**
     * @return array{available: bool, model: ?string, trained_rows: int, scanned_count: int, total_high_risk: int, items: list<array{id: int, reservation_code: string, customer_name: string, customer_phone: string, branch_name: string, reservation_date: string, slot_time: string, guest_count: int, score: float, score_pct: int, risk_label: string, status_label: string, show_url: string}>}
     */
    private function buildNoShowRisks(?int $branchId): array
    {
        $candidates = Reservation::query()
            ->with(['customer', 'branch', 'capacitySlot', 'payment'])
            ->whereIn('status', [
                ReservationStatus::Pending->value,
                ReservationStatus::Confirmed->value,
                ReservationStatus::Rescheduled->value,
            ])
            ->whereDate('reservation_date', '>=', today()->toDateString())
            ->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId))
            ->orderBy('reservation_date')
            ->orderBy('id')
            ->limit(self::NO_SHOW_SCAN_LIMIT)
            ->get();

        if ($candidates->isEmpty()) {
            return [
                'available' => true,
                'model' => null,
                'trained_rows' => 0,
                'scanned_count' => 0,
                'total_high_risk' => 0,
                'items' => [],
            ];
        }

        $training = $this->noShowScoreService->trainingRowsForBranch($branchId);
        $historyMap = $this->noShowScoreService->buildCustomerHistoryMap($candidates->pluck('customer_id'));
        $batch = $this->noShowScoreService->scoreBatch($candidates, $training, $historyMap);

        $items = [];
        $available = $batch['available'];
        $model = null;
        $trainedRows = 0;

        foreach ($candidates as $reservation) {
            $result = $batch['scores'][$reservation->id] ?? null;
            if ($result === null) {
                continue;
            }

            if ($model === null) {
                $model = $result['model'] ?? null;
                $trainedRows = (int) ($result['trained_rows'] ?? 0);
            }

            $riskLabel = strtolower((string) ($result['risk_label'] ?? 'rendah'));
            $score = (float) ($result['score'] ?? 0.0);

            if ($riskLabel !== 'tinggi' && $score <= 0.60) {
                continue;
            }

            $items[] = [
                'id' => $reservation->id,
                'reservation_code' => $reservation->reservation_code,
                'customer_name' => $reservation->customer?->name ?? '-',
                'customer_phone' => $reservation->customer?->phone ?? '-',
                'branch_name' => $reservation->branch?->name ?? '-',
                'reservation_date' => $reservation->reservation_date->translatedFormat('d M Y'),
                'slot_time' => $reservation->capacitySlot
                    ? substr((string) $reservation->capacitySlot->start_time, 0, 5)
                    : '-',
                'guest_count' => (int) $reservation->guest_count,
                'score' => $score,
                'score_pct' => (int) round($score * 100),
                'risk_label' => ucfirst($riskLabel),
                'status_label' => $reservation->status->label(),
                'show_url' => route('admin.reservations.show', $reservation),
            ];
        }

        usort($items, static fn (array $a, array $b) => $b['score'] <=> $a['score']);

        return [
            'available' => $available,
            'model' => $model,
            'trained_rows' => $trainedRows,
            'scanned_count' => $candidates->count(),
            'total_high_risk' => count($items),
            'items' => array_slice($items, 0, self::HIGH_RISK_DISPLAY_LIMIT),
        ];
    }

    /**
     * @param  Collection<int, Branch>  $branches
     * @return list<array{branch: Branch, daily: int, weekly: int, monthly: int, guests_today: int}>
     */
    private function buildBranchSummaries(
        Collection $branches,
        Carbon $today,
        Carbon $weekStart,
        Carbon $weekEnd,
        Carbon $monthStart,
        Carbon $monthEnd,
    ): array {
        if ($branches->isEmpty()) {
            return [];
        }

        $branchIds = $branches->pluck('id')->all();

        $dailyCounts = $this->activeReservationsQuery(null)
            ->whereIn('branch_id', $branchIds)
            ->whereDate('reservation_date', $today)
            ->select('branch_id', DB::raw('COUNT(*) as total'), DB::raw('COALESCE(SUM(guest_count), 0) as guests'))
            ->groupBy('branch_id')
            ->get()
            ->keyBy('branch_id');

        $weeklyCounts = $this->activeReservationsBetween(null, $weekStart, $weekEnd)
            ->whereIn('branch_id', $branchIds)
            ->select('branch_id', DB::raw('COUNT(*) as total'))
            ->groupBy('branch_id')
            ->pluck('total', 'branch_id');

        $monthlyCounts = $this->activeReservationsBetween(null, $monthStart, $monthEnd)
            ->whereIn('branch_id', $branchIds)
            ->select('branch_id', DB::raw('COUNT(*) as total'))
            ->groupBy('branch_id')
            ->pluck('total', 'branch_id');

        $summaries = [];

        foreach ($branches as $branch) {
            $todayRow = $dailyCounts->get($branch->id);

            $summaries[] = [
                'branch' => $branch,
                'daily' => (int) ($todayRow?->total ?? 0),
                'weekly' => (int) ($weeklyCounts[$branch->id] ?? 0),
                'monthly' => (int) ($monthlyCounts[$branch->id] ?? 0),
                'guests_today' => (int) ($todayRow?->guests ?? 0),
            ];
        }

        return $summaries;
    }
}
