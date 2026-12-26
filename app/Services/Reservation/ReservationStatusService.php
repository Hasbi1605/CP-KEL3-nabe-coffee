<?php

namespace App\Services\Reservation;

use App\Enums\RefundStatus;
use App\Enums\ReservationStatus;
use App\Jobs\SendReservationEticket;
use App\Models\CapacitySlot;
use App\Models\Reservation;
use App\Notifications\BranchNotificationDispatcher;
use App\Services\Payment\PaymentService;
use App\Services\QuotaService;
use App\Services\SlotAlternativeService;
use App\Services\WhatsApp\WaMeLink;
use App\Services\WhatsApp\WhatsAppNotificationService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class ReservationStatusService
{
    public const STARTED_MESSAGE = 'Jadwal reservasi ini sudah lewat. Hubungi admin cabang bila ada yang perlu diurus.';

    public function __construct(
        private readonly QuotaService $quotaService,
        private readonly SlotAlternativeService $alternativeService,
    ) {}

    /**
     * Cari reservasi hanya jika kode reservasi dan nomor WhatsApp pelanggan cocok.
     * Mengembalikan null apabila salah satu tidak cocok agar data pelanggan lain terlindungi.
     */
    public function findVerified(string $reservationCode, string $phone): ?Reservation
    {
        $normalizedCode = Str::upper(trim($reservationCode));
        $normalizedPhone = WaMeLink::normalizePhone($phone);

        if ($normalizedCode === '' || $normalizedPhone === '') {
            return null;
        }

        $reservation = Reservation::query()
            ->with(['customer', 'branch', 'capacitySlot', 'items.menu', 'payment'])
            ->whereRaw('UPPER(reservation_code) = ?', [$normalizedCode])
            ->first();

        if ($reservation === null || $reservation->customer === null) {
            return null;
        }

        $customerPhone = WaMeLink::normalizePhone((string) $reservation->customer->phone);

        if ($customerPhone === '' || $customerPhone !== $normalizedPhone) {
            return null;
        }

        return $reservation;
    }

    public function findVerifiedFromSession(mixed $reservationId, mixed $reservationCode): ?Reservation
    {
        if (! is_int($reservationId) || ! is_string($reservationCode) || $reservationCode === '') {
            return null;
        }

        return Reservation::query()
            ->with(['customer', 'branch', 'capacitySlot', 'items.menu', 'payment'])
            ->where('id', $reservationId)
            ->where('reservation_code', $reservationCode)
            ->first();
    }

    /**
     * Daftar slot kuota mendatang di cabang reservasi beserta sisa kuotanya (4.1)
     * untuk ditampilkan di form ubah jadwal.
     *
     * @return Collection<int, array{id: int, label: string, remaining_quota: int, enough: bool, is_current: bool, closed: bool}>
     */
    public function upcomingBranchSlots(Reservation $reservation): Collection
    {
        $today = today()->format('Y-m-d');
        $nowTime = now()->format('H:i:s');

        $slots = CapacitySlot::query()
            ->where('branch_id', $reservation->branch_id)
            ->where(function ($query) use ($today, $nowTime, $reservation): void {
                $query->whereDate('date', '>', $today)
                    ->orWhere(function ($sameDay) use ($today, $nowTime): void {
                        $sameDay->whereDate('date', $today)
                            ->where('start_time', '>', $nowTime);
                    })
                    ->orWhere('id', $reservation->capacity_slot_id);
            })
            ->orderBy('date')
            ->orderBy('start_time')
            ->get();

        $quota = $this->quotaService->checkAvailabilityBatch($slots);
        $open = 0;

        return $slots
            // Maksimal 42 slot buka; slot di tanggal tutup tidak ikut menghabiskan jatah itu.
            ->takeUntil(function (CapacitySlot $slot) use ($quota, &$open): bool {
                return ! $quota[$slot->id]['is_closed'] && ++$open > 42;
            })
            ->map(function (CapacitySlot $slot) use ($reservation, $quota): array {
                $availability = $quota[$slot->id];
                $isCurrent = $slot->id === $reservation->capacity_slot_id;
                $remaining = (int) $availability['remaining_quota'];
                $dateLabel = Carbon::parse($slot->date)->translatedFormat('d M Y');
                $timeRange = substr((string) $slot->start_time, 0, 5).'–'.substr((string) $slot->end_time, 0, 5);
                $suffix = match (true) {
                    $isCurrent => 'slot saat ini',
                    $availability['is_closed'] => 'Tutup',
                    default => 'sisa '.$remaining.' tamu',
                };

                return [
                    'id' => $slot->id,
                    'date' => Carbon::parse($slot->date)->toDateString(),
                    'time' => str_replace(':', '.', $timeRange),
                    'label' => "{$dateLabel} · {$timeRange} WIB ({$suffix})",
                    'remaining_quota' => $remaining,
                    'enough' => $isCurrent || $remaining >= $reservation->guest_count,
                    'is_current' => $isCurrent,
                    'closed' => $availability['is_closed'],
                ];
            })
            ->values();
    }

    /**
     * Coba pindahkan jadwal ke slot target setelah memeriksa sisa kuota (4.1).
     * Bila kuota penuh, kembalikan pesan penolakan + daftar alternatif dari 4.3.
     *
     * @return array{ok: bool, message: string, alternatives: list<array<string, mixed>>}
     */
    public function reschedule(Reservation $reservation, CapacitySlot $targetSlot): array
    {
        if ($targetSlot->id === $reservation->capacity_slot_id) {
            return [
                'ok' => false,
                'message' => 'Pilih tanggal atau jam yang berbeda dari jadwal reservasi saat ini.',
                'alternatives' => [],
            ];
        }

        if ($reservation->hasStarted()) {
            return ['ok' => false, 'message' => self::STARTED_MESSAGE, 'alternatives' => []];
        }

        $reservation->loadMissing('capacitySlot');
        $previousStatus = $reservation->status->label();
        $previousSchedule = ($reservation->reservation_date?->copy()->locale('id')->translatedFormat('d M Y') ?? '-')
            .($reservation->capacitySlot ? ' · '.substr((string) $reservation->capacitySlot->start_time, 0, 5).' WIB' : '');

        $outcome = DB::transaction(function () use ($reservation, $targetSlot): array {
            $lockedSlot = CapacitySlot::query()->lockForUpdate()->find($targetSlot->id);
            $lockedReservation = Reservation::query()->lockForUpdate()->find($reservation->id);

            if ($lockedSlot === null || $lockedReservation === null) {
                return ['ok' => false, 'reason' => 'quota', 'slot' => $targetSlot];
            }

            if (! $lockedReservation->status->canTransitionTo(ReservationStatus::Rescheduled)) {
                return [
                    'ok' => false,
                    'reason' => 'status',
                    'slot' => $lockedSlot,
                    'status_label' => $lockedReservation->status->label(),
                ];
            }

            $availability = $this->quotaService->checkAvailability($lockedSlot);

            if ($availability['is_closed']) {
                return ['ok' => false, 'reason' => 'closed', 'slot' => $lockedSlot];
            }

            if (! $availability['is_available'] || $availability['remaining_quota'] < $lockedReservation->guest_count) {
                return ['ok' => false, 'reason' => 'quota', 'slot' => $lockedSlot];
            }

            $autoConfirm = app(ReservationAutoConfirmPolicy::class)->shouldAutoConfirmOnCustomerReschedule($lockedReservation);

            $lockedReservation->update([
                'reservation_date' => Carbon::parse($lockedSlot->date)->format('Y-m-d'),
                'capacity_slot_id' => $lockedSlot->id,
                'status' => $autoConfirm ? ReservationStatus::Confirmed : ReservationStatus::Rescheduled,
            ]);

            return ['ok' => true, 'slot' => $lockedSlot, 'auto_confirmed' => $autoConfirm];
        });

        if (! $outcome['ok']) {
            if (($outcome['reason'] ?? null) === 'closed') {
                return [
                    'ok' => false,
                    'message' => 'Cabang tutup pada tanggal itu. Silakan pilih tanggal lain.',
                    'alternatives' => [],
                ];
            }

            if (($outcome['reason'] ?? 'quota') === 'status') {
                return [
                    'ok' => false,
                    'message' => 'Reservasi dengan status '.($outcome['status_label'] ?? $reservation->status->label()).' tidak dapat dijadwal ulang.',
                    'alternatives' => [],
                ];
            }

            $fallback = $this->alternativeService->alternativesForFullSlot(
                $outcome['slot'],
                $reservation->guest_count,
                sameBranchOnly: true,
                excludeSlotId: $reservation->capacity_slot_id,
            );

            return [
                'ok' => false,
                'message' => $fallback['message'] ?? 'Kuota pada slot tersebut tidak mencukupi untuk '.$reservation->guest_count.' tamu. Berikut alternatif slot di cabang yang sama:',
                'alternatives' => $fallback['alternatives'],
            ];
        }

        $reservation->refresh();
        $autoConfirmed = (bool) ($outcome['auto_confirmed'] ?? false);

        try {
            app(BranchNotificationDispatcher::class)->dispatchStatusChanged($reservation, $previousStatus, [
                'previous_schedule' => $previousSchedule,
                'actor' => 'customer',
            ]);
        } catch (Throwable $e) {
            report($e);
        }

        try {
            if ($autoConfirmed) {
                SendReservationEticket::dispatch($reservation->id);
            } else {
                app(WhatsAppNotificationService::class)->sendCustomerNotice(
                    $reservation,
                    WhatsAppNotificationService::KIND_SELF_RESCHEDULED,
                    ['previous_schedule' => $previousSchedule],
                );
            }
        } catch (Throwable $e) {
            report($e);
        }

        return [
            'ok' => true,
            'message' => $autoConfirmed
                ? 'Jadwal reservasi berhasil diperbarui dan langsung terkonfirmasi. E-tiket terbaru sudah dikirim ke email Anda.'
                : 'Jadwal reservasi berhasil diperbarui. Admin cabang akan mengonfirmasi jadwal baru Anda.',
            'alternatives' => [],
        ];
    }

    public function cancel(Reservation $reservation): bool
    {
        if ($reservation->hasStarted() || ! $reservation->status->canTransitionTo(ReservationStatus::Canceled)) {
            return false;
        }

        $previousStatus = $reservation->status->label();
        $reservation->update(['status' => ReservationStatus::Canceled]);
        app(PaymentService::class)->cancelForReservation($reservation);

        try {
            app(BranchNotificationDispatcher::class)->dispatchCanceled($reservation, [
                'previous_status' => $previousStatus,
                'actor' => 'customer',
            ]);
        } catch (Throwable $e) {
            report($e);
        }

        app(WhatsAppNotificationService::class)->sendCustomerNotice(
            $reservation->fresh(),
            WhatsAppNotificationService::KIND_SELF_CANCELED,
        );

        return true;
    }

    public function adminWhatsappUrl(Reservation $reservation): ?string
    {
        $whatsapp = $reservation->branch?->admin_whatsapp;

        if (! is_string($whatsapp) || trim($whatsapp) === '') {
            return null;
        }

        $message = 'Halo admin '.$reservation->branch->name.', saya ingin menanyakan reservasi dengan kode '.$reservation->reservation_code.'.';
        $url = WaMeLink::url($whatsapp, $message);

        return $url !== '' ? $url : null;
    }

    /**
     * Ringkasan status pembayaran manual admin. Website hanya menampilkan
     * catatan ini; penyelesaian dan bukti tetap berlangsung di WhatsApp.
     */
    public function paymentSummary(Reservation $reservation): string
    {
        $reservation->loadMissing('payment');
        $payment = $reservation->payment;

        if ($payment === null) {
            return 'Belum ada catatan pembayaran; selesaikan melalui WhatsApp admin cabang.';
        }

        if ($reservation->status === ReservationStatus::Canceled && (int) $payment->paid_amount > 0) {
            return 'Rp'.number_format($payment->paid_amount, 0, ',', '.').match ($payment->refund_status) {
                RefundStatus::Refunded => ' sudah dikembalikan',
                RefundStatus::Forfeited => ' tidak dikembalikan',
                null => ' sudah kami terima. Admin cabang akan menghubungimu soal pengembaliannya.',
            };
        }

        $summary = $payment->status->label().' · Total Rp'.number_format((int) $payment->total_amount, 0, ',', '.');

        if ((int) ($payment->down_payment_amount ?? 0) > 0) {
            $summary .= ' · Acuan DP Rp'.number_format((int) $payment->down_payment_amount, 0, ',', '.');
        }

        if ($payment->paid_amount !== null) {
            $summary .= ' · Diterima Rp'.number_format((int) $payment->paid_amount, 0, ',', '.');
        }

        return $summary;
    }
}
