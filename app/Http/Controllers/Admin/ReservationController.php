<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BulkCancelReservationsRequest;
use App\Http\Requests\Admin\PaymentMarkRequest;
use App\Http\Requests\Admin\ReservationRescheduleRequest;
use App\Http\Requests\Admin\ReservationStatusRequest;
use App\Jobs\SendReservationEticket;
use App\Jobs\SendReservationNotice;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Promotion;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Payment\PaymentService;
use App\Services\QuotaService;
use App\Services\Security\SecurityAuditLogger;
use App\Services\WhatsApp\WaMeLink;
use App\Services\WhatsApp\WhatsAppNotificationService;
use Carbon\Carbon;
use DateTimeImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class ReservationController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Reservation::class);

        $user = $request->user();
        // Tab "Perlu dikonfirmasi" lintas tanggal, jadi filter tanggal dan status tidak dipakai.
        $todo = $request->query('tab') === 'todo';
        $unfinished = $request->query('tab') === 'unfinished';
        $anyTab = $todo || $unfinished;
        $date = $anyTab ? null : $this->parseDate($request->query('date'), $request->query->has('date'));

        // Admin Cabang selalu ter-scope ke cabangnya; Owner boleh
        // memfilter per cabang atau melihat semua cabang.
        if (! $user->isOwner() && $user->branch_id === null) {
            abort(403, 'Akun admin cabang belum terhubung ke cabang mana pun.');
        }

        $branchId = $user->isOwner()
            ? $this->parseBranchFilter($request->query('branch_id'))
            : $user->branch_id;
        $slotFilter = $this->parseBranchFilter($request->query('capacity_slot_id'));
        $statusFilter = $anyTab ? null : $this->parseStatusFilter($request->query('status'));
        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';

        $selectedSlot = null;
        if ($slotFilter !== null) {
            $selectedSlot = CapacitySlot::query()
                ->with('branch')
                ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
                ->find($slotFilter);
            if ($selectedSlot === null) {
                $slotFilter = null;
            }
        }

        $reservations = Reservation::query()
            ->with(['branch', 'customer', 'capacitySlot', 'payment', 'inquiry'])
            ->when($todo, fn ($query) => $query->needsAction()->orderBy('reservations.reservation_date'))
            ->when($unfinished, fn ($query) => $query->unfinished())
            ->when($date !== null, fn ($query) => $query->whereDate('reservations.reservation_date', $date))
            ->when($branchId !== null, fn ($query) => $query->where('reservations.branch_id', $branchId))
            ->when($slotFilter !== null, fn ($query) => $query->where('reservations.capacity_slot_id', $slotFilter))
            ->when($statusFilter !== null, fn ($query) => $query->where('reservations.status', $statusFilter))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($inner) use ($search): void {
                    $inner->where('reservations.reservation_code', 'like', '%'.$search.'%')
                        ->orWhere('reservations.contact_name', 'like', '%'.$search.'%')
                        ->orWhere('reservations.event_purpose', 'like', '%'.$search.'%')
                        ->orWhereHas('inquiry', fn ($inquiry) => $inquiry->where('organization', 'like', '%'.$search.'%'))
                        ->orWhereHas('customer', function ($cust) use ($search): void {
                            $cust->where('name', 'like', '%'.$search.'%')
                                ->orWhere('phone', 'like', '%'.$search.'%');
                        });
                });
            })
            ->leftJoin('capacity_slots', 'reservations.capacity_slot_id', '=', 'capacity_slots.id')
            ->when($date === null && ! $todo, fn ($query) => $query->orderByDesc('reservations.reservation_date'))
            ->orderBy('capacity_slots.start_time')
            ->orderBy('reservations.id')
            ->select('reservations.*')
            ->withCount('items')
            ->paginate(15)
            ->withQueryString();

        $branches = $user->isOwner()
            ? Branch::query()->orderBy('name')->get()
            : collect();

        [$todoCount, $unfinishedCount] = array_map(
            fn (string $scope): int => Reservation::query()->{$scope}()
                ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
                ->count(),
            ['needsAction', 'unfinished'],
        );

        $hasFilter = ($date === null && ! $anyTab) || $slotFilter !== null || $statusFilter !== null || $search !== '' || ($user->isOwner() && $branchId !== null);

        return view('admin.reservations.index', array_merge(
            $this->layoutData($user),
            compact('reservations', 'branches', 'date', 'branchId', 'slotFilter', 'selectedSlot', 'statusFilter', 'search', 'hasFilter', 'todo', 'todoCount', 'unfinished', 'unfinishedCount'),
            ['slotFlags' => $this->slotFlags($date, $branchId, $reservations->getCollection())]
        ));
    }

    public function show(Reservation $reservation): View
    {
        Gate::authorize('view', $reservation);

        $reservation->load([
            'branch',
            'customer',
            'capacitySlot',
            'items.menu',
            'items.promotion',
            'payment.markedBy',
            'notificationLogs' => fn ($query) => $query->latest('id'),
        ]);
        $user = request()->user();

        $candidateSlots = CapacitySlot::query()
            ->where('branch_id', $reservation->branch_id)
            ->where('id', '!=', $reservation->capacity_slot_id)
            ->whereDate('date', '>=', today()->format('Y-m-d'))
            ->orderBy('date')
            ->orderBy('start_time')
            ->get()
            ->filter(function (CapacitySlot $slot): bool {
                $slotDate = $slot->date->format('Y-m-d');
                if ($slotDate !== today()->format('Y-m-d')) {
                    return true;
                }

                return Carbon::parse($slotDate.' '.substr((string) $slot->start_time, 0, 5))->gte(now());
            })
            ->values();

        $slotAvailability = (new QuotaService)->checkAvailabilityBatch($candidateSlots);

        $upcomingSlots = $candidateSlots
            ->filter(fn (CapacitySlot $slot): bool => (int) ($slotAvailability[$slot->id]['remaining_quota'] ?? 0) >= (int) $reservation->guest_count)
            ->take(30)
            ->values();

        $currentPaymentStatus = $reservation->payment?->status ?? PaymentStatus::AwaitingConfirmation;
        $allowedPaymentStatuses = array_values(array_unique(
            array_merge([$currentPaymentStatus], $currentPaymentStatus->allowedTransitions()),
            SORT_REGULAR
        ));

        return view('admin.reservations.show', array_merge(
            $this->layoutData($user),
            [
                'reservation' => $reservation,
                'slotFlag' => $reservation->capacitySlot
                    ? $this->slotFlag((new QuotaService)->checkAvailability($reservation->capacitySlot))
                    : null,
                'expiredPromotions' => $this->expiredPromotions($reservation),
                'soldOutMenus' => $this->soldOutMenus($reservation),
                'upcomingSlots' => $upcomingSlots,
                'slotAvailability' => $slotAvailability,
                'allowedPaymentStatuses' => $allowedPaymentStatuses,
                'customerWhatsappUrl' => WaMeLink::url(
                    (string) $reservation->customer->phone,
                    "Halo {$reservation->contactName()}, kami dari {$reservation->branch->name} mengenai reservasi {$reservation->reservation_code}.",
                ),
            ]
        ));
    }

    /**
     * Promo yang tidak lagi mencakup jadwal kunjungan, mis. setelah pelanggan pindah tanggal.
     *
     * @return list<string>
     */
    private function expiredPromotions(Reservation $reservation): array
    {
        if ($reservation->capacitySlot === null) {
            return [];
        }

        $visit = Carbon::parse($reservation->reservation_date->toDateString().' '.$reservation->capacitySlot->start_time);

        return $reservation->items->pluck('promotion')->filter()->unique('id')
            ->reject(fn (Promotion $promotion): bool => $promotion->coversVisit($visit))
            ->pluck('title')->values()->all();
    }

    /**
     * Menu pre-order yang belakangan habis, selama tamunya belum datang.
     *
     * @return list<string>
     */
    private function soldOutMenus(Reservation $reservation): array
    {
        if ($reservation->reservation_date->lt(today()) || in_array($reservation->status, [ReservationStatus::Canceled, ReservationStatus::Completed], true)) {
            return [];
        }

        return $reservation->items->pluck('menu')->filter()->where('is_available', false)->unique('id')->pluck('name')->values()->all();
    }

    public function markPayment(PaymentMarkRequest $request, Reservation $reservation, PaymentService $payments): RedirectResponse
    {
        Gate::authorize('update', $reservation);

        $previousPaymentStatus = $reservation->payment?->status;

        $payment = $payments->mark(
            $reservation,
            $request->user(),
            $request->targetStatus(),
            $request->validated('paid_amount') !== null ? (int) $request->validated('paid_amount') : null,
            $request->validated('payment_notes'),
        );

        app(SecurityAuditLogger::class)->record('admin.reservation_payment_marked', [
            'reservation_code' => $reservation->reservation_code,
            'branch_id' => $reservation->branch_id,
            'previous_payment_status' => $previousPaymentStatus?->value,
            'new_payment_status' => $payment->status->value,
            'paid_amount' => (int) ($payment->paid_amount ?? 0),
        ], level: 'warning', actor: $request->user(), request: $request);

        if (
            $payment->status !== $previousPaymentStatus
            && in_array($payment->status, [PaymentStatus::DownPaymentReceived, PaymentStatus::PaidInFull], true)
        ) {
            app(WhatsAppNotificationService::class)->sendCustomerNotice(
                $reservation->fresh(),
                WhatsAppNotificationService::KIND_PAYMENT,
            );
        }

        return redirect()
            ->route('admin.reservations.show', $reservation)
            ->with('success', 'Status pembayaran berhasil ditandai: '.$request->targetStatus()->label().'.');
    }

    public function accept(ReservationStatusRequest $request, Reservation $reservation): RedirectResponse
    {
        Gate::authorize('update', $reservation);

        $previousStatus = $reservation->status->value;
        $reservation->update(['status' => ReservationStatus::Confirmed]);

        app(SecurityAuditLogger::class)->record('admin.reservation_accepted', [
            'reservation_code' => $reservation->reservation_code,
            'branch_id' => $reservation->branch_id,
            'previous_status' => $previousStatus,
            'new_status' => ReservationStatus::Confirmed->value,
        ], actor: $request->user(), request: $request);

        // E-tiket dikirim lewat job (tugas 7.3) setelah status tersimpan.
        // Kegagalan pengiriman tidak boleh membatalkan konfirmasi:
        // job mencatat kegagalan + fallback wa.me di notification_logs.
        try {
            SendReservationEticket::dispatch($reservation->id);
        } catch (Throwable $e) {
            report($e);
        }

        return redirect()->back()->with('success', 'Reservasi berhasil dikonfirmasi.');
    }

    public function reject(ReservationStatusRequest $request, Reservation $reservation, PaymentService $payments): RedirectResponse
    {
        Gate::authorize('update', $reservation);

        $previousStatus = $reservation->status->value;
        $wasConfirmed = $reservation->status === ReservationStatus::Confirmed;
        $reservation->update(['status' => ReservationStatus::Canceled, 'cancel_reason' => $request->validated('reason')]);
        $payments->cancelForReservation($reservation, $request->user());

        app(SecurityAuditLogger::class)->record('admin.reservation_rejected', [
            'reservation_code' => $reservation->reservation_code,
            'branch_id' => $reservation->branch_id,
            'previous_status' => $previousStatus,
            'new_status' => ReservationStatus::Canceled->value,
            'reason' => $request->validated('reason'),
        ], level: 'warning', actor: $request->user(), request: $request);

        SendReservationNotice::notify($reservation, WhatsAppNotificationService::KIND_REJECTED);

        return redirect()->back()->with('success', $wasConfirmed ? 'Reservasi berhasil dibatalkan.' : 'Reservasi berhasil ditolak.');
    }

    /**
     * Pembatalan massal untuk membersihkan lonjakan spam / reservasi terpilih
     * tanpa menghabiskan kuota email secara otomatis.
     */
    public function bulkCancel(BulkCancelReservationsRequest $request, PaymentService $payments): RedirectResponse
    {
        Gate::authorize('viewAny', Reservation::class);

        $user = $request->user();
        if (! $user->isOwner() && $user->branch_id === null) {
            abort(403, 'Akun admin cabang belum terhubung ke cabang mana pun.');
        }

        $validated = $request->validated();
        $mode = (string) $validated['mode'];
        $reason = trim((string) $validated['reason']);
        $notifyCustomers = (bool) ($validated['notify_customers'] ?? false);

        $targetBranchId = $user->isOwner()
            ? (isset($validated['branch_id']) ? (int) $validated['branch_id'] : null)
            : (int) $user->branch_id;

        $query = Reservation::query()
            ->with('payment')
            ->when($targetBranchId !== null, fn ($q) => $q->where('branch_id', $targetBranchId));

        if ($mode === 'selected') {
            $ids = array_map('intval', (array) ($validated['ids'] ?? []));
            $query->whereIn('id', $ids);
        } else {
            $sinceMinutes = (int) ($validated['since_minutes'] ?? 60);
            $query->where('status', ReservationStatus::Pending)
                ->where('created_at', '>=', now()->subMinutes($sinceMinutes))
                ->where(function ($q): void {
                    $q->whereDoesntHave('payment')
                        ->orWhereHas('payment', fn ($p) => $p->whereNull('paid_amount')->orWhere('paid_amount', '<=', 0));
                });
        }

        $canceled = DB::transaction(function () use ($query, $user, $reason, $payments): array {
            $targets = $query->lockForUpdate()->get();
            $canceledReservations = [];

            foreach ($targets as $reservation) {
                Gate::authorize('update', $reservation);

                if (! $reservation->status->canTransitionTo(ReservationStatus::Canceled)) {
                    continue;
                }

                $reservation->update([
                    'status' => ReservationStatus::Canceled,
                    'cancel_reason' => $reason,
                ]);
                $payments->cancelForReservation($reservation, $user);
                $canceledReservations[] = $reservation;
            }

            return $canceledReservations;
        });

        if ($notifyCustomers) {
            foreach ($canceled as $reservation) {
                SendReservationNotice::notify($reservation, WhatsAppNotificationService::KIND_REJECTED);
            }
        }

        $count = count($canceled);
        if ($count === 0) {
            return redirect()->back()->with('warning', 'Tidak ada reservasi yang memenuhi syarat untuk dibatalkan massal.');
        }

        app(SecurityAuditLogger::class)->record('admin.reservation_bulk_canceled', [
            'mode' => $mode,
            'count' => $count,
            'branch_id' => $targetBranchId,
            'notify_customers' => $notifyCustomers,
            'reason' => $reason,
        ], level: 'warning', actor: $user, request: $request);

        return redirect()->back()->with('success', "{$count} reservasi berhasil dibatalkan massal dan kuotanya telah dilepaskan.");
    }

    public function reschedule(ReservationRescheduleRequest $request, Reservation $reservation): RedirectResponse
    {
        Gate::authorize('update', $reservation);

        $previousStatus = $reservation->status->value;
        $previousSlotId = $reservation->capacity_slot_id;
        $previousDate = $reservation->reservation_date?->toDateString();

        // Pindah ke slot kuota yang dipilih (sudah divalidasi ada di
        // Form Request): kunci baris slot dalam transaksi agar tidak overbook.
        $slot = $request->targetSlot();

        DB::transaction(function () use ($request, $reservation, $slot): void {
            $lockedSlot = CapacitySlot::query()->lockForUpdate()->findOrFail($slot->id);
            $lockedReservation = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);

            if (! $lockedReservation->status->canBeMovedByAdmin()) {
                throw ValidationException::withMessages([
                    'reservation_date' => 'Reservasi dengan status '.$lockedReservation->status->label().' tidak dapat dijadwal ulang.',
                ]);
            }

            if ($lockedSlot->id !== $lockedReservation->capacity_slot_id) {
                $availability = (new QuotaService)->checkAvailability($lockedSlot);

                if ($availability['is_closed']) {
                    throw ValidationException::withMessages([
                        'reservation_date' => 'Cabang tutup pada jadwal itu. Pilih jadwal lain.',
                    ]);
                }

                if ((int) $availability['remaining_quota'] < (int) $lockedReservation->guest_count) {
                    throw ValidationException::withMessages([
                        'reservation_time' => 'Sisa kuota slot tujuan ('.$availability['remaining_quota'].' tamu) tidak mencukupi untuk '.$lockedReservation->guest_count.' tamu.',
                    ]);
                }
            }

            $lockedReservation->update([
                'reservation_date' => $request->validated('reservation_date'),
                'capacity_slot_id' => $lockedSlot->id,
                'status' => ReservationStatus::Rescheduled,
            ]);
        });

        $reservation->refresh();

        app(SecurityAuditLogger::class)->record('admin.reservation_rescheduled', [
            'reservation_code' => $reservation->reservation_code,
            'branch_id' => $reservation->branch_id,
            'previous_status' => $previousStatus,
            'new_status' => $reservation->status->value,
            'previous_date' => $previousDate,
            'new_date' => $reservation->reservation_date?->toDateString(),
            'previous_slot_id' => $previousSlotId,
            'new_slot_id' => $reservation->capacity_slot_id,
        ], actor: $request->user(), request: $request);

        SendReservationNotice::notify($reservation, WhatsAppNotificationService::KIND_MOVED);

        return redirect()
            ->route('admin.reservations.show', $reservation)
            ->with('success', 'Reservasi berhasil dijadwal ulang.');
    }

    public function checkIn(ReservationStatusRequest $request, Reservation $reservation): RedirectResponse
    {
        Gate::authorize('update', $reservation);

        $previousStatus = $reservation->status->value;
        $reservation->update(['status' => ReservationStatus::Completed]);

        app(SecurityAuditLogger::class)->record('admin.reservation_checked_in', [
            'reservation_code' => $reservation->reservation_code,
            'branch_id' => $reservation->branch_id,
            'previous_status' => $previousStatus,
            'new_status' => ReservationStatus::Completed->value,
        ], actor: $request->user(), request: $request);

        return redirect()->back()->with('success', 'Check-in reservasi berhasil dicatat.');
    }

    /** Tamu yang sudah dikonfirmasi tidak datang. Dicatat sebagai batal dengan penanda tersendiri. */
    public function noShow(ReservationStatusRequest $request, Reservation $reservation, PaymentService $payments): RedirectResponse
    {
        Gate::authorize('update', $reservation);

        $previousStatus = $reservation->status->value;
        $reservation->update(['status' => ReservationStatus::Canceled, 'no_show_at' => now()]);
        $payments->cancelForReservation($reservation, $request->user());

        app(SecurityAuditLogger::class)->record('admin.reservation_no_show', [
            'reservation_code' => $reservation->reservation_code,
            'branch_id' => $reservation->branch_id,
            'previous_status' => $previousStatus,
            'new_status' => ReservationStatus::Canceled->value,
        ], level: 'warning', actor: $request->user(), request: $request);

        return redirect()->back()->with('success', 'Reservasi ditandai tidak datang.');
    }

    public function settleRefund(Request $request, Reservation $reservation, PaymentService $payments): RedirectResponse
    {
        Gate::authorize('update', $reservation);

        $outcome = $request->validate(
            ['refund_status' => ['required', Rule::enum(RefundStatus::class)]],
            ['refund_status.*' => 'Pilih uangnya dikembalikan atau hangus.'],
        )['refund_status'];
        $payments->settleRefund($reservation, $request->user(), RefundStatus::from($outcome));

        app(SecurityAuditLogger::class)->record('admin.reservation_refund_settled', [
            'reservation_code' => $reservation->reservation_code,
            'branch_id' => $reservation->branch_id,
            'refund_status' => $outcome,
            'paid_amount' => (int) ($reservation->payment?->paid_amount ?? 0),
        ], level: 'warning', actor: $request->user(), request: $request);

        app(WhatsAppNotificationService::class)->sendCustomerNotice(
            $reservation->fresh(),
            WhatsAppNotificationService::KIND_REFUND,
        );

        return redirect()->back()->with('success', 'Uang reservasi dicatat: '.RefundStatus::from($outcome)->label().'.');
    }

    /**
     * Data identitas untuk layout admin (sidebar per role).
     *
     * @return array{role: string, userName: string, branchName: string}
     */
    private function layoutData(User $user): array
    {
        return [
            'role' => $user->isOwner() ? 'owner' : 'branch',
            'userName' => $user->name,
            'branchName' => $user->isOwner()
                ? 'Semua cabang'
                : ($user->branch?->name ?? '-'),
        ];
    }

    /**
     * Tanggal filter harus format Y-m-d yang valid; selain itu
     * dipakai tanggal hari ini.
     */
    private function parseDate(mixed $input, bool $hasDateQuery): ?string
    {
        if ($hasDateQuery && ($input === null || $input === '' || $input === 'all')) {
            return null;
        }

        if (is_string($input)) {
            $parsed = DateTimeImmutable::createFromFormat('Y-m-d', $input);

            if ($parsed !== false && $parsed->format('Y-m-d') === $input) {
                return $input;
            }
        }

        return today()->format('Y-m-d');
    }

    private function parseBranchFilter(mixed $input): ?int
    {
        if (is_numeric($input) && (int) $input > 0) {
            return (int) $input;
        }

        return null;
    }

    private function parseStatusFilter(mixed $input): ?string
    {
        $valid = array_map(fn (ReservationStatus $s) => $s->value, ReservationStatus::cases());

        return is_string($input) && in_array($input, $valid, true) ? $input : null;
    }

    /**
     * Penanda kuota penuh atau cabang tutup per slot untuk tanggal terpilih atau
     * slot pada halaman saat mode semua tanggal aktif (tanpa N+1).
     *
     * @param  Collection<int, Reservation>  $reservations
     * @return array<int, string|null> slot_id => teks penanda
     */
    private function slotFlags(?string $date, ?int $branchId, Collection $reservations): array
    {
        $slots = $date !== null
            ? CapacitySlot::query()
                ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
                ->whereDate('date', $date)
                ->get()
            : $reservations->pluck('capacitySlot')->filter()->unique('id')->values();

        return array_map($this->slotFlag(...), (new QuotaService)->checkAvailabilityBatch($slots));
    }

    /**
     * @param  array<string, mixed>  $availability
     */
    private function slotFlag(array $availability): ?string
    {
        return match (true) {
            $availability['is_closed'] => 'Cabang tutup',
            ! $availability['is_available'] => 'Kuota penuh',
            default => null,
        };
    }
}
