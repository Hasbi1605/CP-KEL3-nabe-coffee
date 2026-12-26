<?php

namespace App\Console\Commands;

use App\Enums\NotificationStatus;
use App\Enums\ReservationStatus;
use App\Mail\ReservationNotificationMail;
use App\Models\Branch;
use App\Models\NotificationLog;
use App\Models\Reservation;
use App\Notifications\EmailViewDataBuilder;
use Carbon\Carbon;
use Illuminate\Console\Command;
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
    protected $description = 'Kirim ringkasan jadwal reservasi harian (08.00 WIB) ke email admin cabang';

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

        if ($groupedByEmail === []) {
            $this->warn('Belum ada email admin cabang (pic_email) yang terkonfigurasi.');

            return self::SUCCESS;
        }

        $sentCount = 0;

        foreach ($groupedByEmail as $group) {
            $digestKey = self::KIND_DAILY_DIGEST.':'.$dateStr;

            // Idempotent per tanggal + penerima: tidak mengirim dobel bila command dijalankan dua kali.
            $alreadySent = NotificationLog::query()
                ->where('kind', self::KIND_DAILY_DIGEST)
                ->where('channel', 'email')
                ->where('recipient', $group['email'])
                ->where('status', NotificationStatus::Sent->value)
                ->where('payload', 'like', '%"digest_key":"'.$digestKey.'"%')
                ->exists();

            if ($alreadySent) {
                continue;
            }

            $branchIds = $group['branches']->pluck('id')->all();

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

            $viewData = EmailViewDataBuilder::forDailyDigest(
                $date,
                $group['branches'],
                $todayReservations,
                $upcomingPending,
                $totalPendingCount,
            );

            $subject = '[Nabe Coffee] Ringkasan Jadwal '.$viewData['dateLabel'];
            $plainText = $this->plainText($viewData);

            $log = NotificationLog::create([
                'kind' => self::KIND_DAILY_DIGEST,
                'recipient' => $group['email'],
                'channel' => 'email',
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

        $this->info("Ringkasan harian {$dateStr} terkirim ke {$sentCount} alamat email admin.");

        return self::SUCCESS;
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
