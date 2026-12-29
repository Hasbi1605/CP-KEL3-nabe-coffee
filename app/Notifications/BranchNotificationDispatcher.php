<?php

namespace App\Notifications;

use App\Enums\NotificationStatus;
use App\Jobs\SendBranchEmailNotification;
use App\Jobs\SendBranchTelegramNotification;
use App\Jobs\SendBranchWhatsAppNotification;
use App\Models\Branch;
use App\Models\NotificationLog;
use App\Models\Reservation;
use App\Services\Reservation\BookingCircuitBreaker;
use App\Services\WhatsApp\WhatsAppBotSettingsService;
use Throwable;

class BranchNotificationDispatcher
{
    public const CHANNEL_TELEGRAM = 'telegram';

    public const CHANNEL_EMAIL = 'email';

    public const CHANNEL_WHATSAPP = 'whatsapp';

    /**
     * Dispatch notifikasi reservasi baru + event prioritas tinggi bila memenuhi syarat BR-4.
     *
     * @param  array<string, mixed>  $context
     */
    public function dispatchNewReservation(Reservation $reservation, array $context = []): void
    {
        // Kirim tepat 1 notifikasi per reservasi baru: bila prioritas tinggi,
        // langsung gunakan jenis HIGH_PRIORITY agar tidak mengirim 2 email/pesan dobel.
        $kind = ReservationPriorityDetector::isHighPriority($reservation, $context)
            ? ReservationNotificationKind::HIGH_PRIORITY
            : ReservationNotificationKind::NEW_RESERVATION;

        $this->dispatch($reservation, $kind, $context);
    }

    /**
     * Dispatch notifikasi perubahan status reservasi ke cabang terkait.
     *
     * @param  array<string, mixed>  $context
     */
    public function dispatchStatusChanged(Reservation $reservation, ?string $previousStatus = null, array $context = []): void
    {
        $this->dispatch($reservation, ReservationNotificationKind::STATUS_CHANGED, array_merge(
            ['previous_status' => $previousStatus],
            $context,
        ));
    }

    /**
     * Dispatch notifikasi pembatalan reservasi ke cabang terkait.
     *
     * @param  array<string, mixed>  $context
     */
    public function dispatchCanceled(Reservation $reservation, array $context = []): void
    {
        $this->dispatch($reservation, ReservationNotificationKind::CANCELED, $context);
    }

    /**
     * Dispatch notifikasi eskalasi 15 menit (BR-9) ke cabang terkait.
     */
    public function dispatchEscalation(Reservation $reservation): void
    {
        $this->dispatch($reservation, ReservationNotificationKind::ESCALATION);
    }

    /**
     * Kirim ke email penanggung jawab cabang milik reservasi dan satu grup
     * WhatsApp admin. Telegram hanya cadangan: dilewati tanpa log selama
     * TELEGRAM_ENABLED=false (PRD D9).
     *
     * @param  array<string, mixed>  $context
     */
    public function dispatch(Reservation $reservation, string $kind, array $context = []): void
    {
        $reservation->loadMissing(['branch', 'customer', 'capacitySlot']);
        $branch = $reservation->branch;

        if ($branch === null) {
            return;
        }

        $subject = ReservationNotificationMessage::subject($reservation, $kind);
        $body = ReservationNotificationMessage::body($reservation, $kind, $context);

        if (self::telegramEnabled()) {
            $this->dispatchForChannel(
                $reservation,
                $branch,
                self::CHANNEL_TELEGRAM,
                $this->resolveTelegramChatId($branch),
                $kind,
                $subject,
                $body,
                $context,
            );
        }

        $isBurstKind = in_array($kind, [
            ReservationNotificationKind::NEW_RESERVATION,
            ReservationNotificationKind::HIGH_PRIORITY,
            ReservationNotificationKind::ESCALATION,
        ], true);
        $circuitBreaker = app(BookingCircuitBreaker::class);
        $reservationDate = $reservation->reservation_date?->toDateString() ?? today()->toDateString();
        $activeScope = $isBurstKind ? $circuitBreaker->activeAlertScope((int) $branch->id, $reservationDate) : null;
        $circuitActive = $activeScope !== null;

        if ($circuitActive) {
            $context = array_merge($context, [
                'circuit_breaker_active' => true,
                'circuit_scope' => $activeScope['scope'],
            ]);
        }

        $picEmail = trim((string) ($branch->pic_email ?? ''));
        $this->dispatchForChannel(
            $reservation,
            $branch,
            self::CHANNEL_EMAIL,
            $picEmail,
            $kind,
            $subject,
            $body,
            $context,
        );

        $adminGroupJid = $this->resolveWhatsAppAdminGroupJid();
        $whatsappActive = (bool) config('services.whatsapp.enabled', false);
        $skipWhatsApp = ($context['skip_whatsapp_group'] ?? false) === true || $circuitActive;

        if ($circuitActive && ($adminGroupJid !== '' || $whatsappActive)) {
            $circuitBreaker->sendSummaryAlertIfNeeded($reservation, $activeScope['reason'], $activeScope['scope']);
        }

        if (! $skipWhatsApp && ($adminGroupJid !== '' || $whatsappActive)) {
            $whatsappBody = ReservationNotificationMessage::whatsappGroupBody($reservation, $kind, $context);
            $this->dispatchForChannel(
                $reservation,
                $branch,
                self::CHANNEL_WHATSAPP,
                $adminGroupJid,
                $kind,
                $subject,
                $whatsappBody,
                $context,
            );
        }
    }

    public static function telegramEnabled(): bool
    {
        return (bool) config('services.telegram.enabled', false);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function dispatchForChannel(
        Reservation $reservation,
        Branch $branch,
        string $channel,
        string $recipient,
        string $kind,
        string $subject,
        string $body,
        array $context = [],
    ): void {
        if ($this->shouldSkipDuplicate($reservation->id, $kind, $channel)) {
            return;
        }

        $contextPayload = $context !== [] ? json_encode(['context' => $context]) : null;

        if ($recipient === '') {
            $missingError = match ($channel) {
                self::CHANNEL_TELEGRAM => 'Telegram chat ID cabang belum dikonfigurasi.',
                self::CHANNEL_WHATSAPP => 'Grup WhatsApp admin (WHATSAPP_ADMIN_GROUP_JID) belum dikonfigurasi.',
                default => 'Email penanggung jawab cabang belum dikonfigurasi.',
            };

            NotificationLog::create([
                'reservation_id' => $reservation->id,
                'kind' => $kind,
                'recipient' => '',
                'channel' => $channel,
                'status' => NotificationStatus::Failed,
                'attempts' => 1,
                'last_error' => $missingError,
                'message' => $body,
                'payload' => $contextPayload,
            ]);

            return;
        }

        $log = NotificationLog::create([
            'reservation_id' => $reservation->id,
            'kind' => $kind,
            'recipient' => $recipient,
            'channel' => $channel,
            'status' => NotificationStatus::Queued,
            'attempts' => 0,
            'message' => $body,
            'payload' => $contextPayload,
        ]);

        try {
            if ($channel === self::CHANNEL_TELEGRAM) {
                SendBranchTelegramNotification::dispatch($log->id, $reservation->id, $branch->id, $subject);

                return;
            }

            if ($channel === self::CHANNEL_WHATSAPP) {
                SendBranchWhatsAppNotification::dispatch($log->id, $reservation->id, $branch->id, $subject);

                return;
            }

            SendBranchEmailNotification::dispatch($log->id, $reservation->id, $branch->id, $subject);
        } catch (Throwable $e) {
            // Kegagalan satu channel (mis. pada driver sync) tidak boleh
            // menggagalkan pengiriman channel lain maupun proses utama reservasi.
            report($e);
        }
    }

    private function shouldSkipDuplicate(int $reservationId, string $kind, string $channel): bool
    {
        if ($kind === ReservationNotificationKind::STATUS_CHANGED) {
            return false;
        }

        $statuses = [
            NotificationStatus::Sent->value,
            NotificationStatus::Queued->value,
        ];

        // Untuk eskalasi cron per menit, sertakan status Failed agar cabang
        // tanpa Telegram/email atau provider down tidak membanjiri tabel log.
        if ($kind === ReservationNotificationKind::ESCALATION) {
            $statuses[] = NotificationStatus::Failed->value;
        }

        return NotificationLog::query()
            ->where('reservation_id', $reservationId)
            ->where('kind', $kind)
            ->where('channel', $channel)
            ->whereIn('status', $statuses)
            ->exists();
    }

    public function resolveTelegramChatId(Branch $branch): string
    {
        $fromDb = trim((string) ($branch->telegram_chat_id ?? ''));
        if ($fromDb !== '') {
            return $fromDb;
        }

        return trim((string) config("services.telegram.branch_chat_ids.{$branch->id}", ''));
    }

    public function resolveWhatsAppAdminGroupJid(): string
    {
        return app(WhatsAppBotSettingsService::class)->adminGroupJid();
    }
}
