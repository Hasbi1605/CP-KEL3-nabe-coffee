<?php

namespace App\Console\Commands;

use App\Enums\NotificationStatus;
use App\Enums\ReservationStatus;
use App\Jobs\SendReservationReminder;
use App\Models\CapacitySlot;
use App\Models\Reservation;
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

    public function handle(): int
    {
        $tomorrow = today()->addDay()->format('Y-m-d');

        // Rombongan besar (prioritas tinggi, PRD BR-4) didahulukan. Skor
        // risiko no-show asli dari tugas 6.3 belum ada, jadi ini proksinya.
        $reservations = Reservation::query()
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
