<?php

namespace App\Notifications;

use App\Models\Reservation;

class ReservationPriorityDetector
{
    /**
     * Deteksi apakah reservasi termasuk prioritas tinggi (PRD BR-4):
     * rombongan >= 10 orang, acara/event, atau membutuhkan meeting room.
     *
     * @param  array<string, mixed>  $context
     */
    public static function isHighPriority(Reservation $reservation, array $context = []): bool
    {
        if ($reservation->is_large_group || (int) $reservation->guest_count >= 10) {
            return true;
        }

        $eventPurpose = trim((string) ($context['event_purpose'] ?? $reservation->event_purpose ?? ''));
        if ($eventPurpose !== '') {
            return true;
        }

        $facilities = $context['facilities'] ?? $reservation->facilities ?? [];
        if (is_array($facilities)) {
            foreach ($facilities as $facility) {
                if (is_string($facility) && str_contains(strtolower($facility), 'meeting room')) {
                    return true;
                }
            }
        }

        $notes = strtolower((string) ($reservation->notes ?? ''));
        if ($notes !== '' && (
            str_contains($notes, 'meeting room')
            || str_contains($notes, 'event')
            || str_contains($notes, 'acara')
        )) {
            return true;
        }

        return false;
    }
}
