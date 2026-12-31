<?php

namespace App\Http\Controllers\Reservation;

use App\Enums\MenuCategory;
use App\Enums\PromotionKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reservation\StoreReservationRequest;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Services\Branch\BranchCatalog;
use App\Services\Menu\MenuCatalogService;
use App\Services\Payment\PaymentSettingsService;
use App\Services\Promotion\PromotionService;
use App\Services\Reservation\Contracts\ReservationCreatorInterface;
use App\Services\Reservation\Contracts\SlotAlternativeServiceInterface;
use App\Services\Reservation\Contracts\SlotAvailabilityServiceInterface;
use App\Services\Seo\StructuredDataBuilder;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReservationController extends Controller
{
    public function __construct(
        private SlotAvailabilityServiceInterface $slotAvailability,
        private SlotAlternativeServiceInterface $slotAlternatives,
        private ReservationCreatorInterface $reservationCreator,
        private MenuCatalogService $menuCatalog,
        private PromotionService $promotions,
        private BranchCatalog $branchCatalog,
    ) {}

    public function create(Request $request, PaymentSettingsService $settings, StructuredDataBuilder $structuredData): View
    {
        $branches = $this->branchCatalog->all();
        $promotion = $this->requestedPromotion($request);
        // Promo yang hanya ada di satu cabang langsung memilih cabang itu.
        $requestedBranch = $request->query('branch')
            ?? (count($promotion['branches'] ?? []) === 1 ? (string) $promotion['branches'][0]->id : null);
        $selectedBranchId = null;

        if ($branches->isNotEmpty()) {
            $oldBranchId = old('branch_id');
            if ($oldBranchId && $branches->contains('id', (int) $oldBranchId)) {
                $selectedBranchId = (int) $oldBranchId;
            } elseif (is_string($requestedBranch) && $requestedBranch !== '') {
                // Pre-select hanya bila ?branch= valid (deep-link dari /menu atau chatbot).
                // Tanpa old('branch_id') dan tanpa ?branch= yang cocok, cabang dibiarkan
                // belum dipilih agar pembeli memilih sendiri (issue #104).
                $matched = $branches->first(function (Branch $branch) use ($requestedBranch): bool {
                    return (string) $branch->id === (string) $requestedBranch
                        || str_contains(strtolower($branch->name), strtolower((string) $requestedBranch));
                });
                $selectedBranchId = $matched?->id;
            }
        }

        $defaultGuests = filter_var($request->query('guests'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 200, 'default' => 2],
        ]);
        $initialGuests = max(1, (int) old('guests', $defaultGuests));
        $requestedDate = is_string($request->query('date')) ? trim((string) $request->query('date')) : null;
        if ($requestedDate !== null && (
            ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $requestedDate)
            || $requestedDate < today()->toDateString()
            || Carbon::createFromFormat('Y-m-d', $requestedDate)->toDateString() !== $requestedDate
        )) {
            $requestedDate = null;
        }
        [$initialDate, $initialSlots] = $this->resolveInitialDateAndSlots($selectedBranchId, $initialGuests, $requestedDate);
        $requestedTime = $request->query('time');
        $initialTime = is_string($requestedTime) && ($requestedDate !== null || ! $request->has('date'))
            && collect($initialSlots)->contains(fn (array $slot) => $slot['time'] === $requestedTime && $slot['is_available'])
            ? $requestedTime
            : '';
        $initialAlternatives = ($selectedBranchId && $initialSlots === [] && $this->hasElapsedTodaySlots($selectedBranchId, $initialDate))
            ? $this->slotAlternatives->getAlternatives($selectedBranchId, $initialDate, '', $initialGuests)
            : [];

        $ticket = null;
        if ((int) $request->query('step') === 6 && session()->has('reservation_ticket')) {
            $ticket = session('reservation_ticket');
        }

        $initialStep = $this->resolveInitialStep($ticket !== null);

        $branchPayload = $branches->map(fn (Branch $branch): array => [
            'id' => $branch->id,
            'name' => $branch->name,
            'address' => $branch->address,
            'hours' => $this->formatHours($branch->opens_at, $branch->closes_at),
            'admin_whatsapp' => $branch->admin_whatsapp,
        ])->values()->all();

        // Urut per kategori supaya kopi, non-kopi, dan makanan tidak tercampur di daftar pre-order.
        $categoryOrder = array_flip(array_values(MenuCategory::options()));
        $menusByBranch = $this->promotions->bundleCatalog()
            ->concat($this->menuCatalog->catalog(forVisits: true))
            ->sortBy(fn (array $menu): int => $categoryOrder[$menu['category']] ?? -1)
            ->groupBy('branch_id')
            ->map(fn ($items) => $items->values()->all())
            ->all();

        // Hanya kirim field yang benar-benar dibaca script.blade.php agar payload JSON inline tetap ringkas.
        $scriptMenusByBranch = array_map(
            fn (array $items): array => array_map(fn (array $menu): array => array_filter([
                'id' => $menu['id'],
                'name' => $menu['name'],
                'category' => $menu['category'],
                'price' => $menu['price'],
                'sale' => $menu['sale'],
                'price_options' => $menu['price_options'] ?: null,
                'variant' => $menu['variant'] ?? null,
                'thumb_url' => $menu['thumb_url'] ?? $menu['image_url'] ?? null,
                'best_seller' => ! empty($menu['best_seller']) ? true : null,
                'promo' => ! empty($menu['promo']) ? true : null,
                'bundle' => ! empty($menu['bundle']) ? true : null,
                'from' => $menu['from'] ?? null,
                'until' => $menu['until'] ?? null,
                'discounts' => ! empty($menu['discounts']) ? $menu['discounts'] : null,
            ], fn (mixed $value): bool => $value !== null), $items),
            $menusByBranch
        );

        return view('reservations.create', [
            'branches' => $branches,
            'branchPayload' => $branchPayload,
            'menusByBranch' => $menusByBranch,
            'scriptMenusByBranch' => $scriptMenusByBranch,
            'selectedBranchId' => $selectedBranchId,
            'initialDate' => $initialDate,
            'initialGuests' => $initialGuests,
            'initialTime' => $initialTime,
            'dpRequired' => (bool) $settings->get('dp_required'),
            'initialSlots' => $initialSlots,
            'initialAlternatives' => $initialAlternatives,
            'promotion' => $promotion,
            'initialStep' => $initialStep,
            'ticket' => $ticket,
            'structuredData' => $structuredData->encode($structuredData->breadcrumbGraph('Reservasi Meja', route('reservation.create'))),
        ]);
    }

    /**
     * Promo dari tautan "Pesan promo ini", kalau masih berjalan dan bisa dipesan.
     *
     * @return array{title: string, is_bundle: bool, key: string, branches: list<Branch>}|null
     */
    private function requestedPromotion(Request $request): ?array
    {
        $promotion = $this->promotions->orderableNow()->firstWhere('id', $request->integer('promo'));
        $branches = $promotion === null ? [] : $this->promotions->branchesFor(collect([$promotion]))[$promotion->id];

        return $branches === [] ? null : [
            'title' => $promotion->title,
            'is_bundle' => $promotion->kind === PromotionKind::Bundle,
            'key' => 'promo:'.$promotion->id,
            'branches' => $branches,
        ];
    }

    public function slots(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'date' => ['required', 'date'],
            'guests' => ['nullable', 'integer', 'min:1', 'max:200'],
            'selected_time' => ['nullable', 'string', 'max:10'],
        ], [
            'branch_id.required' => 'Cabang wajib dipilih.',
            'branch_id.exists' => 'Cabang tidak ditemukan.',
            'date.required' => 'Tanggal kunjungan wajib diisi.',
            'date.date' => 'Format tanggal tidak valid.',
        ]);

        $branchId = (int) $validated['branch_id'];
        $date = Carbon::parse((string) $validated['date'])->toDateString();
        $guests = (int) ($validated['guests'] ?? 1);
        $selectedTime = $validated['selected_time'] ?? null;

        $slots = $this->slotAvailability->getSlotsForDate($branchId, $date, $guests);
        $isElapsedToday = $slots === [] && $this->hasElapsedTodaySlots($branchId, $date);

        $selectedSlot = null;
        if (! $isElapsedToday) {
            if ($selectedTime !== null && trim($selectedTime) !== '') {
                $normalized = substr(str_replace('.', ':', trim($selectedTime)), 0, 5);
                $selectedSlot = collect($slots)->firstWhere('time', $normalized)
                    ?? $this->slotAvailability->checkSlotAvailability($branchId, $date, $selectedTime, $guests);
            } else {
                $selectedSlot = collect($slots)->firstWhere('is_available', true) ?? ($slots[0] ?? null);
            }
        }

        $isFull = $selectedSlot ? ! $selectedSlot['is_available'] : false;

        if ($isFull && $selectedSlot) {
            $alternatives = $this->slotAlternatives->getAlternatives($branchId, $date, $selectedSlot['time'], $guests);
        } elseif ($isElapsedToday) {
            $alternatives = $this->slotAlternatives->getAlternatives($branchId, $date, '', $guests);
        } else {
            $alternatives = [];
        }

        return response()->json([
            'branch_id' => $branchId,
            'date' => $date,
            'guests' => $guests,
            'slots' => $slots,
            'is_full' => $isFull,
            'alternatives' => $alternatives,
        ]);
    }

    public function store(StoreReservationRequest $request): RedirectResponse
    {
        // Kolom jebakan untuk bot: pengunjung biasa tidak pernah melihat atau mengisinya.
        if ($request->filled('website')) {
            return redirect()->route('reservation.create');
        }

        // Tiket disimpan di session oleh pembuatnya, jadi tetap ada saat halamannya dimuat ulang.
        $this->reservationCreator->createPending($request->validated(), notifyAfterResponse: true);

        $response = redirect()->route('reservation.create', ['step' => 6]);

        // Panjang isi dikirim supaya browser tidak menunggu kabar yang dikirim setelahnya.
        $response->headers->set('Content-Length', (string) strlen((string) $response->getContent()));

        return $response;
    }

    /**
     * Tentukan tanggal awal dan daftar slot untuk halaman form reservasi.
     * Bila tidak ada input tanggal lama (old) dan cabang terpilih tidak memiliki
     * slot tersisa hari ini (mis. kunjungan malam hari), arahkan tanggal awal ke
     * tanggal mendatang terdekat yang punya slot tersedia, sambil menjaga min = hari ini.
     *
     * @return array{0: string, 1: array<int, array<string, mixed>>}
     */
    private function resolveInitialDateAndSlots(?int $branchId, int $guests, ?string $requestedDate = null): array
    {
        $today = today()->toDateString();
        $oldDate = old('reservation_date');
        $hasExplicitDate = (is_string($oldDate) && trim($oldDate) !== '') || ($requestedDate !== null && $requestedDate !== '');
        $initialDate = (is_string($oldDate) && trim($oldDate) !== '')
            ? trim($oldDate)
            : ($requestedDate ?: $today);

        if ($branchId === null) {
            return [$initialDate, []];
        }

        $initialSlots = $this->slotAvailability->getSlotsForDate($branchId, $initialDate, $guests);

        if ($hasExplicitDate || $initialSlots !== []) {
            return [$initialDate, $initialSlots];
        }

        try {
            $upcomingDates = CapacitySlot::query()
                ->where('branch_id', $branchId)
                ->whereDate('date', '>', $today)
                ->select('date')
                ->distinct()
                ->orderBy('date')
                ->limit(30)
                ->pluck('date')
                ->map(fn ($date): string => Carbon::parse($date)->toDateString())
                ->unique()
                ->take(14);
        } catch (QueryException) {
            return [$initialDate, $initialSlots];
        }

        foreach ($upcomingDates as $candidateDate) {
            $candidateSlots = $this->slotAvailability->getSlotsForDate($branchId, $candidateDate, $guests);
            $hasAvailableSlot = collect($candidateSlots)->contains(
                fn (array $slot): bool => (bool) ($slot['is_available'] ?? false)
            );

            if ($hasAvailableSlot) {
                return [$candidateDate, $candidateSlots];
            }
        }

        return [$initialDate, $initialSlots];
    }

    private function hasElapsedTodaySlots(int $branchId, string $date): bool
    {
        try {
            $parsedDate = Carbon::parse($date);
        } catch (\Throwable) {
            return false;
        }

        if (! $parsedDate->isToday()) {
            return false;
        }

        try {
            return CapacitySlot::query()
                ->where('branch_id', $branchId)
                ->whereDate('date', $parsedDate->toDateString())
                ->where('start_time', '<=', now()->format('H:i:s'))
                ->exists();
        } catch (QueryException) {
            return false;
        }
    }

    private function resolveInitialStep(bool $hasTicket): int
    {
        if ($hasTicket) {
            return 6;
        }

        $errors = session('errors');
        if ($errors) {
            if ($errors->hasAny(['branch_id'])) {
                return 1;
            }
            if ($errors->hasAny(['reservation_date', 'reservation_time', 'guests'])) {
                return 2;
            }
            if ($errors->hasAny(['preorder_pathway', 'preorder_items', 'preorder_items.*'])) {
                return 3;
            }
            if ($errors->hasAny(['event_purpose', 'facilities', 'facilities.*', 'notes'])) {
                return 4;
            }
            if ($errors->hasAny(['customer_name', 'customer_phone', 'customer_email', 'payment_scheme', 'cf-turnstile-response'])) {
                return 5;
            }
        }

        // Tanpa tiket dan tanpa error validasi, form selalu mulai dari Step 1.
        // Query ?step=2..6 tidak boleh dipakai melompat melewati langkah yang
        // belum diisi (progressive stepper locking, issue #104); Step 6 hanya
        // dicapai lewat tiket reservasi di session.
        return 1;
    }

    private function formatHours(?string $opensAt, ?string $closesAt): string
    {
        return Branch::formatOperatingHours($opensAt, $closesAt) ?? '07.00–00.00';
    }
}
