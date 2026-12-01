<?php

namespace App\Notifications;

final class ReservationNotificationKind
{
    public const NEW_RESERVATION = 'new_reservation';

    public const STATUS_CHANGED = 'status_changed';

    public const CANCELED = 'canceled';

    public const HIGH_PRIORITY = 'high_priority';

    public const ESCALATION = 'escalation';
}
