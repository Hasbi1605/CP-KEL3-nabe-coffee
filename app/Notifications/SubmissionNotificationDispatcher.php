<?php

namespace App\Notifications;

use App\Enums\InquiryType;
use App\Enums\NotificationStatus;
use App\Enums\UserRole;
use App\Jobs\SendSubmissionNotification;
use App\Models\Branch;
use App\Models\Inquiry;
use App\Models\JobApplication;
use App\Models\NotificationLog;
use App\Models\User;
use App\Services\WhatsApp\Bot\BotText;
use Illuminate\Support\Str;
use Throwable;

/**
 * Kabar lamaran dan pengajuan baru ke staf. Proposal pergi ke Telegram dan
 * email cabangnya, sedangkan lamaran dan partnership ke email semua Owner.
 */
class SubmissionNotificationDispatcher
{
    public const KIND_APPLICATION = 'new_application';

    public const KIND_INQUIRY = 'new_inquiry';

    public function __construct(private readonly BranchNotificationDispatcher $branches) {}

    /** Tidak pernah melempar: kiriman pengunjung harus tetap tersimpan. */
    public function dispatch(JobApplication|Inquiry $record): void
    {
        try {
            $kind = $record instanceof JobApplication ? self::KIND_APPLICATION : self::KIND_INQUIRY;

            foreach ($this->destinations($record) as [$channel, $recipient]) {
                $body = $channel === BranchNotificationDispatcher::CHANNEL_WHATSAPP
                    ? $this->whatsappGroupBody($record)
                    : $this->body($record);

                $log = $record->notificationLogs()->create([
                    'kind' => $kind,
                    'recipient' => $recipient,
                    'channel' => $channel,
                    'status' => $recipient === '' ? NotificationStatus::Failed : NotificationStatus::Queued,
                    'attempts' => $recipient === '' ? 1 : 0,
                    'last_error' => $recipient === '' ? $this->missing($record, $channel) : null,
                    'message' => $body,
                ]);

                if ($recipient === '') {
                    continue;
                }

                try {
                    $this->queue($log);
                } catch (Throwable $e) {
                    // Satu kanal gagal tidak menghentikan kanal berikutnya.
                    report($e);
                }
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Kirim ulang dari halaman log. Tujuan yang dulu kosong dicari lagi. */
    public function queue(NotificationLog $log): void
    {
        $record = $log->subject;

        $needsResolve = $log->recipient === ''
            || ($log->channel === BranchNotificationDispatcher::CHANNEL_EMAIL
                && str_ends_with(strtolower(trim((string) $log->recipient)), '@nabe.coffee'));

        if ($needsResolve && $record !== null) {
            foreach ($this->destinations($record) as [$channel, $recipient]) {
                if ($channel === $log->channel && $recipient !== '') {
                    $log->update(['recipient' => $recipient]);
                    break;
                }
            }
        }

        SendSubmissionNotification::dispatch($log->id, $this->subject($record));
    }

    /** @return list<array{0: string, 1: string}> pasangan kanal dan tujuan */
    private function destinations(JobApplication|Inquiry $record): array
    {
        $email = BranchNotificationDispatcher::CHANNEL_EMAIL;
        $branch = $this->branch($record);
        $destinations = [];

        if ($branch !== null) {
            $destinations = [
                [BranchNotificationDispatcher::CHANNEL_TELEGRAM, $this->branches->resolveTelegramChatId($branch)],
                [$email, trim((string) $branch->pic_email)],
            ];
        } else {
            $configuredAdmin = trim((string) config('services.notifications.admin_email', ''));
            if ($configuredAdmin !== '' && filter_var($configuredAdmin, FILTER_VALIDATE_EMAIL) !== false) {
                $destinations = [[$email, $configuredAdmin]];
            } else {
                $owners = User::query()
                    ->where('role', UserRole::Owner)
                    ->whereNull('disabled_at')
                    ->orderBy('id')
                    ->pluck('email')
                    ->filter(fn (?string $addr): bool => is_string($addr)
                        && trim($addr) !== ''
                        && ! str_ends_with(strtolower(trim($addr)), '@nabe.coffee'))
                    ->unique();

                if ($owners->isNotEmpty()) {
                    $destinations = $owners->map(fn (string $owner): array => [$email, $owner])->values()->all();
                } else {
                    $branchEmails = Branch::query()
                        ->orderBy('id')
                        ->pluck('pic_email')
                        ->map(fn (?string $addr): string => trim((string) $addr))
                        ->filter(fn (string $addr): bool => $addr !== '' && filter_var($addr, FILTER_VALIDATE_EMAIL) !== false)
                        ->unique();

                    $destinations = $branchEmails->isEmpty()
                        ? [[$email, '']]
                        : $branchEmails->map(fn (string $addr): array => [$email, $addr])->values()->all();
                }
            }
        }

        $adminGroupJid = $this->branches->resolveWhatsAppAdminGroupJid();
        if ($adminGroupJid !== '' || (bool) config('services.whatsapp.enabled', false)) {
            $destinations[] = [BranchNotificationDispatcher::CHANNEL_WHATSAPP, $adminGroupJid];
        }

        return $destinations;
    }

    /** Hanya proposal yang diurus cabang. Lamaran dan partnership khusus Owner. */
    private function branch(JobApplication|Inquiry $record): ?Branch
    {
        return $record instanceof Inquiry && $record->type === InquiryType::Proposal ? $record->branch : null;
    }

    private function missing(JobApplication|Inquiry $record, string $channel): string
    {
        if ($channel === BranchNotificationDispatcher::CHANNEL_WHATSAPP) {
            return 'Grup WhatsApp admin (WHATSAPP_ADMIN_GROUP_JID) belum dikonfigurasi.';
        }

        if ($this->branch($record) === null) {
            return 'Email Owner belum tersedia.';
        }

        return $channel === BranchNotificationDispatcher::CHANNEL_TELEGRAM
            ? 'Telegram chat ID cabang belum dikonfigurasi.'
            : 'Email penanggung jawab cabang belum dikonfigurasi.';
    }

    private function subject(JobApplication|Inquiry $record): string
    {
        $type = $record instanceof JobApplication ? 'Lamaran' : $record->type->label();

        return "[Nabe Coffee] {$type} baru {$record->code}";
    }

    /** Sengaja tanpa nomor, email, CV, dan jawaban. */
    private function body(JobApplication|Inquiry $record): string
    {
        $isApplication = $record instanceof JobApplication;

        return implode("\n", [
            $isApplication ? 'LAMARAN BARU' : Str::upper($record->type->label()).' BARU',
            'Kode: '.$record->code,
            'Nama: '.Str::squish($record->name),
            $isApplication
                ? 'Posisi: '.$record->opening->title.' ('.$record->opening->placeName().')'
                : 'Tentang: '.Str::squish($record->event_name ?? $record->category),
            'Buka di admin: '.$record->adminUrl(),
        ]);
    }

    /** Format grup WA admin, tetap tanpa data sensitif. */
    private function whatsappGroupBody(JobApplication|Inquiry $record): string
    {
        $isApplication = $record instanceof JobApplication;
        $place = $isApplication
            ? $record->opening->placeName()
            : ($record->branch?->name ?? 'Semua Cabang');

        return implode("\n", [
            BotText::header($isApplication ? 'LAMARAN BARU' : Str::upper($record->type->label()).' BARU', $place, '📬'),
            '*'.BotText::clean($record->name, 60).'*',
            BotText::tree([
                $isApplication
                    ? 'Posisi: '.$record->opening->title
                    : 'Tentang: '.BotText::clean($record->event_name ?? $record->category),
                'Kode: '.$record->code,
            ]),
            $record->adminUrl(),
        ]);
    }
}
