<?php

namespace App\Jobs;

use App\Enums\NotificationStatus;
use App\Models\Reservation;
use App\Services\WhatsApp\WhatsAppNotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;
use Throwable;

/**
 * Mengirim notifikasi email transaksional pelanggan secara antre (queue + retry)
 * untuk tanda terima pending, konfirmasi pembayaran/refund, dan ubah/batal mandiri.
 */
class SendCustomerReservationEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = WhatsAppNotificationService::MAX_ATTEMPTS;

    /** @var list<int> */
    public array $backoff = [60, 120];

    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public readonly int $reservationId,
        public readonly string $kind,
        public readonly array $context = [],
    ) {}

    public function handle(WhatsAppNotificationService $service): void
    {
        $reservation = Reservation::find($this->reservationId);
        if ($reservation === null) {
            return;
        }

        if (! WhatsAppNotificationService::isStatusValidForKind($reservation->status, $this->kind)) {
            return;
        }

        $log = $service->send($reservation, $this->kind, $this->context);

        if ($log->status === NotificationStatus::Queued) {
            throw new RuntimeException($log->last_error ?? 'Pengiriman email pelanggan gagal.');
        }
    }

    public function failed(Throwable $e): void
    {
        try {
            $reservation = Reservation::find($this->reservationId);
            if ($reservation !== null) {
                app(WhatsAppNotificationService::class)->finalizeFailure(
                    $reservation,
                    $this->kind,
                    $e->getMessage(),
                );
            }
        } catch (Throwable $inner) {
            report($inner);
        }
    }
}
