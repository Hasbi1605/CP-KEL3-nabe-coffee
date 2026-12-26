<?php

namespace App\Notifications;

use App\Enums\ReservationStatus;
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

    /**
     * Format pesan khusus grup WhatsApp admin lintas semua cabang:
     * nama cabang tampil di baris pertama dan tanpa nomor HP / email pelanggan.
     *
     * @param  array<string, mixed>  $context
     */
    public static function whatsappGroupBody(Reservation $reservation, string $kind, array $context = []): string
    {
        $reservation->loadMissing(['branch', 'customer', 'capacitySlot', 'items', 'payment']);

        $branchName = $reservation->branch?->name ?? 'Nabe Coffee';
        $date = $reservation->reservation_date
            ? Carbon::parse($reservation->reservation_date)->locale('id')->translatedFormat('d M Y')
            : '-';

        $timeRange = '-';
        if ($reservation->capacitySlot !== null) {
            $start = substr((string) $reservation->capacitySlot->start_time, 0, 5);
            $end = substr((string) $reservation->capacitySlot->end_time, 0, 5);
            $timeRange = "{$start} - {$end} WIB";
        }

        $isHighPriority = ReservationPriorityDetector::isHighPriority($reservation, $context);
        $isAutoConfirmed = $kind === ReservationNotificationKind::NEW_RESERVATION
            && $reservation->status === ReservationStatus::Confirmed;

        $header = match ($kind) {
            ReservationNotificationKind::NEW_RESERVATION => $isAutoConfirmed
                ? 'RESERVASI BARU MASUK (Auto-Confirm)'
                : 'RESERVASI BARU MASUK',
            ReservationNotificationKind::HIGH_PRIORITY => 'RESERVASI BARU MASUK [PRIORITAS TINGGI]',
            ReservationNotificationKind::ESCALATION => 'ESKALASI >15 MENIT BELUM DIKONFIRMASI [PRIORITAS TINGGI]',
            ReservationNotificationKind::CANCELED => 'PEMBATALAN RESERVASI',
            ReservationNotificationKind::STATUS_CHANGED => 'UBAH JADWAL RESERVASI',
            default => 'NOTIFIKASI RESERVASI',
        };

        $lines = [
            "[{$branchName}] {$header}",
            'Kode: '.$reservation->reservation_code,
            'Tanggal: '.$date,
            'Jam: '.$timeRange,
            'Tamu: '.$reservation->guest_count.' orang'.($isHighPriority ? ' [PRIORITAS TINGGI]' : ''),
            'Pelanggan: '.$reservation->contactName(),
            'Status: '.$reservation->status->label(),
        ];

        $eventPurpose = $context['event_purpose'] ?? $reservation->event_purpose;
        if (is_string($eventPurpose) && trim($eventPurpose) !== '') {
            $lines[] = 'Acara: '.self::sanitizeGroupText($eventPurpose);
        }

        $facilities = $context['facilities'] ?? $reservation->facilities;
        if (is_array($facilities) && $facilities !== []) {
            $lines[] = 'Fasilitas: '.implode(', ', $facilities);
        }

        $orderLines = $reservation->orderLines();
        if ($orderLines !== []) {
            $totalItems = array_sum(array_column($orderLines, 'quantity'));
            $lines[] = 'Pre-order: '.$totalItems.' item (Rp'.number_format($reservation->preorderTotal(), 0, ',', '.').')';
        }

        if (! empty($context['previous_schedule'])) {
            $lines[] = 'Jadwal Sebelumnya: '.$context['previous_schedule'];
        }

        if (! empty($context['previous_status'])) {
            $lines[] = 'Status Sebelumnya: '.$context['previous_status'];
        }

        if (filled($reservation->cancel_reason)) {
            $lines[] = 'Alasan: '.$reservation->cancel_reason;
        }

        $notes = $context['notes'] ?? $reservation->notes;
        if (is_string($notes) && trim($notes) !== '') {
            $lines[] = 'Catatan: '.self::sanitizeGroupText($notes);
        }

        if (in_array($reservation->status, [ReservationStatus::Pending, ReservationStatus::Rescheduled], true)) {
            $lines[] = 'Aksi: /konfirmasi '.$reservation->reservation_code.' · /detail '.$reservation->reservation_code;
        }

        return implode("\n", $lines);
    }

    /**
     * Samarkan pola email atau nomor HP Indonesia yang mungkin ditulis pelanggan di catatan
     * atau tujuan acara sebelum teks dikirim ke grup WhatsApp admin, tanpa mengenai tanggal/jam/nominal.
     */
    public static function sanitizeGroupText(string $text): string
    {
        $sanitized = preg_replace('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[email disamarkan]', trim($text)) ?? trim($text);
        $sanitized = preg_replace('~(?<!\d)(?:\+?62|0)[\s.\-()/_]*8[\s.\-()/_]*[1-9](?:[\s.\-()/_]*\d){7,10}(?!\d)~', '[nomor disamarkan]', $sanitized) ?? $sanitized;

        return $sanitized;
    }
}
