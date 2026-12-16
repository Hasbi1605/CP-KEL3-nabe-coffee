<?php

namespace App\Services\Ai;

use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\Menu;
use App\Models\ReservationItem;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Ranking menu terbaik per cabang lewat service AI FastAPI (tugas 6.3).
 *
 * Laravel mengirim menu cabang + histori agregat anonim dari `reservation_items`
 * ke POST /forecast dan menormalisasi hasilnya untuk dashboard 6.4 / chatbot 6.2.
 * Hasil disinkronkan ke flag `menus.is_best_seller` (non-cold-start) dan di-cache
 * singkat agar hemat CPU/HTTP pada EC2 1 GiB RAM.
 */
class MenuForecastService
{
    public const HISTORY_LOOKBACK_DAYS = 30;

    public const CACHE_TTL_SECONDS = 300;

    public function __construct(private readonly AiServiceClient $client) {}

    public function rankingForBranch(Branch $branch, int $horizonDays = 7, bool $fresh = false): array
    {
        $horizonDays = max(1, min(30, $horizonDays));
        $cacheKey = $this->cacheKey($branch->id, $horizonDays);

        if (! $fresh && ! app()->runningUnitTests()) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                return $cached;
            }
        }

        $menus = Menu::query()
            ->where('branch_id', $branch->id)
            ->where('is_available', true)
            ->orderByDesc('is_best_seller')
            ->orderBy('id')
            ->get();

        $payload = [
            'branch_id' => $branch->id,
            'horizon_days' => $horizonDays,
            'menus' => $menus->map(fn (Menu $menu) => [
                'menu_id' => $menu->id,
                'is_best_seller' => (bool) $menu->is_best_seller,
            ])->values()->all(),
            'history' => $this->historyForBranch($branch),
        ];

        $response = $this->client->post('/forecast', $payload);

        if (is_array($response) && isset($response['ranking']) && is_array($response['ranking'])) {
            $normalized = $this->normalize($branch, $horizonDays, $response, 'ai_service');
            $this->syncBestSellerFlag($branch, $normalized);
            Cache::put($cacheKey, $normalized, self::CACHE_TTL_SECONDS);

            return $normalized;
        }

        return $this->coldStartFallback($branch, $horizonDays, $menus);
    }

    /**
     * Histori order harian per menu (30 hari terakhir, anonim) dari `reservation_items`.
     * Reservasi berstatus `canceled` dikecualikan agar permintaan tidak bias.
     *
     * @return array<int, array{menu_id: int, date: string, quantity: int}>
     */
    public function historyForBranch(Branch $branch): array
    {
        $since = today()->subDays(self::HISTORY_LOOKBACK_DAYS)->toDateString();
        $until = today()->toDateString();

        $rows = ReservationItem::query()
            ->join('reservations', 'reservation_items.reservation_id', '=', 'reservations.id')
            ->where('reservations.branch_id', $branch->id)
            ->where('reservations.status', '!=', ReservationStatus::Canceled->value)
            ->whereDate('reservations.reservation_date', '>=', $since)
            ->whereDate('reservations.reservation_date', '<=', $until)
            ->select([
                'reservation_items.menu_id',
                'reservations.reservation_date',
                DB::raw('SUM(reservation_items.quantity) as total_quantity'),
            ])
            ->groupBy('reservation_items.menu_id', 'reservations.reservation_date')
            ->orderBy('reservations.reservation_date')
            ->orderBy('reservation_items.menu_id')
            ->get();

        $history = [];
        foreach ($rows as $row) {
            $quantity = (int) $row->total_quantity;
            if ($quantity <= 0) {
                continue;
            }

            $history[] = [
                'menu_id' => (int) $row->menu_id,
                'date' => Carbon::parse($row->reservation_date)->toDateString(),
                'quantity' => $quantity,
            ];
        }

        return $history;
    }

    /**
     * Perbarui flag `is_best_seller` menu peringkat #1 cabang bila hasil forecasting
     * berasal dari histori nyata (bukan cold start).
     *
     * @param  array<string, mixed>  $result
     */
    private function syncBestSellerFlag(Branch $branch, array $result): void
    {
        if (($result['cold_start'] ?? true) === true) {
            return;
        }

        $topItem = $result['ranking'][0] ?? null;
        if (! is_array($topItem) || ! isset($topItem['menu_id'])) {
            return;
        }

        Menu::query()
            ->where('branch_id', $branch->id)
            ->where('id', (int) $topItem['menu_id'])
            ->where('is_best_seller', false)
            ->update(['is_best_seller' => true]);
    }

    private function cacheKey(int $branchId, int $horizonDays): string
    {
        return "ai:menu_forecast:{$branchId}:{$horizonDays}";
    }

    /**
     * @param  array<string, mixed>  $response
     * @return array<string, mixed>
     */
    private function normalize(Branch $branch, int $horizonDays, array $response, string $source): array
    {
        $ranking = [];
        foreach (array_slice($response['ranking'], 0, 5) as $index => $item) {
            if (! is_array($item) || ! isset($item['menu_id'])) {
                continue;
            }
            $ranking[] = [
                'rank' => (int) ($item['rank'] ?? $index + 1),
                'menu_id' => (int) $item['menu_id'],
                'score' => isset($item['score']) && is_numeric($item['score']) ? (float) $item['score'] : null,
                'forecast_next_period' => isset($item['forecast_next_period']) && is_numeric($item['forecast_next_period'])
                    ? (float) $item['forecast_next_period']
                    : null,
                'is_best_seller' => (bool) ($item['is_best_seller'] ?? false),
                'label' => is_string($item['label'] ?? null) ? $item['label'] : null,
                'suggested_stock' => isset($item['suggested_stock']) && is_numeric($item['suggested_stock'])
                    ? (int) $item['suggested_stock']
                    : null,
            ];
        }

        return [
            'branch_id' => $branch->id,
            'cold_start' => (bool) ($response['cold_start'] ?? empty($ranking)),
            'method' => is_string($response['method'] ?? null) ? $response['method'] : 'moving_average+exponential_smoothing',
            'horizon_days' => $horizonDays,
            'source' => $source,
            'ranking' => $ranking,
        ];
    }

    /**
     * @param  Collection<int, Menu>  $menus
     * @return array<string, mixed>
     */
    private function coldStartFallback(Branch $branch, int $horizonDays, $menus): array
    {
        $ranking = [];
        foreach ($menus->take(5) as $index => $menu) {
            $ranking[] = [
                'rank' => $index + 1,
                'menu_id' => $menu->id,
                'score' => null,
                'forecast_next_period' => null,
                'is_best_seller' => (bool) $menu->is_best_seller,
                'label' => $menu->is_best_seller ? 'Terlaris' : null,
                'suggested_stock' => null,
            ];
        }

        return [
            'branch_id' => $branch->id,
            'cold_start' => true,
            'method' => 'admin_best_seller',
            'horizon_days' => $horizonDays,
            'source' => 'laravel_fallback',
            'ranking' => $ranking,
        ];
    }
}
