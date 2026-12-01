<?php

namespace App\Jobs;

use App\Models\NotificationLog;
use App\Models\Reservation;
use App\Notifications\TelegramBotClient;

class SendBranchTelegramNotification extends SendBranchNotificationJob
{
    protected function deliver(NotificationLog $log, Reservation $reservation): ?array
    {
        $client = app(TelegramBotClient::class);

        return $client->sendMessage($log->recipient, (string) $log->message);
    }
}
