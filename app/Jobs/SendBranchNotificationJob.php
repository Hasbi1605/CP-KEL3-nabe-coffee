<?php

namespace App\Jobs;

use App\Enums\NotificationStatus;
use App\Models\NotificationLog;
use App\Models\Reservation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;
use Throwable;

abstract class SendBranchNotificationJob implements ShouldQueue
{
    use Queueable;

    public const MAX_ATTEMPTS = 3;

    public int $tries = self::MAX_ATTEMPTS;

    /** @var list<int> */
    public array $backoff = [60, 120];

    public function __construct(
        public int $notificationLogId,
        public int $reservationId,
        public int $branchId,
        public string $subject,
    ) {}

    /**
     * Kirim notifikasi untuk satu channel pada cabang terkait dan
     * catat status, jumlah percobaan, serta error terakhir di notification_logs.
     */
    final public function handle(): void
    {
        $log = NotificationLog::find($this->notificationLogId);
        if ($log === null || $log->isSent() || $log->isFailed()) {
            return;
        }

        $reservation = Reservation::with(['branch', 'customer', 'capacitySlot'])->find($this->reservationId);

        if ($reservation === null || (int) $reservation->branch_id !== $this->branchId) {
            $log->update([
                'status' => NotificationStatus::Failed,
                'attempts' => max($log->attempts, 1),
                'last_error' => 'Isolasi cabang tidak cocok atau reservasi tidak ditemukan.',
            ]);

            return;
        }

        if (trim((string) $log->recipient) === '') {
            $log->update([
                'status' => NotificationStatus::Failed,
                'attempts' => max($log->attempts, 1),
                'last_error' => 'Tujuan notifikasi cabang belum dikonfigurasi.',
            ]);

            return;
        }

        $attempts = $log->attempts + 1;

        try {
            $payload = $this->deliver($log, $reservation);

            $log->update([
                'status' => NotificationStatus::Sent,
                'attempts' => $attempts,
                'last_error' => null,
                'payload' => $payload !== null ? json_encode($payload) : null,
                'sent_at' => now(),
            ]);
        } catch (Throwable $e) {
            $status = $attempts >= self::MAX_ATTEMPTS
                ? NotificationStatus::Failed
                : NotificationStatus::Queued;

            $log->update([
                'status' => $status,
                'attempts' => $attempts,
                'last_error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    public function failed(Throwable $e): void
    {
        try {
            $log = NotificationLog::find($this->notificationLogId);
            if ($log === null || $log->isSent()) {
                return;
            }

            $log->update([
                'status' => NotificationStatus::Failed,
                'attempts' => max($log->attempts, 1),
                'last_error' => $e->getMessage(),
            ]);
        } catch (Throwable $inner) {
            report($inner);
        }
    }

    /**
     * Eksekusi pengiriman spesifik channel. Melempar exception jika gagal.
     *
     * @return array<string, mixed>|null
     *
     * @throws RuntimeException
     */
    abstract protected function deliver(NotificationLog $log, Reservation $reservation): ?array;
}
