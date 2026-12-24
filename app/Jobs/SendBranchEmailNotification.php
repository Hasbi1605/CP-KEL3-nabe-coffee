<?php

namespace App\Jobs;

use App\Models\NotificationLog;

class SendBranchEmailNotification extends SendBranchNotificationJob
{
    protected function deliver(NotificationLog $log): ?array
    {
        return $this->sendEmail($log);
    }
}
