<?php

namespace App\Services\WhatsApp;

use App\Enums\NotificationStatus;
use App\Models\NotificationLog;
use App\Models\Reservation;
use Throwable;

class WhatsAppNotificationService
{
    public const MAX_ATTEMPTS = 3;

    public const KIND_ETICKET = 'eticket';

    public const KIND_REMINDER = 'reminder';

    public function __construct(private readonly WhatsAppGateway $gateway) {}

    /**
     * Kirim e-tiket untuk satu reservasi yang sudah confirmed.
     * Idempotent: reservasi yang e-tiketnya sudah terkirim tidak dikirim lagi.
     */
    public function sendEticket(Reservation $reservation): NotificationLog
    {
        return $this->attempt(
            $reservation,
            self::KIND_ETICKET,
            ReservationMessageTemplates::eticket($reservation)
        );
    }

    /**
     * Kirim pengingat H-1 untuk satu reservasi. Idempotent per reservasi.
     */
    public function sendReminder(Reservation $reservation): NotificationLog
    {
        return $this->attempt(
            $reservation,
            self::KIND_REMINDER,
            ReservationMessageTemplates::reminder($reservation)
        );
    }

    /**
     * Satu percobaan pengiriman. Mencatat setiap percobaan ke
     * notification_logs (PRD BR-8): tujuan, channel, status, retry,
     * dan error terakhir. Bila gateway mati atau tidak aktif, kegagalan
     * dicatat beserta tautan wa.me sebagai fallback — proses pemanggil
     * (mis. perubahan status reservasi) tidak pernah dibatalkan.
     */
    public function attempt(Reservation $reservation, string $kind, string $message): NotificationLog
    {
        $existing = NotificationLog::query()
            ->where('reservation_id', $reservation->id)
            ->where('kind', $kind)
            ->latest('id')
            ->first();

        // Idempotent untuk isi pesan (jadwal) yang sama: bila reservasi dijadwal
        // ulang dan dikonfirmasi ulang, isi pesan berubah sehingga e-tiket baru dikirim.
        if ($existing !== null && ($existing->isSent() || $existing->isFailed())) {
            if ($existing->message === $message) {
                return $existing;
            }

            $existing = null;
        }

        $recipient = WaMeLink::normalizePhone((string) ($reservation->customer?->phone ?? ''));

        $log = $existing ?? NotificationLog::create([
            'reservation_id' => $reservation->id,
            'kind' => $kind,
            'recipient' => $recipient,
            'channel' => 'whatsapp',
            'status' => NotificationStatus::Queued,
            'message' => $message,
        ]);

        $log->update([
            'recipient' => $recipient,
            'message' => $message,
        ]);

        if (! (bool) config('services.whatsapp.enabled', false)) {
            return $this->markFailed(
                $log,
                'Gateway WhatsApp tidak aktif.',
                $reservation,
                $message
            );
        }

        try {
            $result = $this->gateway->send($log->recipient, $message);
        } catch (Throwable $e) {
            return $this->markAttemptFailed($log, $e->getMessage(), $reservation, $message);
        }

        if (! $result->ok) {
            return $this->markAttemptFailed(
                $log,
                $result->error ?? 'Gateway WhatsApp menolak pengiriman.',
                $reservation,
                $message
            );
        }

        $log->update([
            'status' => NotificationStatus::Sent,
            'attempts' => $log->attempts + 1,
            'last_error' => null,
            'fallback_url' => null,
            'payload' => json_encode(['message_id' => $result->messageId]),
            'sent_at' => now(),
        ]);

        return $log->refresh();
    }

    /**
     * Finalisasi kegagalan untuk satu reservasi+jenis: dipakai oleh
     * failed() job saat queue menyatakan job gagal (mis. setelah
     * percobaan terakhir). Tidak mengirim apa pun; hanya mencatat
     * status gagal beserta tautan wa.me sebagai fallback.
     */
    public function finalizeFailure(Reservation $reservation, string $kind, string $error): ?NotificationLog
    {
        $log = NotificationLog::query()
            ->where('reservation_id', $reservation->id)
            ->where('kind', $kind)
            ->latest('id')
            ->first();

        if ($log === null) {
            $message = $kind === self::KIND_REMINDER
                ? ReservationMessageTemplates::reminder($reservation)
                : ReservationMessageTemplates::eticket($reservation);

            $log = NotificationLog::create([
                'reservation_id' => $reservation->id,
                'kind' => $kind,
                'recipient' => WaMeLink::normalizePhone((string) ($reservation->customer?->phone ?? '')),
                'channel' => 'whatsapp',
                'status' => NotificationStatus::Queued,
                'message' => $message,
            ]);
        }

        if ($log->isSent()) {
            return $log;
        }

        return $this->markFailed($log, $error, $reservation, $log->message ?? '');
    }

    private function markAttemptFailed(
        NotificationLog $log,
        string $error,
        Reservation $reservation,
        string $message,
    ): NotificationLog {
        $attempts = $log->attempts + 1;

        $log->update([
            'attempts' => $attempts,
            'last_error' => $error,
        ]);

        // Batas percobaan tercapai: nyatakan gagal dan simpan fallback wa.me
        // agar admin bisa mengirim manual. Di bawah batas, status tetap
        // antre supaya job bisa retry dengan backoff.
        if ($attempts >= self::MAX_ATTEMPTS) {
            return $this->markFailed($log, $error, $reservation, $message);
        }

        return $log->refresh();
    }

    private function markFailed(
        NotificationLog $log,
        string $error,
        Reservation $reservation,
        string $message,
    ): NotificationLog {
        $log->update([
            'status' => NotificationStatus::Failed,
            'attempts' => max($log->attempts, 1),
            'last_error' => $error,
            'fallback_url' => WaMeLink::url((string) ($reservation->customer?->phone ?? ''), $message),
        ]);

        return $log->refresh();
    }
}
