<?php

namespace App\Jobs;

use App\Models\NotificationLog;

class SendBranchWhatsAppNotification extends SendBranchNotificationJob
{
    protected function deliver(NotificationLog $log): ?array
    {
        return $this->sendWhatsAppGroup($log);
    }
}
