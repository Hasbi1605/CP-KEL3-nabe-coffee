<?php

namespace App\Console\Commands;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Services\Payment\PaymentService;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Melepaskan kuota dari reservasi Pending tanpa pembayaran yang sudah kedaluwarsa:
 * 1) Tanggal kunjungan sudah lewat dari hari ini, ATAU
 * 2) Jam mulai slot sudah lewat, ATAU
 * 3) Tidak dikonfirmasi lebih dari batas jam (default 24 jam), ATAU
 * 4) Mendekati jam mulai slot (default <= 2 jam) dan sudah menunggu minimal 30 menit.
 *
 * Pembatalan dilakukan secara senyap (tanpa email) agar pembersihan spam tidak
 * menghabiskan jatah email harian sistem.
 */
class ExpireStalePendingReservations extends Command
{
    protected $signature = 'app:expire-stale-reservations {--dry-run : Hitung kandidat tanpa mengubah data}';

    protected $description = 'Batalkan otomatis reservasi Pending tanpa pembayaran yang kedaluwarsa agar kuota kembali tersedia';

    public const CANCEL_REASON = 'Dibatalkan otomatis karena melewati batas waktu konfirmasi.';

    public function handle(PaymentService $payments): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $staleHours = max(1, (int) config('services.booking_protection.stale_pending_hours', 24));
        $beforeStartHours = max(1, (int) config('services.booking_protection.stale_pending_before_start_hours', 2));
        $now = now();
        $today = today();

        $expiredCount = 0;

        Reservation::query()
            ->with(['capacitySlot', 'payment'])
            ->where('status', ReservationStatus::Pending)
            ->orderBy('id')
            ->chunkById(100, function ($reservations) use ($dryRun, $staleHours, $beforeStartHours, $now, $today, $payments, &$expiredCount): void {
                foreach ($reservations as $reservation) {
                    // Jangan pernah membatalkan otomatis reservasi yang uangnya sudah tercatat masuk.
                    if ((int) ($reservation->payment?->paid_amount ?? 0) > 0) {
                        continue;
                    }

                    if (! $this->isStale($reservation, $now, $today, $staleHours, $beforeStartHours)) {
                        continue;
                    }

                    $expiredCount++;

                    if ($dryRun) {
                        continue;
                    }

                    $reservation->update([
                        'status' => ReservationStatus::Canceled,
                        'cancel_reason' => self::CANCEL_REASON,
                    ]);

                    $payments->cancelForReservation($reservation, null);
                }
            });

        $prefix = $dryRun ? '[Dry-Run] ' : '';
        $this->info("{$prefix}{$expiredCount} reservasi Pending kedaluwarsa ".($dryRun ? 'ditemukan.' : 'dibatalkan dan kuotanya dilepaskan.'));

        return self::SUCCESS;
    }

    private function isStale(
        Reservation $reservation,
        Carbon $now,
        Carbon $today,
        int $staleHours,
        int $beforeStartHours,
    ): bool {
        if ($reservation->reservation_date !== null && $reservation->reservation_date->lt($today)) {
            return true;
        }

        if ($reservation->created_at !== null && $reservation->created_at->lte($now->copy()->subHours($staleHours))) {
            return true;
        }

        if ($reservation->reservation_date !== null && $reservation->capacitySlot !== null) {
            $slotStart = Carbon::parse($reservation->reservation_date->toDateString().' '.$reservation->capacitySlot->start_time);

            if ($slotStart->lte($now)) {
                return true;
            }

            // Beri masa tenggang 30 menit untuk pemesanan mendadak sebelum batas H-2 jam berlaku.
            $waitedEnough = $reservation->created_at === null
                || $reservation->created_at->lte($now->copy()->subMinutes(30));

            if ($waitedEnough && $slotStart->lte($now->copy()->addHours($beforeStartHours))) {
                return true;
            }
        }

        return false;
    }
}
