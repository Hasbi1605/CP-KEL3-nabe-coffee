<?php

namespace App\Services\WhatsApp;

use App\Enums\NotificationStatus;
use App\Enums\ReservationStatus;
use App\Mail\ReservationNotificationMail;
use App\Models\NotificationLog;
use App\Models\Reservation;
use Illuminate\Support\Facades\Mail;
use Throwable;

class WhatsAppNotificationService
{
    public const MAX_ATTEMPTS = 3;

    public const KIND_ETICKET = 'eticket';

    public const KIND_REMINDER = 'reminder';

    public const KIND_REJECTED = 'rejected';

    public const KIND_MOVED = 'moved';

    public function __construct(private readonly WhatsAppGateway $gateway) {}

    /** Status reservasi yang membuat satu jenis pesan masih relevan. */
    public static function statusFor(string $kind): ReservationStatus
    {
        return match ($kind) {
            self::KIND_REJECTED => ReservationStatus::Canceled,
            self::KIND_MOVED => ReservationStatus::Rescheduled,
            default => ReservationStatus::Confirmed,
        };
    }

    /**
     * Kirim e-tiket untuk satu reservasi yang sudah confirmed.
     * Idempotent: reservasi yang e-tiketnya sudah terkirim tidak dikirim lagi.
     */
    public function sendEticket(Reservation $reservation): NotificationLog
    {
        return $this->send($reservation, self::KIND_ETICKET);
    }

    /**
     * Kirim pengingat H-1 untuk satu reservasi. Idempotent per reservasi.
     */
    public function sendReminder(Reservation $reservation): NotificationLog
    {
        return $this->send($reservation, self::KIND_REMINDER);
    }

    public function send(Reservation $reservation, string $kind): NotificationLog
    {
        return $this->attempt($reservation, $kind, $this->message($reservation, $kind));
    }

    private function message(Reservation $reservation, string $kind): string
    {
        return match ($kind) {
            self::KIND_REMINDER => ReservationMessageTemplates::reminder($reservation),
            self::KIND_REJECTED => ReservationMessageTemplates::rejected($reservation),
            self::KIND_MOVED => ReservationMessageTemplates::moved($reservation),
            default => ReservationMessageTemplates::eticket($reservation),
        };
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
            ->where('channel', 'whatsapp')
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
            ->where('channel', 'whatsapp')
            ->latest('id')
            ->first();

        if ($log === null) {
            $message = $this->message($reservation, $kind);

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

        // Fallback email pelanggan (PRD BR-7 / D4) bila gateway WhatsApp gagal/nonaktif
        // dan pelanggan memiliki alamat email valid. Kegagalan email tidak boleh membatalkan proses utama.
        $this->attemptCustomerEmailFallback($reservation, $log->kind, $message);

        return $log->refresh();
    }

    private function attemptCustomerEmailFallback(Reservation $reservation, string $kind, string $message): void
    {
        if (trim($message) === '') {
            return;
        }

        $reservation->loadMissing('customer');
        $email = trim($reservation->contactEmail());

        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return;
        }

        $alreadySent = NotificationLog::query()
            ->where('reservation_id', $reservation->id)
            ->where('kind', $kind)
            ->where('channel', 'email')
            ->where('status', NotificationStatus::Sent->value)
            ->where('message', $message)
            ->exists();

        if ($alreadySent) {
            return;
        }

        $subject = '[Nabe Coffee] '.match ($kind) {
            self::KIND_REMINDER => 'Pengingat Reservasi Besok',
            self::KIND_REJECTED => 'Reservasi Dibatalkan',
            self::KIND_MOVED => 'Jadwal Reservasi Dipindah',
            default => 'E-Tiket Reservasi',
        }.' — '.$reservation->reservation_code;

        try {
            Mail::to($email)->send(new ReservationNotificationMail($subject, $message));

            NotificationLog::create([
                'reservation_id' => $reservation->id,
                'kind' => $kind,
                'recipient' => $email,
                'channel' => 'email',
                'status' => NotificationStatus::Sent,
                'attempts' => 1,
                'message' => $message,
                'payload' => json_encode(['fallback_for' => 'whatsapp', 'email' => $email]),
                'sent_at' => now(),
            ]);
        } catch (Throwable $e) {
            report($e);

            NotificationLog::create([
                'reservation_id' => $reservation->id,
                'kind' => $kind,
                'recipient' => $email,
                'channel' => 'email',
                'status' => NotificationStatus::Failed,
                'attempts' => 1,
                'last_error' => $e->getMessage(),
                'message' => $message,
            ]);
        }
    }
}
