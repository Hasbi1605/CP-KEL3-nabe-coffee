<?php

namespace App\Services\Notifications;

use App\Enums\NotificationStatus;
use App\Jobs\SendCustomerSubmissionEmail;
use App\Models\Inquiry;
use App\Models\JobApplication;
use App\Models\NotificationLog;
use App\Models\Reservation;
use App\Notifications\EmailViewDataBuilder;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Mengantrekan email eksternal ke pelamar kerja (Karier) dan pengaju
 * Kerja Sama / Proposal (tanda terima, pembaruan status, dan jadwal acara).
 * Catatan internal admin tidak pernah dikirim dalam email.
 */
class SubmissionCustomerNotifier
{
    public const KIND_APPLICATION_RECEIVED = 'application_received';

    public const KIND_APPLICATION_STATUS = 'application_status';

    public const KIND_INQUIRY_RECEIVED = 'inquiry_received';

    public const KIND_INQUIRY_STATUS = 'inquiry_status';

    public const KIND_PROPOSAL_BOOKED = 'proposal_booked';

    /** @var list<string> */
    public const CUSTOMER_SUBMISSION_KINDS = [
        self::KIND_APPLICATION_RECEIVED,
        self::KIND_APPLICATION_STATUS,
        self::KIND_INQUIRY_RECEIVED,
        self::KIND_INQUIRY_STATUS,
        self::KIND_PROPOSAL_BOOKED,
    ];

    public static function isCustomerSubmissionKind(string $kind): bool
    {
        return in_array($kind, self::CUSTOMER_SUBMISSION_KINDS, true);
    }

    /**
     * Cek apakah log notifikasi pelamar/pengaju masih layak dikirim ulang
     * (tidak usang oleh log lebih baru, status masih cocok, dan sesi masih ada).
     */
    public static function retryBlocker(NotificationLog $log): ?string
    {
        $record = $log->subject;
        if (! ($record instanceof JobApplication || $record instanceof Inquiry)) {
            return 'Data lamaran atau pengajuan tidak ditemukan.';
        }

        $hasNewerLog = NotificationLog::query()
            ->where('subject_type', $log->subject_type)
            ->where('subject_id', $log->subject_id)
            ->where('kind', $log->kind)
            ->where('channel', 'email')
            ->where('id', '>', $log->id)
            ->exists();

        if ($hasNewerLog) {
            return 'Sudah ada catatan pengiriman email yang lebih baru untuk data ini.';
        }

        $payload = is_string($log->payload) ? (json_decode($log->payload, true) ?: []) : [];

        if (in_array($log->kind, [self::KIND_APPLICATION_STATUS, self::KIND_INQUIRY_STATUS], true)) {
            $loggedStatus = $payload['status_value'] ?? null;
            if (is_string($loggedStatus) && $loggedStatus !== '' && $record->status->value !== $loggedStatus) {
                return 'Status lamaran atau pengajuan sudah berubah, sehingga email status lama tidak dikirim ulang.';
            }
        }

        if ($log->kind === self::KIND_PROPOSAL_BOOKED && $record instanceof Inquiry) {
            if (! $record->activeReservations()->exists()) {
                return 'Tidak ada sesi acara aktif lagi untuk proposal ini, sehingga email jadwal tidak dikirim ulang.';
            }
        }

        return null;
    }

    public function sendReceived(JobApplication|Inquiry $record): void
    {
        $kind = $record instanceof JobApplication
            ? self::KIND_APPLICATION_RECEIVED
            : self::KIND_INQUIRY_RECEIVED;

        $label = $record instanceof JobApplication ? 'Lamaran Diterima' : 'Pengajuan '.$record->type->label().' Diterima';
        $subject = "[Nabe Coffee] {$label} — {$record->code}";

        $this->queueDelivery($record, $kind, $subject, 'received');
    }

    public function sendStatusUpdated(JobApplication|Inquiry $record, string $previousStatus): void
    {
        if ($record->status->value === $previousStatus) {
            return;
        }

        $kind = $record instanceof JobApplication
            ? self::KIND_APPLICATION_STATUS
            : self::KIND_INQUIRY_STATUS;

        $type = $record instanceof JobApplication ? 'Lamaran' : $record->type->label();
        $subject = "[Nabe Coffee] Status {$type}: {$record->status->label()} — {$record->code}";

        $this->queueDelivery($record, $kind, $subject, 'status_updated');
    }

    /**
     * @param  Collection<int, Reservation>  $bookedSessions
     */
    public function sendEventBooked(Inquiry $inquiry, Collection $bookedSessions): void
    {
        if ($bookedSessions->isEmpty()) {
            return;
        }

        $subject = "[Nabe Coffee] Jadwal Acara Proposal Dipesankan — {$inquiry->code}";
        $this->queueDelivery($inquiry, self::KIND_PROPOSAL_BOOKED, $subject, 'event_booked', $bookedSessions);
    }

    public function retry(NotificationLog $log): void
    {
        $record = $log->subject;
        if (! ($record instanceof JobApplication || $record instanceof Inquiry)) {
            $log->update([
                'status' => NotificationStatus::Failed,
                'attempts' => max($log->attempts, 1),
                'last_error' => 'Data lamaran atau pengajuan tidak ditemukan.',
            ]);

            return;
        }

        $event = match ($log->kind) {
            self::KIND_APPLICATION_RECEIVED, self::KIND_INQUIRY_RECEIVED => 'received',
            self::KIND_PROPOSAL_BOOKED => 'event_booked',
            default => 'status_updated',
        };

        $bookedSessions = $event === 'event_booked' && $record instanceof Inquiry
            ? $record->activeReservations()->with(['branch', 'capacitySlot'])->get()
            : collect();

        $viewData = EmailViewDataBuilder::forCustomerSubmission($record, $event, $bookedSessions);
        $plainText = $this->plainText($viewData);
        $subject = match ($event) {
            'received' => '[Nabe Coffee] '.($record instanceof JobApplication ? 'Lamaran Diterima' : 'Pengajuan '.$record->type->label().' Diterima')." — {$record->code}",
            'event_booked' => "[Nabe Coffee] Jadwal Acara Proposal Dipesankan — {$record->code}",
            default => '[Nabe Coffee] Status '.($record instanceof JobApplication ? 'Lamaran' : $record->type->label()).": {$record->status->label()} — {$record->code}",
        };

        $log->update([
            'recipient' => trim((string) ($record->email ?? '')),
            'message' => $plainText,
        ]);

        SendCustomerSubmissionEmail::dispatch(
            $log->id,
            $subject,
            $event,
            $bookedSessions->pluck('id')->map(fn ($id): int => (int) $id)->values()->all(),
        );
    }

    /**
     * @param  Collection<int, Reservation>  $bookedSessions
     */
    private function queueDelivery(
        JobApplication|Inquiry $record,
        string $kind,
        string $subject,
        string $event,
        Collection $bookedSessions = new Collection,
    ): void {
        try {
            $email = trim((string) ($record->email ?? ''));
            $viewData = EmailViewDataBuilder::forCustomerSubmission($record, $event, $bookedSessions);
            $plainText = $this->plainText($viewData);
            $payload = [
                'email' => $email,
                'event' => $event,
                'status_value' => $record->status->value,
            ];

            if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $record->notificationLogs()->create([
                    'kind' => $kind,
                    'recipient' => $email,
                    'channel' => 'email',
                    'status' => NotificationStatus::Failed,
                    'attempts' => 1,
                    'last_error' => 'Email pengaju tidak valid atau kosong.',
                    'message' => $plainText,
                    'payload' => json_encode($payload),
                ]);

                return;
            }

            $log = $record->notificationLogs()->create([
                'kind' => $kind,
                'recipient' => $email,
                'channel' => 'email',
                'status' => NotificationStatus::Queued,
                'attempts' => 0,
                'message' => $plainText,
                'payload' => json_encode($payload),
            ]);

            try {
                SendCustomerSubmissionEmail::dispatch(
                    $log->id,
                    $subject,
                    $event,
                    $bookedSessions->pluck('id')->map(fn ($id): int => (int) $id)->values()->all(),
                );
            } catch (Throwable $e) {
                report($e);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * @param  array<string, mixed>  $viewData
     */
    private function plainText(array $viewData): string
    {
        $lines = [
            $viewData['headline'],
            '',
            $viewData['intro'],
            '',
        ];

        foreach ($viewData['details'] as $row) {
            $lines[] = $row['label'].': '.$row['value'];
        }

        if (! empty($viewData['bookedSessions'])) {
            $lines[] = '';
            $lines[] = 'Sesi yang dipesankan:';
            foreach ($viewData['bookedSessions'] as $session) {
                $lines[] = '- '.$session['code'].' | '.$session['date'].' '.$session['time'].' ('.$session['branch_name'].')';
            }
        }

        if (! empty($viewData['callout']['text'])) {
            $lines[] = '';
            $lines[] = $viewData['callout']['text'];
        }

        if (! empty($viewData['primaryAction']['url'])) {
            $lines[] = '';
            $lines[] = $viewData['primaryAction']['label'].': '.$viewData['primaryAction']['url'];
        }

        $lines[] = '';
        $lines[] = 'Terima kasih — Nabe Coffee.';

        return implode("\n", $lines);
    }
}
