<?php

namespace App\Services\WhatsApp;

use App\Models\Reservation;

class ReservationMessageTemplates
{
    /**
     * Kode reservasi untuk pelanggan: diambil dari kolom
     * reservation_code (format NABE-YYYYMMDD-XXXX, dibuat 4.1),
     * bukan dibuat dari id.
     */
    public static function code(Reservation $reservation): string
    {
        return $reservation->reservation_code;
    }

    /**
     * E-tiket / konfirmasi setelah reservasi dikonfirmasi (UC-10, D4/D6).
     */
    public static function eticket(Reservation $reservation): string
    {
        $reservation->loadMissing(['branch', 'customer', 'capacitySlot']);

        $lines = [
            'Halo '.$reservation->customer->name.', reservasi Anda di '.$reservation->branch->name.' sudah dikonfirmasi.',
            '',
            'Kode reservasi: '.self::code($reservation),
            'Tanggal: '.$reservation->reservation_date->translatedFormat('d F Y'),
            'Jam: '.substr($reservation->capacitySlot->start_time, 0, 5),
            'Jumlah tamu: '.$reservation->guest_count.' orang',
            '',
            'Mohon datang 15 menit lebih awal. Bila ada perubahan, hubungi admin cabang '.$reservation->branch->name.'.',
            '',
            'Terima kasih — Nabe Coffee.',
        ];

        return implode("\n", $lines);
    }

    /**
     * Pengingat H-1 untuk reservasi besok.
     */
    public static function reminder(Reservation $reservation): string
    {
        $reservation->loadMissing(['branch', 'customer', 'capacitySlot']);

        $lines = [
            'Halo '.$reservation->customer->name.', pengingat reservasi Anda di '.$reservation->branch->name.' BESOK.',
            '',
            'Kode reservasi: '.self::code($reservation),
            'Tanggal: '.$reservation->reservation_date->translatedFormat('d F Y'),
            'Jam: '.substr($reservation->capacitySlot->start_time, 0, 5),
            'Jumlah tamu: '.$reservation->guest_count.' orang',
            '',
            'Mohon konfirmasi kehadiran dengan membalas pesan ini. Bila ada perubahan, hubungi admin cabang '.$reservation->branch->name.'.',
            '',
            'Terima kasih — Nabe Coffee.',
        ];

        return implode("\n", $lines);
    }
}
