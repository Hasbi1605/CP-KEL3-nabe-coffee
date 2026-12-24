<?php

namespace App\Jobs;

use App\Models\NotificationLog;

class SendBranchTelegramNotification extends SendBranchNotificationJob
{
    protected function deliver(NotificationLog $log): ?array
    {
        return $this->sendTelegram($log);
    }
}
