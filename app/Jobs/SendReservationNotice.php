<?php

namespace App\Jobs;

use App\Enums\NotificationStatus;
use App\Models\Reservation;
use App\Services\WhatsApp\WhatsAppGatewayException;
use App\Services\WhatsApp\WhatsAppNotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Kabar ke pelanggan saat cabang membatalkan atau memindahkan reservasinya. */
class SendReservationNotice implements ShouldQueue
{
    use Queueable;

    public int $tries = WhatsAppNotificationService::MAX_ATTEMPTS;

    /** @var list<int> */
    public array $backoff = [60, 120];

    public function __construct(public readonly int $reservationId, public readonly string $kind) {}

    /** Tidak pernah melempar: perubahan status tidak boleh batal karena kabarnya gagal. */
    public static function notify(Reservation $reservation, string $kind): void
    {
        if ($reservation->hasStarted()) {
            return;
        }

        try {
            self::dispatch($reservation->id, $kind);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function handle(WhatsAppNotificationService $service): void
    {
        $reservation = $this->reservation();

        if ($reservation === null) {
            return;
        }

        $log = $service->send($reservation, $this->kind);

        if ($log->status === NotificationStatus::Queued) {
            throw new WhatsAppGatewayException($log->last_error ?? 'Pengiriman WhatsApp gagal.');
        }
    }

    public function failed(Throwable $e): void
    {
        try {
            $reservation = $this->reservation();

            if ($reservation !== null) {
                app(WhatsAppNotificationService::class)->finalizeFailure($reservation, $this->kind, $e->getMessage());
            }
        } catch (Throwable $inner) {
            report($inner);
        }
    }

    /** Kabar yang sudah tidak sesuai status terbaru tidak dikirim. */
    private function reservation(): ?Reservation
    {
        $reservation = Reservation::find($this->reservationId);

        return $reservation?->status === WhatsAppNotificationService::statusFor($this->kind) ? $reservation : null;
    }
}
