<?php

namespace App\Jobs;

use App\Enums\NotificationStatus;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Services\WhatsApp\WhatsAppGatewayException;
use App\Services\WhatsApp\WhatsAppNotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SendReservationReminder implements ShouldQueue
{
    use Queueable;

    /**
     * Percobaan ulang oleh queue bila pengiriman gagal, dengan backoff.
     * Catatan perilaku driver sync (test/dev): driver sync tidak
     * mengulang job — kegagalan pertama langsung memanggil failed().
     */
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 120];

    public function __construct(public readonly int $reservationId) {}

    /**
     * Kirim pengingat H-1. Hanya untuk reservasi yang masih confirmed;
     * reservasi yang sudah dibatalkan dilewati. Bila percobaan gagal,
     * job melempar exception supaya queue mengulanginya.
     */
    public function handle(WhatsAppNotificationService $service): void
    {
        $reservation = Reservation::find($this->reservationId);

        if ($reservation === null || $reservation->status !== ReservationStatus::Confirmed) {
            return;
        }

        $log = $service->sendReminder($reservation);

        if ($log->status === NotificationStatus::Queued) {
            throw new WhatsAppGatewayException(
                $log->last_error ?? 'Pengiriman pengingat WhatsApp gagal.'
            );
        }
    }

    /**
     * Dipanggil queue saat job dinyatakan gagal (percobaan habis):
     * finalisasi log sebagai gagal beserta tautan wa.me agar admin
     * bisa mengirim pengingat secara manual.
     */
    public function failed(Throwable $e): void
    {
        try {
            $reservation = Reservation::find($this->reservationId);

            if ($reservation !== null) {
                app(WhatsAppNotificationService::class)->finalizeFailure(
                    $reservation,
                    WhatsAppNotificationService::KIND_REMINDER,
                    $e->getMessage()
                );
            }
        } catch (Throwable $inner) {
            report($inner);
        }
    }
}
