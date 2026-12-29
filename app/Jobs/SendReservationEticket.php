<?php

namespace App\Jobs;

use App\Enums\NotificationStatus;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Services\WhatsApp\WhatsAppNotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;
use Throwable;

class SendReservationEticket implements ShouldQueue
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

    public function __construct(
        public readonly int $reservationId,
        public readonly bool $isAutoConfirmed = false,
    ) {}

    /**
     * Kirim e-tiket setelah reservasi dikonfirmasi.
     *
     * Bila percobaan gagal, job melempar exception supaya queue
     * mengulanginya (backoff di atas). Kegagalan dicatat di
     * notification_logs beserta fallback wa.me — proses utama
     * (perubahan status reservasi) tidak pernah dibatalkan oleh job ini.
     */
    public function handle(WhatsAppNotificationService $service): void
    {
        $reservation = Reservation::find($this->reservationId);

        if ($reservation === null || $reservation->status !== ReservationStatus::Confirmed || $reservation->hasStarted()) {
            return;
        }

        $log = $service->send($reservation, WhatsAppNotificationService::KIND_ETICKET, [
            'auto_triggered' => $this->isAutoConfirmed,
        ]);

        if ($log->status === NotificationStatus::Queued) {
            throw new RuntimeException(
                $log->last_error ?? 'Pengiriman e-tiket email pelanggan gagal.'
            );
        }
    }

    /**
     * Dipanggil queue saat job dinyatakan gagal (percobaan habis):
     * finalisasi log sebagai gagal beserta tautan wa.me agar admin
     * bisa mengirim e-tiket secara manual.
     */
    public function failed(Throwable $e): void
    {
        try {
            $reservation = Reservation::find($this->reservationId);

            if ($reservation !== null) {
                app(WhatsAppNotificationService::class)->finalizeFailure(
                    $reservation,
                    WhatsAppNotificationService::KIND_ETICKET,
                    $e->getMessage()
                );
            }
        } catch (Throwable $inner) {
            report($inner);
        }
    }
}
