<?php

namespace App\Services\WhatsApp;

use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Models\Reservation;
use App\Notifications\ReservationPriorityDetector;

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
     * Tanda terima reservasi Pending (menunggu konfirmasi admin cabang).
     */
    public static function received(Reservation $reservation): string
    {
        $lines = [
            'Halo '.$reservation->contactName().', permintaan reservasi Anda di '.self::place($reservation).' sudah kami terima dan sedang menunggu konfirmasi admin cabang.',
            '',
            ...self::schedule($reservation),
        ];

        if ($reservation->payment?->status === PaymentStatus::AwaitingConfirmation) {
            $lines[] = '';
            $lines[] = 'Untuk mempercepat konfirmasi, silakan selesaikan DP/pembayaran dan kirim bukti transfer melalui WhatsApp admin cabang.';
        }

        $lines[] = '';
        $lines[] = self::pendingExpiryNotice($reservation);

        return implode("\n", [
            ...$lines,
            '',
            'Pantau status reservasi Anda di '.route('reservation.status'),
            '',
            'Terima kasih — Nabe Coffee.',
        ]);
    }

    /**
     * Teks batas pelepasan otomatis Pending yang selaras dengan config
     * `ExpireStalePendingReservations`.
     */
    public static function pendingExpiryNotice(Reservation $reservation): string
    {
        $staleHours = max(1, (int) config('services.booking_protection.stale_pending_hours', 24));
        $beforeStartHours = max(1, (int) config('services.booking_protection.stale_pending_before_start_hours', 2));
        $isProtected = ReservationPriorityDetector::isHighPriority($reservation)
            || $reservation->payment?->status === PaymentStatus::AwaitingConfirmation;

        if ($isProtected) {
            return "Reservasi yang belum dikonfirmasi hingga {$beforeStartHours} jam sebelum jadwal kunjungan dapat dilepaskan otomatis agar kursi tersedia kembali.";
        }

        return "Reservasi yang belum dikonfirmasi dalam {$staleHours} jam atau hingga {$beforeStartHours} jam sebelum jadwal kunjungan dapat dilepaskan otomatis agar kursi tersedia kembali.";
    }

    /**
     * E-tiket / konfirmasi setelah reservasi dikonfirmasi (UC-10, D4/D6).
     */
    public static function eticket(Reservation $reservation): string
    {
        $branchName = self::place($reservation);

        $lines = [
            'Halo '.$reservation->contactName().', reservasi Anda di '.$branchName.' sudah dikonfirmasi.',
            '',
            ...self::schedule($reservation),
            '',
            'Mohon datang 15 menit lebih awal. Bila ada perubahan, kelola melalui '.route('reservation.status').' atau hubungi admin cabang '.$branchName.'.',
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
        $branchName = self::place($reservation);

        $lines = [
            'Halo '.$reservation->contactName().', pengingat reservasi Anda di '.$branchName.' BESOK.',
            '',
            ...self::schedule($reservation),
            '',
            'Mohon datang 15 menit lebih awal. Bila ada perubahan jadwal atau pembatalan, kelola melalui '.route('reservation.status').' atau hubungi admin cabang '.$branchName.' via WhatsApp.',
            '',
            'Terima kasih — Nabe Coffee.',
        ];

        return implode("\n", $lines);
    }

    /** Cabang menolak atau membatalkan reservasi. */
    public static function rejected(Reservation $reservation): string
    {
        $lines = [
            'Halo '.$reservation->contactName().', maaf, reservasi Anda di '.self::place($reservation).' kami batalkan.',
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

    /** Konfirmasi pembayaran DP atau Pelunasan dicatat admin. */
    public static function payment(Reservation $reservation): string
    {
        $reservation->loadMissing('payment');
        $payment = $reservation->payment;
        $statusLabel = $payment?->status->label() ?? 'Pembayaran Tercatat';
        $paidAmount = (int) ($payment?->paid_amount ?? 0);

        $lines = [
            'Halo '.$reservation->contactName().', pembayaran untuk reservasi Anda di '.self::place($reservation).' sudah kami catat ('.$statusLabel.').',
            '',
            ...self::schedule($reservation),
        ];

        if ($paidAmount > 0) {
            $lines[] = 'Nominal diterima: Rp'.number_format($paidAmount, 0, ',', '.');
        }

        return implode("\n", [
            ...$lines,
            '',
            'Pantau detail reservasi Anda di '.route('reservation.status'),
            '',
            'Terima kasih — Nabe Coffee.',
        ]);
    }

    /** Konfirmasi penyelesaian refund untuk reservasi batal ber-DP. */
    public static function refund(Reservation $reservation): string
    {
        $reservation->loadMissing('payment');
        $payment = $reservation->payment;
        $paidAmount = (int) ($payment?->paid_amount ?? 0);
        $refundLabel = $payment?->refund_status?->label() ?? 'Diperbarui';

        $intro = $payment?->refund_status === RefundStatus::Refunded
            ? 'Halo '.$reservation->contactName().', pengembalian dana untuk reservasi Anda di '.self::place($reservation).' telah selesai diproses.'
            : 'Halo '.$reservation->contactName().', status dana untuk reservasi Anda di '.self::place($reservation).' telah diperbarui: '.$refundLabel.'.';

        $lines = [
            $intro,
            '',
            ...self::schedule($reservation),
            'Status dana: '.$refundLabel,
        ];

        if ($paidAmount > 0) {
            $lines[] = 'Nominal tercatat: Rp'.number_format($paidAmount, 0, ',', '.');
        }

        return implode("\n", [
            ...$lines,
            '',
            'Bila ada pertanyaan, silakan hubungi admin cabang '.self::place($reservation).' via WhatsApp.',
            '',
            'Terima kasih — Nabe Coffee.',
        ]);
    }

    /** Konfirmasi pembatalan mandiri oleh pembeli dari halaman Cek Status. */
    public static function selfCanceled(Reservation $reservation): string
    {
        $lines = [
            'Halo '.$reservation->contactName().', reservasi Anda di '.self::place($reservation).' telah dibatalkan sesuai permintaan Anda.',
            '',
            ...self::schedule($reservation),
        ];

        if ((int) ($reservation->payment?->paid_amount ?? 0) > 0) {
            $lines[] = '';
            $lines[] = 'Dana yang sudah tercatat masuk akan dikoordinasikan pengembaliannya oleh admin cabang melalui WhatsApp.';
        }

        return implode("\n", [
            ...$lines,
            '',
            'Buat reservasi baru kapan saja di '.route('reservation.create'),
            '',
            'Terima kasih — Nabe Coffee.',
        ]);
    }

    /** Konfirmasi ubah jadwal mandiri oleh pembeli yang menunggu persetujuan ulang admin. */
    public static function selfRescheduled(Reservation $reservation): string
    {
        return implode("\n", [
            'Halo '.$reservation->contactName().', permintaan ubah jadwal reservasi Anda di '.self::place($reservation).' sudah tersimpan dan menunggu konfirmasi ulang admin cabang.',
            '',
            ...self::schedule($reservation),
            '',
            'Pantau status reservasi Anda di '.route('reservation.status'),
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
