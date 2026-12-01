<?php

namespace App\Jobs;

use App\Mail\ReservationNotificationMail;
use App\Models\NotificationLog;
use App\Models\Reservation;
use Illuminate\Support\Facades\Mail;

class SendBranchEmailNotification extends SendBranchNotificationJob
{
    protected function deliver(NotificationLog $log, Reservation $reservation): ?array
    {
        Mail::to($log->recipient)->send(
            new ReservationNotificationMail($this->subject, (string) $log->message)
        );

        return ['email' => $log->recipient];
    }
}
