<?php

namespace App\Notifications;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Services\WhatsApp\Bot\BotText;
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
     * tanpa nomor HP / email pelanggan. Admin cukup membalas pesan ini, jadi kode
     * reservasi harus tetap berada di barisnya sendiri (lihat ReservationPicker).
     *
     * @param  array<string, mixed>  $context
     */
    public static function whatsappGroupBody(Reservation $reservation, string $kind, array $context = []): string
    {
        $reservation->loadMissing(['branch', 'customer', 'capacitySlot', 'items', 'payment']);

        $autoConfirmed = $kind === ReservationNotificationKind::NEW_RESERVATION
            && $reservation->status === ReservationStatus::Confirmed;

        // Judul dan anak judul harus muat satu baris di layar HP supaya bingkainya tidak pecah.
        $branch = BotText::branch($reservation->branch?->name);
        [$icon, $title, $subtitle] = match ($kind) {
            ReservationNotificationKind::NEW_RESERVATION => ['🔔', 'RESERVASI BARU', $branch],
            ReservationNotificationKind::HIGH_PRIORITY => ['⚡', 'PRIORITAS TINGGI', "Reservasi baru · {$branch}"],
            ReservationNotificationKind::ESCALATION => ['⏰', 'BELUM DIKONFIRMASI', "Lewat 15 menit · {$branch}"],
            ReservationNotificationKind::CANCELED => ['🚫', 'RESERVASI DIBATALKAN', $branch],
            ReservationNotificationKind::STATUS_CHANGED => ['🔁', 'JADWAL DIUBAH', $branch],
            default => ['☕', 'KABAR RESERVASI', $branch],
        };

        $eventPurpose = $context['event_purpose'] ?? $reservation->event_purpose;
        $facilities = $context['facilities'] ?? $reservation->facilities;
        $notes = $context['notes'] ?? $reservation->notes;
        $orderCount = array_sum(array_column($reservation->orderLines(), 'quantity'));

        $lines = [
            BotText::header($title, $subtitle, $icon),
            BotText::name($reservation)." · {$reservation->guest_count} orang".BotText::priority($reservation, $context),
            BotText::date($reservation, 'l, j F Y'),
            BotText::range($reservation),
            '',
            BotText::tree([
                'Status: '.($autoConfirmed ? 'Terkonfirmasi otomatis' : $reservation->status->label()),
                ! empty($context['previous_schedule']) ? 'Jadwal lama: '.$context['previous_schedule'] : null,
                is_string($eventPurpose) && filled($eventPurpose) ? 'Acara: '.BotText::clean($eventPurpose) : null,
                is_array($facilities) && $facilities !== [] ? 'Fasilitas: '.implode(', ', $facilities) : null,
                $orderCount > 0 ? "Pre-order: {$orderCount} item · ".BotText::rupiah($reservation->preorderTotal()) : null,
                filled($reservation->cancel_reason) ? 'Alasan: '.BotText::clean($reservation->cancel_reason) : null,
                is_string($notes) && filled($notes) ? 'Catatan: '.BotText::clean($notes, 500) : null,
                $reservation->reservation_code,
            ]),
        ];

        if (in_array($reservation->status, [ReservationStatus::Pending, ReservationStatus::Rescheduled], true)) {
            $lines[] = BotText::hint('Balas pesan ini: *konfirmasi*, *batal* + alasan, atau *detail*');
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
