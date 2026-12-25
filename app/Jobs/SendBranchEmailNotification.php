<?php

namespace App\Jobs;

use App\Models\NotificationLog;
use App\Notifications\EmailViewDataBuilder;

class SendBranchEmailNotification extends SendBranchNotificationJob
{
    protected function deliver(NotificationLog $log): ?array
    {
        $reservation = $log->reservation;
        if ($reservation !== null) {
            $decoded = is_string($log->payload) ? json_decode($log->payload, true) : null;
            $context = is_array($decoded['context'] ?? null) ? $decoded['context'] : [];
            $viewData = EmailViewDataBuilder::forAdminReservation($reservation, $log->kind, $context);

            return $this->sendEmail($log, 'emails.admin-notification', $viewData);
        }

        return $this->sendEmail($log);
    }
}
