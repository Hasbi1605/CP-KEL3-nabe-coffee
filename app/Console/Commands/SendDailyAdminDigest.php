<?php

namespace App\Console\Commands;

use App\Enums\NotificationStatus;
use App\Enums\ReservationStatus;
use App\Mail\ReservationNotificationMail;
use App\Models\Branch;
use App\Models\NotificationLog;
use App\Models\Reservation;
use App\Notifications\BranchNotificationDispatcher;
use App\Notifications\EmailViewDataBuilder;
use App\Services\WhatsApp\WhatsAppBotSettingsService;
use App\Services\WhatsApp\WhatsAppGateway;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendDailyAdminDigest extends Command
{
    public const KIND_DAILY_DIGEST = 'daily_digest';

    /**
     * @var string
     */
    protected $signature = 'app:send-daily-digest {--date= : Tanggal ringkasan (YYYY-MM-DD), default hari ini WIB}';

    /**
     * @var string
     */
    protected $description = 'Kirim ringkasan jadwal reservasi harian (08.00 WIB) ke email & grup WhatsApp admin';

    public function handle(): int
    {
        $dateInput = $this->option('date');
        $date = is_string($dateInput) && trim($dateInput) !== ''
            ? Carbon::parse($dateInput, 'Asia/Jakarta')
            : now('Asia/Jakarta');

        $dateStr = $date->toDateString();

        $branches = Branch::query()->orderBy('id')->get();
        if ($branches->isEmpty()) {
            $this->info('Belum ada data cabang untuk ringkasan harian.');

            return self::SUCCESS;
        }

        $sentCount = $this->sendEmailDigests($date, $dateStr, $branches);
        $whatsappSent = $this->sendWhatsAppGroupDigest($date, $dateStr, $branches);

        if ($sentCount === 0 && ! $whatsappSent) {
            $this->warn('Belum ada email admin cabang (pic_email) atau grup WhatsApp admin yang terkirim.');
        }

        $this->info("Ringkasan harian {$dateStr} terkirim ke {$sentCount} alamat email admin".($whatsappSent ? ' dan grup WhatsApp admin.' : '.'));

        return self::SUCCESS;
    }

    /**
     * @param  Collection<int, Branch>  $branches
     */
    private function sendEmailDigests(Carbon $date, string $dateStr, Collection $branches): int
    {
        $fallbackEmail = trim((string) config('services.notifications.admin_email', ''));

        // Kelompokkan cabang berdasarkan alamat email tujuan (case-insensitive)
        // agar bila 4 cabang memakai 1 email bersama, admin hanya menerima 1 email gabungan.
        $groupedByEmail = [];
        foreach ($branches as $branch) {
            $target = trim((string) ($branch->pic_email ?? ''));
            if ($target === '' || filter_var($target, FILTER_VALIDATE_EMAIL) === false) {
                $target = $fallbackEmail;
            }
            if ($target === '' || filter_var($target, FILTER_VALIDATE_EMAIL) === false) {
                continue;
            }

            $key = strtolower($target);
            $groupedByEmail[$key] ??= ['email' => $target, 'branches' => collect()];
            $groupedByEmail[$key]['branches']->push($branch);
        }

        $sentCount = 0;

        foreach ($groupedByEmail as $group) {
            $digestKey = self::KIND_DAILY_DIGEST.':'.$dateStr;

            // Idempotent per tanggal + penerima: tidak mengirim dobel bila command dijalankan dua kali.
            $alreadySent = NotificationLog::query()
                ->where('kind', self::KIND_DAILY_DIGEST)
                ->where('channel', BranchNotificationDispatcher::CHANNEL_EMAIL)
                ->where('recipient', $group['email'])
                ->where('status', NotificationStatus::Sent->value)
                ->where('payload', 'like', '%"digest_key":"'.$digestKey.'"%')
                ->exists();

            if ($alreadySent) {
                continue;
            }

            $viewData = $this->collectDigestViewData($date, $dateStr, $group['branches']);
            $subject = '[Nabe Coffee] Ringkasan Jadwal '.$viewData['dateLabel'];
            $plainText = $this->plainText($viewData);

            $log = NotificationLog::create([
                'kind' => self::KIND_DAILY_DIGEST,
                'recipient' => $group['email'],
                'channel' => BranchNotificationDispatcher::CHANNEL_EMAIL,
                'status' => NotificationStatus::Queued,
                'attempts' => 0,
                'message' => $plainText,
                'payload' => json_encode(['digest_key' => $digestKey, 'date' => $dateStr]),
            ]);

            try {
                Mail::to($group['email'])->send(new ReservationNotificationMail(
                    $subject,
                    $plainText,
                    'emails.admin-daily-digest',
                    $viewData,
                ));

                $log->update([
                    'status' => NotificationStatus::Sent,
                    'attempts' => 1,
                    'last_error' => null,
                    'sent_at' => now(),
                ]);
                $sentCount++;
            } catch (Throwable $e) {
                report($e);
                $log->update([
                    'status' => NotificationStatus::Failed,
                    'attempts' => 1,
                    'last_error' => $e->getMessage(),
                ]);
                $this->error("Gagal mengirim ringkasan ke {$group['email']}: {$e->getMessage()}");
            }
        }

        return $sentCount;
    }

    /**
     * @param  Collection<int, Branch>  $branches
     */
    private function sendWhatsAppGroupDigest(Carbon $date, string $dateStr, Collection $branches): bool
    {
        $adminGroupJid = app(WhatsAppBotSettingsService::class)->adminGroupJid();
        $enabled = (bool) config('services.whatsapp.enabled', false);

        if ($adminGroupJid === '' && ! $enabled) {
            return false;
        }

        $digestKey = self::KIND_DAILY_DIGEST.':'.$dateStr;
        $viewData = $this->collectDigestViewData($date, $dateStr, $branches);
        $plainText = $this->plainText($viewData);

        if ($adminGroupJid === '') {
            NotificationLog::create([
                'kind' => self::KIND_DAILY_DIGEST,
                'recipient' => '',
                'channel' => BranchNotificationDispatcher::CHANNEL_WHATSAPP,
                'status' => NotificationStatus::Failed,
                'attempts' => 1,
                'last_error' => 'Grup WhatsApp admin (WHATSAPP_ADMIN_GROUP_JID) belum dikonfigurasi.',
                'message' => $plainText,
                'payload' => json_encode(['digest_key' => $digestKey, 'date' => $dateStr]),
            ]);

            return false;
        }

        $alreadySent = NotificationLog::query()
            ->where('kind', self::KIND_DAILY_DIGEST)
            ->where('channel', BranchNotificationDispatcher::CHANNEL_WHATSAPP)
            ->where('recipient', $adminGroupJid)
            ->where('status', NotificationStatus::Sent->value)
            ->where('payload', 'like', '%"digest_key":"'.$digestKey.'"%')
            ->exists();

        if ($alreadySent) {
            return false;
        }

        $log = NotificationLog::create([
            'kind' => self::KIND_DAILY_DIGEST,
            'recipient' => $adminGroupJid,
            'channel' => BranchNotificationDispatcher::CHANNEL_WHATSAPP,
            'status' => NotificationStatus::Queued,
            'attempts' => 0,
            'message' => $plainText,
            'payload' => json_encode(['digest_key' => $digestKey, 'date' => $dateStr]),
        ]);

        if (! $enabled) {
            $log->update([
                'status' => NotificationStatus::Failed,
                'attempts' => 1,
                'last_error' => 'Gateway WhatsApp tidak aktif.',
            ]);

            return false;
        }

        try {
            $result = app(WhatsAppGateway::class)->send($adminGroupJid, $plainText);
            if (! $result->ok) {
                throw new \RuntimeException($result->error ?? 'Gateway WhatsApp menolak pengiriman.');
            }

            $log->update([
                'status' => NotificationStatus::Sent,
                'attempts' => 1,
                'last_error' => null,
                'payload' => json_encode([
                    'digest_key' => $digestKey,
                    'date' => $dateStr,
                    'message_id' => $result->messageId,
                ]),
                'sent_at' => now(),
            ]);

            return true;
        } catch (Throwable $e) {
            report($e);
            $log->update([
                'status' => NotificationStatus::Failed,
                'attempts' => 1,
                'last_error' => $e->getMessage(),
            ]);
            $this->error("Gagal mengirim ringkasan ke grup WhatsApp {$adminGroupJid}: {$e->getMessage()}");

            return false;
        }
    }

    /**
     * @param  Collection<int, Branch>  $branches
     * @return array<string, mixed>
     */
    private function collectDigestViewData(Carbon $date, string $dateStr, Collection $branches): array
    {
        $branchIds = $branches->pluck('id')->all();

        $todayReservations = Reservation::query()
            ->with(['branch', 'customer', 'capacitySlot'])
            ->whereIn('branch_id', $branchIds)
            ->whereDate('reservation_date', $dateStr)
            ->where('status', '!=', ReservationStatus::Canceled)
            ->get();

        $pendingQuery = Reservation::query()
            ->with(['branch', 'customer', 'capacitySlot'])
            ->whereIn('branch_id', $branchIds)
            ->whereIn('status', [ReservationStatus::Pending, ReservationStatus::Rescheduled])
            ->whereDate('reservation_date', '>=', $dateStr);

        $totalPendingCount = (clone $pendingQuery)->count();
        $upcomingPending = $pendingQuery
            ->orderBy('reservation_date')
            ->orderBy('id')
            ->limit(25)
            ->get();

        return EmailViewDataBuilder::forDailyDigest(
            $date,
            $branches,
            $todayReservations,
            $upcomingPending,
            $totalPendingCount,
        );
    }

    /**
     * @param  array<string, mixed>  $viewData
     */
    private function plainText(array $viewData): string
    {
        $totals = $viewData['totals'];
        $lines = [
            'RINGKASAN JADWAL HARIAN NABE COFFEE',
            $viewData['dateLabel'],
            '',
            "Total reservasi hari ini: {$totals['reservations']} ({$totals['guests']} tamu)",
            "Menunggu konfirmasi: {$totals['pending']}",
            "Prioritas tinggi hari ini: {$totals['high_priority']}",
            '',
        ];

        foreach ($viewData['branches'] as $branch) {
            $lines[] = "=== {$branch['name']} ({$branch['today_count']} reservasi · {$branch['today_guests']} tamu) ===";
            if ($branch['reservations'] === []) {
                $lines[] = '  Belum ada reservasi hari ini.';
            } else {
                foreach ($branch['reservations'] as $r) {
                    $prio = $r['is_high_priority'] ? ' [PRIORITAS]' : '';
                    $lines[] = "  - {$r['time']} | {$r['code']} | {$r['customer_name']} ({$r['guests']} org) | {$r['status_label']}{$prio}";
                }
            }
            $lines[] = '';
        }

        if ($viewData['upcomingPending'] !== []) {
            $lines[] = 'PERLU KONFIRMASI:';
            foreach ($viewData['upcomingPending'] as $p) {
                $lines[] = "  - {$p['code']} | {$p['branch_name']} | {$p['date']} {$p['time']} | {$p['customer_name']} ({$p['guests']} org)";
            }
            $lines[] = '';
        }

        $lines[] = 'Buka dashboard: '.$viewData['dashboardUrl'];

        return implode("\n", $lines);
    }
}
