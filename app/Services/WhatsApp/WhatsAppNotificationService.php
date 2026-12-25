<?php

namespace App\Services\WhatsApp;

use App\Enums\NotificationStatus;
use App\Enums\ReservationStatus;
use App\Mail\ReservationNotificationMail;
use App\Models\NotificationLog;
use App\Models\Reservation;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Pengirim notifikasi transaksional ke pelanggan (e-tiket konfirmasi,
 * pengingat H-1, pembatalan, dan pindah jadwal).
 *
 * Keputusan PM (25 Des 2026): email menjadi kanal utama ke pelanggan;
 * bot WhatsApp (Baileys) tidak mengirim pesan ke pelanggan dan hanya
 * dipakai di grup admin. Tautan manual wa.me tetap dicatat bila pengiriman
 * email gagal agar admin dapat menghubungi pelanggan secara manual.
 */
class WhatsAppNotificationService
{
    public const MAX_ATTEMPTS = 3;

    public const CHANNEL_EMAIL = 'email';

    public const KIND_ETICKET = 'eticket';

    public const KIND_REMINDER = 'reminder';

    public const KIND_REJECTED = 'rejected';

    public const KIND_MOVED = 'moved';

    /** @var list<string> */
    public const CUSTOMER_KINDS = [
        self::KIND_ETICKET,
        self::KIND_REMINDER,
        self::KIND_REJECTED,
        self::KIND_MOVED,
    ];

    public static function isCustomerKind(string $kind): bool
    {
        return in_array($kind, self::CUSTOMER_KINDS, true);
    }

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

    private function subject(Reservation $reservation, string $kind): string
    {
        return '[Nabe Coffee] '.match ($kind) {
            self::KIND_REMINDER => 'Pengingat Reservasi Besok',
            self::KIND_REJECTED => 'Reservasi Dibatalkan',
            self::KIND_MOVED => 'Jadwal Reservasi Dipindah',
            default => 'E-Tiket Reservasi',
        }.' — '.$reservation->reservation_code;
    }

    /**
     * Satu percobaan pengiriman email ke pelanggan. Mencatat setiap percobaan
     * ke notification_logs (PRD BR-8): tujuan, channel email, status, retry,
     * dan error terakhir. Bila gagal, tautan wa.me dicatat sebagai cadangan
     * manual — proses pemanggil (mis. perubahan status) tidak dibatalkan.
     */
    public function attempt(Reservation $reservation, string $kind, string $message): NotificationLog
    {
        $reservation->loadMissing('customer');

        $existing = NotificationLog::query()
            ->where('reservation_id', $reservation->id)
            ->where('kind', $kind)
            ->where('channel', self::CHANNEL_EMAIL)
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

        $email = trim($reservation->contactEmail());

        $log = $existing ?? NotificationLog::create([
            'reservation_id' => $reservation->id,
            'kind' => $kind,
            'recipient' => $email,
            'channel' => self::CHANNEL_EMAIL,
            'status' => NotificationStatus::Queued,
            'message' => $message,
        ]);

        $log->update([
            'recipient' => $email,
            'message' => $message,
        ]);

        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return $this->markFailed(
                $log,
                'Email pelanggan belum diisi atau tidak valid.',
                $reservation,
                $message,
            );
        }

        try {
            Mail::to($email)->send(new ReservationNotificationMail(
                $this->subject($reservation, $kind),
                $message,
            ));
        } catch (Throwable $e) {
            return $this->markAttemptFailed($log, $e->getMessage(), $reservation, $message);
        }

        $log->update([
            'status' => NotificationStatus::Sent,
            'attempts' => $log->attempts + 1,
            'last_error' => null,
            'fallback_url' => null,
            'payload' => json_encode(['email' => $email]),
            'sent_at' => now(),
        ]);

        return $log->refresh();
    }

    /**
     * Finalisasi kegagalan untuk satu reservasi+jenis: dipakai oleh
     * failed() job saat queue menyatakan job gagal (mis. setelah
     * percobaan terakhir). Tidak mengirim apa pun; hanya mencatat
     * status gagal beserta tautan wa.me sebagai cadangan manual.
     */
    public function finalizeFailure(Reservation $reservation, string $kind, string $error): ?NotificationLog
    {
        $reservation->loadMissing('customer');

        $log = NotificationLog::query()
            ->where('reservation_id', $reservation->id)
            ->where('kind', $kind)
            ->where('channel', self::CHANNEL_EMAIL)
            ->latest('id')
            ->first();

        if ($log === null) {
            $message = $this->message($reservation, $kind);

            $log = NotificationLog::create([
                'reservation_id' => $reservation->id,
                'kind' => $kind,
                'recipient' => trim($reservation->contactEmail()),
                'channel' => self::CHANNEL_EMAIL,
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

        // Batas percobaan tercapai: nyatakan gagal dan simpan tautan wa.me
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
        $phone = WaMeLink::normalizePhone((string) ($reservation->customer?->phone ?? ''));

        $log->update([
            'status' => NotificationStatus::Failed,
            'attempts' => max($log->attempts, 1),
            'last_error' => $error,
            'fallback_url' => $phone !== '' ? WaMeLink::url($phone, $message) : null,
        ]);

        return $log->refresh();
    }
}
