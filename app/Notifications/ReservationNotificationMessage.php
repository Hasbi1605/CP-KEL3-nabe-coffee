<?php

namespace App\Notifications;

use App\Models\Reservation;
use Carbon\Carbon;

class ReservationNotificationMessage
{
    public static function subject(Reservation $reservation, string $kind): string
    {
        $branchName = $reservation->branch?->name ?? 'Nabe Coffee';
        $code = $reservation->reservation_code;

        return match ($kind) {
            ReservationNotificationKind::NEW_RESERVATION => "[{$branchName}] Reservasi Baru {$code}",
            ReservationNotificationKind::STATUS_CHANGED => "[{$branchName}] Perubahan Status Reservasi {$code}",
            ReservationNotificationKind::CANCELED => "[{$branchName}] Pembatalan Reservasi {$code}",
            ReservationNotificationKind::HIGH_PRIORITY => "[{$branchName}] PRIORITAS TINGGI: Reservasi {$code}",
            ReservationNotificationKind::ESCALATION => "[{$branchName}] ESKALASI 15 Menit: Reservasi {$code} Belum Dikonfirmasi",
            default => "[{$branchName}] Notifikasi Reservasi {$code}",
        };
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function body(Reservation $reservation, string $kind, array $context = []): string
    {
        $reservation->loadMissing(['branch', 'customer', 'capacitySlot']);

        $header = match ($kind) {
            ReservationNotificationKind::NEW_RESERVATION => 'RESERVASI BARU MASUK',
            ReservationNotificationKind::STATUS_CHANGED => 'PERUBAHAN STATUS RESERVASI',
            ReservationNotificationKind::CANCELED => 'PEMBATALAN RESERVASI',
            ReservationNotificationKind::HIGH_PRIORITY => 'PERINGATAN RESERVASI PRIORITAS TINGGI',
            ReservationNotificationKind::ESCALATION => 'ESKALASI: RESERVASI PRIORITAS TINGGI BELUM DIKONFIRMASI (>15 MENIT)',
            default => 'NOTIFIKASI RESERVASI',
        };

        $branchName = $reservation->branch?->name ?? 'Nabe Coffee';
        $date = $reservation->reservation_date
            ? Carbon::parse($reservation->reservation_date)->translatedFormat('d M Y')
            : '-';

        $timeRange = '-';
        if ($reservation->capacitySlot !== null) {
            $start = substr((string) $reservation->capacitySlot->start_time, 0, 5);
            $end = substr((string) $reservation->capacitySlot->end_time, 0, 5);
            $timeRange = "{$start} - {$end} WIB";
        }

        $customerName = $reservation->contactName();
        $customerPhone = $reservation->customer?->phone ?? '-';
        $statusLabel = $reservation->status->label();
        $isHighPriority = ReservationPriorityDetector::isHighPriority($reservation, $context);

        $lines = [
            $header,
            'Cabang: '.$branchName,
            'Kode Reservasi: '.$reservation->reservation_code,
            'Tanggal: '.$date,
            'Jam: '.$timeRange,
            'Jumlah Tamu: '.$reservation->guest_count.' orang'.($isHighPriority ? ' [PRIORITAS TINGGI]' : ''),
            'Pelanggan: '.$customerName.' ('.$customerPhone.')',
            'Status Saat Ini: '.$statusLabel,
        ];

        if (! empty($context['previous_status'])) {
            $lines[] = 'Status Sebelumnya: '.$context['previous_status'];
        }

        if (! empty($context['previous_schedule'])) {
            $lines[] = 'Jadwal Sebelumnya: '.$context['previous_schedule'];
        }

        if (filled($reservation->cancel_reason)) {
            $lines[] = 'Alasan Pembatalan: '.$reservation->cancel_reason;
        }

        if (! empty($context['event_purpose'])) {
            $lines[] = 'Acara / Tujuan: '.$context['event_purpose'];
        }

        if (! empty($context['facilities']) && is_array($context['facilities'])) {
            $lines[] = 'Fasilitas: '.implode(', ', $context['facilities']);
        }

        $notes = $context['notes'] ?? $reservation->notes;
        if (! empty($notes)) {
            $lines[] = 'Catatan: '.$notes;
        }

        if ($kind === ReservationNotificationKind::ESCALATION) {
            $lines[] = 'Mohon segera ditindaklanjuti oleh penanggung jawab cabang.';
        }

        return implode("\n", $lines);
    }
}
