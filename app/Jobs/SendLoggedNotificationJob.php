<?php

namespace App\Jobs;

use App\Enums\NotificationStatus;
use App\Mail\ReservationNotificationMail;
use App\Models\NotificationLog;
use App\Notifications\BranchNotificationDispatcher;
use App\Notifications\TelegramBotClient;
use App\Services\Security\EmailBudgetService;
use App\Services\WhatsApp\WhatsAppGateway;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

abstract class SendLoggedNotificationJob implements ShouldQueue
{
    use Queueable;

    public const MAX_ATTEMPTS = 3;

    public int $tries = self::MAX_ATTEMPTS;

    /** @var list<int> */
    public array $backoff = [60, 120];

    public function __construct(
        public int $notificationLogId,
        public string $subject,
    ) {}

    /**
     * Kirim notifikasi untuk satu channel dan catat status, jumlah
     * percobaan, serta error terakhir di notification_logs.
     */
    final public function handle(): void
    {
        $log = NotificationLog::find($this->notificationLogId);
        if ($log === null || $log->isSent() || $log->isFailed()) {
            return;
        }

        $blocker = $this->blocker($log)
            ?? $this->channelBlocker($log)
            ?? (trim((string) $log->recipient) === '' ? 'Tujuan notifikasi cabang belum dikonfigurasi.' : null);

        if ($blocker !== null) {
            $log->update([
                'status' => NotificationStatus::Failed,
                'attempts' => max($log->attempts, 1),
                'last_error' => $blocker,
            ]);

            return;
        }

        $attempts = $log->attempts + 1;

        try {
            $payload = $this->deliver($log);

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

    /** Alasan notifikasi tidak boleh dikirim, atau null bila boleh. */
    abstract protected function blocker(NotificationLog $log): ?string;

    /**
     * Eksekusi pengiriman spesifik channel. Melempar exception jika gagal.
     *
     * @return array<string, mixed>|null
     *
     * @throws RuntimeException
     */
    abstract protected function deliver(NotificationLog $log): ?array;

    /** @return array<string, mixed> */
    protected function sendTelegram(NotificationLog $log): array
    {
        return app(TelegramBotClient::class)->sendMessage($log->recipient, (string) $log->message);
    }

    /** @return array<string, mixed> */
    protected function sendWhatsAppGroup(NotificationLog $log): array
    {
        $result = app(WhatsAppGateway::class)->send($log->recipient, (string) $log->message);

        if (! $result->ok) {
            throw new RuntimeException($result->error ?? 'Gateway WhatsApp menolak pengiriman.');
        }

        return ['message_id' => $result->messageId, 'group_jid' => $log->recipient];
    }

    private function channelBlocker(NotificationLog $log): ?string
    {
        if ($log->channel !== BranchNotificationDispatcher::CHANNEL_WHATSAPP) {
            return null;
        }

        if (trim((string) $log->recipient) === '') {
            return 'Grup WhatsApp admin (WHATSAPP_ADMIN_GROUP_JID) belum dikonfigurasi.';
        }

        if (! (bool) config('services.whatsapp.enabled', false)) {
            return 'Gateway WhatsApp tidak aktif.';
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $viewData
     * @return array<string, mixed>
     */
    protected function sendEmail(NotificationLog $log, ?string $htmlView = null, array $viewData = []): array
    {
        Mail::to($log->recipient)->send(
            new ReservationNotificationMail($this->subject, (string) $log->message, $htmlView, $viewData)
        );

        app(EmailBudgetService::class)->recordSent((string) $log->recipient, countForRecipient: false);

        return ['email' => $log->recipient];
    }
}
