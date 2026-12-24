<?php

namespace App\Jobs;

use App\Models\NotificationLog;
use App\Notifications\BranchNotificationDispatcher;

/** Notifikasi staf untuk lamaran dan pengajuan baru. */
class SendSubmissionNotification extends SendLoggedNotificationJob
{
    protected function blocker(NotificationLog $log): ?string
    {
        return $log->subject === null ? 'Data lamaran atau pengajuan tidak ditemukan.' : null;
    }

    protected function deliver(NotificationLog $log): ?array
    {
        return $log->channel === BranchNotificationDispatcher::CHANNEL_TELEGRAM
            ? $this->sendTelegram($log)
            : $this->sendEmail($log);
    }
}
