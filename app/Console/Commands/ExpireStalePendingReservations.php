<?php

namespace App\Console\Commands;

use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Notifications\ReservationPriorityDetector;
use App\Services\Payment\PaymentService;
use App\Services\Reservation\BookingCircuitBreaker;
use App\Services\WhatsApp\WhatsAppNotificationService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Melepaskan kuota dari reservasi Pending tanpa pembayaran yang sudah kedaluwarsa:
 * 1) Jadwal sudah lewat (tanggal < hari ini atau jam mulai slot <= sekarang):
 *    dibatalkan secara senyap untuk semua Pending tanpa pembayaran.
 * 2) Jadwal mendatang <= 2 jam sebelum jam mulai (dengan masa tenggang 30 menit):
 *    dibatalkan agar kursi tidak terkunci sia-sia.
 * 3) Jadwal mendatang > 24 jam tanpa konfirmasi: HANYA berlaku untuk reservasi
 *    reguler bayar-di-outlet non-prioritas (yang tertahan Pending saat mode pengaman
 *    lonjakan). Rombongan/acara prioritas tinggi dan reservasi menunggu verifikasi DP
 *    TIDAK dibatalkan pada 24 jam agar pelanggan sah yang sedang koordinasi WA tetap aman.
 *
 * Setiap baris diproses dalam transaksi `lockForUpdate()` agar tidak pernah menimpa
 * konfirmasi atau pencatatan pembayaran admin yang terjadi bersamaan.
 * Pembatalan jadwal mendatang di luar mode lonjakan mengirim kabar ke pelanggan.
 */
class ExpireStalePendingReservations extends Command
{
    protected $signature = 'app:expire-stale-reservations {--dry-run : Hitung kandidat tanpa mengubah data}';

    protected $description = 'Batalkan otomatis reservasi Pending tanpa pembayaran yang kedaluwarsa agar kuota kembali tersedia';

    public const CANCEL_REASON = 'Dibatalkan otomatis karena melewati batas waktu konfirmasi.';

    public function handle(PaymentService $payments, BookingCircuitBreaker $circuitBreaker, WhatsAppNotificationService $notifier): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $staleHours = max(1, (int) config('services.booking_protection.stale_pending_hours', 24));
        $beforeStartHours = max(1, (int) config('services.booking_protection.stale_pending_before_start_hours', 2));
        $now = now();
        $today = today();

        $candidateIds = Reservation::query()
            ->where('status', ReservationStatus::Pending)
            ->orderBy('id')
            ->pluck('id');

        $expiredCount = 0;

        foreach ($candidateIds as $id) {
            $outcome = DB::transaction(function () use ($id, $dryRun, $staleHours, $beforeStartHours, $now, $today, $payments): ?array {
                $reservation = Reservation::query()
                    ->with(['capacitySlot', 'payment', 'branch', 'customer'])
                    ->lockForUpdate()
                    ->find($id);

                if ($reservation === null || $reservation->status !== ReservationStatus::Pending) {
                    return null;
                }

                // Jangan pernah membatalkan otomatis reservasi yang uangnya sudah tercatat masuk.
                if ((int) ($reservation->payment?->paid_amount ?? 0) > 0) {
                    return null;
                }

                $mode = $this->expiryMode($reservation, $now, $today, $staleHours, $beforeStartHours);
                if ($mode === null) {
                    return null;
                }

                if ($dryRun) {
                    return ['reservation' => $reservation, 'mode' => $mode];
                }

                $reservation->update([
                    'status' => ReservationStatus::Canceled,
                    'cancel_reason' => self::CANCEL_REASON,
                ]);

                $payments->cancelForReservation($reservation, null);

                return ['reservation' => $reservation->fresh(['branch', 'customer', 'capacitySlot', 'payment']), 'mode' => $mode];
            });

            if ($outcome === null) {
                continue;
            }

            $expiredCount++;

            if ($dryRun || $outcome['mode'] !== 'upcoming') {
                continue;
            }

            /** @var Reservation $expired */
            $expired = $outcome['reservation'];
            $date = $expired->reservation_date?->toDateString() ?? $today->toDateString();

            // Jadwal mendatang di luar lonjakan spam tetap mengabari pelanggan agar tidak datang tanpa meja.
            if (! $circuitBreaker->isActive((int) $expired->branch_id, $date)) {
                try {
                    $notifier->sendCustomerNotice($expired, WhatsAppNotificationService::KIND_REJECTED);
                } catch (Throwable $e) {
                    report($e);
                }
            }
        }

        $prefix = $dryRun ? '[Dry-Run] ' : '';
        $this->info("{$prefix}{$expiredCount} reservasi Pending kedaluwarsa ".($dryRun ? 'ditemukan.' : 'dibatalkan dan kuotanya dilepaskan.'));

        return self::SUCCESS;
    }

    /**
     * @return 'past'|'upcoming'|null
     */
    private function expiryMode(
        Reservation $reservation,
        Carbon $now,
        Carbon $today,
        int $staleHours,
        int $beforeStartHours,
    ): ?string {
        if ($reservation->reservation_date !== null && $reservation->reservation_date->lt($today)) {
            return 'past';
        }

        $slotStart = null;
        if ($reservation->reservation_date !== null && $reservation->capacitySlot !== null) {
            $slotStart = Carbon::parse($reservation->reservation_date->toDateString().' '.$reservation->capacitySlot->start_time);

            if ($slotStart->lte($now)) {
                return 'past';
            }

            // Beri masa tenggang 30 menit untuk pemesanan mendadak sebelum batas H-2 jam berlaku.
            $waitedEnough = $reservation->created_at === null
                || $reservation->created_at->lte($now->copy()->subMinutes(30));

            if ($waitedEnough && $slotStart->lte($now->copy()->addHours($beforeStartHours))) {
                return 'upcoming';
            }
        }

        // Aturan 24 jam hanya untuk booking reguler tanpa DP yang tertahan Pending (lonjakan spam).
        // Rombongan prioritas tinggi & reservasi menunggu verifikasi DP tidak dibatalkan pada 24 jam.
        $isHighPriority = ReservationPriorityDetector::isHighPriority($reservation);
        $isAwaitingPayment = $reservation->payment?->status === PaymentStatus::AwaitingConfirmation;

        if (! $isHighPriority && ! $isAwaitingPayment && $reservation->created_at !== null && $reservation->created_at->lte($now->copy()->subHours($staleHours))) {
            return 'upcoming';
        }

        return null;
    }
}
