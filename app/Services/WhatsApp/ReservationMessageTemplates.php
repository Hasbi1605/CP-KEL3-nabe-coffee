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

        $customerName = $reservation->contactName();
        $branchName = $reservation->branch?->name ?? 'Nabe Coffee';
        $dateLabel = $reservation->reservation_date?->translatedFormat('d F Y') ?? '-';
        $timeLabel = $reservation->capacitySlot
            ? substr((string) $reservation->capacitySlot->start_time, 0, 5).' WIB'
            : '-';

        $lines = [
            'Halo '.$customerName.', reservasi Anda di '.$branchName.' sudah dikonfirmasi.',
            '',
            'Kode reservasi: '.self::code($reservation),
            'Tanggal: '.$dateLabel,
            'Jam: '.$timeLabel,
            'Jumlah tamu: '.$reservation->guest_count.' orang',
            '',
            'Mohon datang 15 menit lebih awal. Bila ada perubahan, hubungi admin cabang '.$branchName.'.',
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

        $customerName = $reservation->contactName();
        $branchName = $reservation->branch?->name ?? 'Nabe Coffee';
        $dateLabel = $reservation->reservation_date?->translatedFormat('d F Y') ?? '-';
        $timeLabel = $reservation->capacitySlot
            ? substr((string) $reservation->capacitySlot->start_time, 0, 5).' WIB'
            : '-';

        $lines = [
            'Halo '.$customerName.', pengingat reservasi Anda di '.$branchName.' BESOK.',
            '',
            'Kode reservasi: '.self::code($reservation),
            'Tanggal: '.$dateLabel,
            'Jam: '.$timeLabel,
            'Jumlah tamu: '.$reservation->guest_count.' orang',
            '',
            'Mohon konfirmasi kehadiran dengan membalas pesan ini. Bila ada perubahan, hubungi admin cabang '.$branchName.'.',
            '',
            'Terima kasih — Nabe Coffee.',
        ];

        return implode("\n", $lines);
    }

    /** Cabang menolak atau membatalkan reservasi. */
    public static function rejected(Reservation $reservation): string
    {
        $lines = [
            'Halo '.$reservation->contactName().', maaf, reservasi Anda di '.self::place($reservation).' tidak bisa kami terima.',
            '',
            ...self::schedule($reservation),
        ];

        if ($reservation->cancel_reason) {
            $lines[] = 'Alasan: '.$reservation->cancel_reason;
        }

        if ((int) ($reservation->payment?->paid_amount ?? 0) > 0) {
            $lines[] = '';
            $lines[] = 'Untuk uang yang sudah Anda bayarkan, admin cabang akan menghubungi Anda.';
        }

        return implode("\n", [...$lines, '', 'Pilih jadwal atau cabang lain di '.route('reservation.create'), '', 'Terima kasih — Nabe Coffee.']);
    }

    /** Cabang memindahkan jadwal. */
    public static function moved(Reservation $reservation): string
    {
        return implode("\n", [
            'Halo '.$reservation->contactName().', jadwal reservasi Anda di '.self::place($reservation).' kami pindahkan.',
            '',
            ...self::schedule($reservation),
            '',
            'Bila jadwal ini tidak cocok, ubah atau batalkan di '.route('reservation.status'),
            '',
            'Terima kasih — Nabe Coffee.',
        ]);
    }

    private static function place(Reservation $reservation): string
    {
        return $reservation->branch?->name ?? 'Nabe Coffee';
    }

    /** @return list<string> */
    private static function schedule(Reservation $reservation): array
    {
        $reservation->loadMissing(['branch', 'customer', 'capacitySlot', 'payment']);

        return [
            'Kode reservasi: '.self::code($reservation),
            'Tanggal: '.($reservation->reservation_date?->translatedFormat('d F Y') ?? '-'),
            'Jam: '.($reservation->capacitySlot ? substr((string) $reservation->capacitySlot->start_time, 0, 5).' WIB' : '-'),
            'Jumlah tamu: '.$reservation->guest_count.' orang',
        ];
    }
}
