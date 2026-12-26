<?php

namespace App\Notifications;

use App\Models\Reservation;

class ReservationPriorityDetector
{
    /**
     * Tujuan kunjungan kasual/reguler yang bukan acara khusus.
     *
     * @var list<string>
     */
    private const REGULAR_PURPOSES = [
        'nongkrong',
        'kerja bareng',
        'kunjungan biasa',
        'ngopi',
        'santai',
    ];

    /**
     * Deteksi apakah reservasi termasuk prioritas tinggi (PRD BR-4):
     * rombongan >= 10 orang, acara/event khusus, atau membutuhkan meeting room.
     *
     * @param  array<string, mixed>  $context
     */
    public static function isHighPriority(Reservation $reservation, array $context = []): bool
    {
        if ($reservation->is_large_group || (int) $reservation->guest_count >= 10) {
            return true;
        }

        $eventPurpose = strtolower(trim((string) ($context['event_purpose'] ?? $reservation->event_purpose ?? '')));
        if ($eventPurpose !== '' && ! in_array($eventPurpose, self::REGULAR_PURPOSES, true)) {
            return true;
        }

        $facilities = $context['facilities'] ?? $reservation->facilities ?? [];
        if (is_array($facilities)) {
            foreach ($facilities as $facility) {
                if (is_string($facility) && preg_match('/\b(meeting\s*room|ruang\s*meeting|ruang\s*rapat)\b/i', $facility) === 1) {
                    return true;
                }
            }
        }

        $notes = trim((string) ($context['notes'] ?? $reservation->notes ?? ''));
        if ($notes !== '') {
            // Hapus frasa negasi seperti "tidak ada acara khusus" atau "tanpa ruang meeting"
            // sebelum memeriksa kata kunci utuh agar tidak false positive.
            $cleaned = (string) preg_replace(
                '/\b(?:tidak\s+ada|tanpa|bukan|bukanlah|belum\s+ada)\s+(?:kebutuhan\s+)?(?:meeting\s*room|ruang\s*meeting|ruang\s*rapat|event|acara)\b/i',
                ' ',
                $notes,
            );

            if (preg_match('/\b(meeting\s*room|ruang\s*meeting|ruang\s*rapat|event|acara)\b/i', $cleaned) === 1) {
                return true;
            }
        }

        return false;
    }
}
