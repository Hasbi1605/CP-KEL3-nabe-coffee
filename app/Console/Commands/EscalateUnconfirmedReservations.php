<?php

namespace App\Console\Commands;

use App\Enums\NotificationStatus;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Notifications\BranchNotificationDispatcher;
use App\Notifications\ReservationNotificationKind;
use App\Notifications\ReservationPriorityDetector;
use Illuminate\Console\Command;
use Throwable;

class EscalateUnconfirmedReservations extends Command
{
    /**
     * @var string
     */
    protected $signature = 'app:escalate-unconfirmed-reservations';

    /**
     * @var string
     */
    protected $description = 'Eskalasi reservasi prioritas tinggi yang belum dikonfirmasi setelah 15 menit (BR-9)';

    public function handle(BranchNotificationDispatcher $dispatcher): int
    {
        $cutoff = now()->subMinutes(15);

        $candidates = Reservation::query()
            ->with(['branch', 'customer', 'capacitySlot', 'notificationLogs'])
            ->where('status', ReservationStatus::Pending)
            ->where('created_at', '<=', $cutoff)
            ->whereDoesntHave('notificationLogs', function ($query): void {
                $query->where('kind', ReservationNotificationKind::ESCALATION)
                    ->whereIn('status', [
                        NotificationStatus::Sent->value,
                        NotificationStatus::Queued->value,
                        NotificationStatus::Failed->value,
                    ]);
            })
            ->orderBy('created_at')
            ->get();

        $escalatedCount = 0;

        foreach ($candidates as $reservation) {
            $hasHighPriorityLog = $reservation->notificationLogs
                ->contains('kind', ReservationNotificationKind::HIGH_PRIORITY);

            if (! $hasHighPriorityLog && ! ReservationPriorityDetector::isHighPriority($reservation)) {
                continue;
            }

            try {
                $dispatcher->dispatchEscalation($reservation);
                $escalatedCount++;
            } catch (Throwable $e) {
                report($e);
                $this->error("Gagal menjadwalkan eskalasi untuk reservasi {$reservation->id}.");
            }
        }

        $this->info("Eskalasi dijadwalkan untuk {$escalatedCount} reservasi prioritas tinggi.");

        return self::SUCCESS;
    }
}
