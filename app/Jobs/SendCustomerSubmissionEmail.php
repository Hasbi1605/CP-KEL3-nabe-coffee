<?php

namespace App\Jobs;

use App\Enums\NotificationStatus;
use App\Mail\ReservationNotificationMail;
use App\Models\Inquiry;
use App\Models\JobApplication;
use App\Models\NotificationLog;
use App\Notifications\EmailViewDataBuilder;
use App\Services\Notifications\SubmissionCustomerNotifier;
use App\Services\Security\EmailBudgetService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Mengirim email tanda terima, pembaruan status, atau jadwal sesi acara
 * kepada pelamar Karier dan pengaju Kerja Sama/Proposal secara antre (BR-8).
 */
class SendCustomerSubmissionEmail implements ShouldQueue
{
    use Queueable;

    public const MAX_ATTEMPTS = 3;

    public int $tries = self::MAX_ATTEMPTS;

    /** @var list<int> */
    public array $backoff = [60, 120];

    /**
     * @param  list<int>  $bookedReservationIds
     */
    public function __construct(
        public readonly int $notificationLogId,
        public readonly string $subject,
        public readonly string $event,
        public readonly array $bookedReservationIds = [],
    ) {}

    public function handle(): void
    {
        $log = NotificationLog::find($this->notificationLogId);
        if ($log === null || $log->isSent() || $log->isFailed()) {
            return;
        }

        $record = $log->subject;
        if (! ($record instanceof JobApplication || $record instanceof Inquiry)) {
            $log->update([
                'status' => NotificationStatus::Failed,
                'attempts' => max($log->attempts, 1),
                'last_error' => 'Data lamaran atau pengajuan tidak ditemukan.',
            ]);

            return;
        }

        $blocker = SubmissionCustomerNotifier::retryBlocker($log);
        if ($blocker !== null) {
            $log->update([
                'status' => NotificationStatus::Failed,
                'attempts' => max($log->attempts, 1),
                'last_error' => $blocker,
            ]);

            return;
        }

        $email = trim((string) ($record->email ?? ''));
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $log->update([
                'status' => NotificationStatus::Failed,
                'attempts' => max($log->attempts, 1),
                'last_error' => 'Email pengaju tidak valid atau kosong.',
            ]);

            return;
        }

        if ($this->event === 'received') {
            $budget = app(EmailBudgetService::class)->checkAutoCustomerEmail($email);
            if (! $budget['allowed']) {
                $log->update([
                    'status' => NotificationStatus::Failed,
                    'attempts' => max($log->attempts, 1),
                    'last_error' => $budget['reason'] ?? 'Jatah email otomatis harian sistem tercapai.',
                ]);

                return;
            }
        }

        $bookedSessions = $this->event === 'event_booked' && $record instanceof Inquiry
            ? ($this->bookedReservationIds !== []
                ? $record->activeReservations()
                    ->whereIn('id', $this->bookedReservationIds)
                    ->with(['branch', 'capacitySlot'])
                    ->get()
                : $record->activeReservations()->with(['branch', 'capacitySlot'])->get())
            : collect();

        if ($this->event === 'event_booked' && $bookedSessions->isEmpty()) {
            $log->update([
                'status' => NotificationStatus::Failed,
                'attempts' => max($log->attempts, 1),
                'last_error' => 'Tidak ada sesi acara aktif yang terkait dengan proposal ini.',
            ]);

            return;
        }

        $viewData = EmailViewDataBuilder::forCustomerSubmission($record, $this->event, $bookedSessions);
        $attempts = $log->attempts + 1;
        $payload = is_string($log->payload) ? (json_decode($log->payload, true) ?: []) : [];
        $payload['email'] = $email;
        $payload['event'] = $this->event;

        try {
            Mail::to($email)->send(new ReservationNotificationMail(
                $this->subject,
                (string) $log->message,
                'emails.customer-submission',
                $viewData,
            ));

            app(EmailBudgetService::class)->recordSent($email, countForRecipient: true);

            $log->update([
                'recipient' => $email,
                'status' => NotificationStatus::Sent,
                'attempts' => $attempts,
                'last_error' => null,
                'payload' => json_encode($payload),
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
}
