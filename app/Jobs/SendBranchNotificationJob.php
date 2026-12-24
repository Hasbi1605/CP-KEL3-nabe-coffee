<?php

namespace App\Jobs;

use App\Models\NotificationLog;
use App\Models\Reservation;

abstract class SendBranchNotificationJob extends SendLoggedNotificationJob
{
    public function __construct(
        int $notificationLogId,
        public int $reservationId,
        public int $branchId,
        string $subject,
    ) {
        parent::__construct($notificationLogId, $subject);
    }

    protected function blocker(NotificationLog $log): ?string
    {
        $reservation = Reservation::find($this->reservationId);

        return $reservation === null || (int) $reservation->branch_id !== $this->branchId
            ? 'Isolasi cabang tidak cocok atau reservasi tidak ditemukan.'
            : null;
    }
}
