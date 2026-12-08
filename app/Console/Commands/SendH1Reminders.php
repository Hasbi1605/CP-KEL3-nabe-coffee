<?php

namespace App\Console\Commands;

use App\Enums\NotificationStatus;
use App\Enums\ReservationStatus;
use App\Jobs\SendReservationReminder;
use App\Models\CapacitySlot;
use App\Models\Reservation;
use App\Services\Ai\NoShowScoreService;
use App\Services\WhatsApp\WhatsAppNotificationService;
use Illuminate\Console\Command;
use Throwable;

class SendH1Reminders extends Command
{
    /**
     * @var string
     */
    protected $signature = 'app:send-h1-reminders';

    /**
     * @var string
     */
    protected $description = 'Kirim pengingat H-1 lewat WhatsApp untuk reservasi confirmed besok';

    public function handle(NoShowScoreService $noShowScores): int
    {
        $tomorrow = today()->addDay()->format('Y-m-d');

        // Prioritaskan skor risiko no-show tertinggi (6.3, PRD UC-10/BR-4), diikuti
        // rombongan besar, jumlah tamu terbesar, lalu jam slot paling awal.
        $reservations = Reservation::query()
            ->with(['capacitySlot'])
            ->where('status', ReservationStatus::Confirmed)
            ->whereDate('reservation_date', $tomorrow)
            ->whereDoesntHave('notificationLogs', function ($query): void {
                $query->where('kind', WhatsAppNotificationService::KIND_REMINDER)
                    ->whereIn('status', [
                        NotificationStatus::Sent->value,
                        NotificationStatus::Queued->value,
                    ]);
            })
            ->orderByDesc('is_large_group')
            ->orderByDesc('guest_count')
            // Jam reservasi berasal dari slot kuotanya (4.1), bukan kolom
            // di tabel reservations.
            ->orderBy(CapacitySlot::query()->select('start_time')->whereColumn('id', 'reservations.capacity_slot_id'))
            ->get();

        $scoresById = [];
        $aiAvailable = trim((string) config('services.ai.url', '')) !== '';
        if ($aiAvailable && $reservations->isNotEmpty()) {
            foreach ($reservations as $reservation) {
                $scored = $noShowScores->scoreForReservation($reservation);
                if ($scored === null) {
                    // Circuit breaker: bila service AI mati/timeout, hentikan panggilan
                    // agar cron H-1 tetap cepat memakai urutan fallback rombongan besar.
                    break;
                }
                $scoresById[$reservation->id] = (float) ($scored['score'] ?? 0.0);
            }
        }

        if ($scoresById !== []) {
            $reservations = $reservations
                ->sort(function (Reservation $a, Reservation $b) use ($scoresById): int {
                    $scoreCompare = ($scoresById[$b->id] ?? 0.0) <=> ($scoresById[$a->id] ?? 0.0);
                    if ($scoreCompare !== 0) {
                        return $scoreCompare;
                    }

                    $groupCompare = ((int) $b->is_large_group) <=> ((int) $a->is_large_group);
                    if ($groupCompare !== 0) {
                        return $groupCompare;
                    }

                    $guestCompare = ((int) $b->guest_count) <=> ((int) $a->guest_count);
                    if ($guestCompare !== 0) {
                        return $guestCompare;
                    }

                    return strcmp((string) ($a->capacitySlot?->start_time ?? ''), (string) ($b->capacitySlot?->start_time ?? ''));
                })
                ->values();
        }

        foreach ($reservations as $reservation) {
            // Satu pengiriman yang gagal tidak boleh menggagalkan
            // seluruh batch: job mencatat kegagalannya sendiri.
            try {
                SendReservationReminder::dispatch($reservation->id);
            } catch (Throwable $e) {
                report($e);
                $this->error("Gagal menjadwalkan pengingat untuk reservasi {$reservation->id}.");
            }
        }

        $this->info("Pengingat H-1 dijadwalkan untuk {$reservations->count()} reservasi tanggal {$tomorrow}.");

        return self::SUCCESS;
    }
}
