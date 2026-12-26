<?php

namespace App\Jobs;

use App\Models\Inquiry;
use App\Models\JobApplication;
use App\Models\NotificationLog;
use App\Notifications\BranchNotificationDispatcher;
use App\Notifications\EmailViewDataBuilder;

/** Notifikasi staf untuk lamaran dan pengajuan baru. */
class SendSubmissionNotification extends SendLoggedNotificationJob
{
    protected function blocker(NotificationLog $log): ?string
    {
        return $log->subject === null ? 'Data lamaran atau pengajuan tidak ditemukan.' : null;
    }

    protected function deliver(NotificationLog $log): ?array
    {
        if ($log->channel === BranchNotificationDispatcher::CHANNEL_TELEGRAM) {
            return $this->sendTelegram($log);
        }

        if ($log->channel === BranchNotificationDispatcher::CHANNEL_WHATSAPP) {
            return $this->sendWhatsAppGroup($log);
        }

        $record = $log->subject;
        if ($record instanceof JobApplication || $record instanceof Inquiry) {
            return $this->sendEmail(
                $log,
                'emails.admin-notification',
                EmailViewDataBuilder::forAdminSubmission($record),
            );
        }

        return $this->sendEmail($log);
    }
}
