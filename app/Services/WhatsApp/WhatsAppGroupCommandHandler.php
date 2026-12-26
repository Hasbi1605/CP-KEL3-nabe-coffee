<?php

namespace App\Services\WhatsApp;

use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Jobs\SendReservationEticket;
use App\Jobs\SendReservationNotice;
use App\Models\Branch;
use App\Models\Reservation;
use App\Notifications\ReservationNotificationMessage;
use App\Notifications\ReservationPriorityDetector;
use App\Services\Payment\PaymentService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Validation\ValidationException;
use Throwable;

class WhatsAppGroupCommandHandler
{
    public const UNKNOWN_COMMAND_REPLY = 'Perintah tidak dikenali. Ketik /bantuan untuk melihat daftar perintah.';

    /**
     * Tangani perintah slash dari 1 grup WhatsApp admin lintas semua cabang.
     * Pesan di luar grup admin terdaftar atau obrolan biasa tanpa "/" diabaikan.
     *
     * @return array{handled: bool, reply: string|null}
     */
    public function handle(string $groupJid, string $text): array
    {
        $configuredGroup = trim((string) config('services.whatsapp.admin_group_jid', ''));
        if ($configuredGroup === '' || trim($groupJid) !== $configuredGroup) {
            return ['handled' => false, 'reply' => null];
        }

        $trimmed = trim($text);
        if (! str_starts_with($trimmed, '/')) {
            return ['handled' => false, 'reply' => null];
        }

        $parts = preg_split('/\s+/', $trimmed) ?: [];
        $command = strtolower((string) ($parts[0] ?? ''));
        $argument = isset($parts[1]) ? trim((string) $parts[1]) : '';
        $filter = trim(implode(' ', array_slice($parts, 1)));
        $tail = trim(implode(' ', array_slice($parts, 2)));

        $reply = match ($command) {
            '/hariini' => $this->forDate(now('Asia/Jakarta'), 'Reservasi hari ini', $filter),
            '/besok' => $this->forDate(now('Asia/Jakarta')->addDay(), 'Reservasi besok (persiapan ruang & bahan)', $filter, includePrepDetails: true),
            '/pending' => $this->pending($filter),
            '/detail' => $this->detail($argument),
            '/konfirmasi' => $this->confirm($argument),
            '/batal' => $this->cancel($argument, $tail),
            '/checkin' => $this->checkIn($argument),
            '/dp' => $this->markDownPayment($argument, $tail),
            '/bantuan', '/help' => $this->help(),
            default => self::UNKNOWN_COMMAND_REPLY,
        };

        return ['handled' => true, 'reply' => $reply];
    }

    private function forDate(Carbon $date, string $title, string $branchFilter, bool $includePrepDetails = false): string
    {
        $resolved = $this->resolveBranchFilter($branchFilter);
        if ($resolved['error'] !== null) {
            return $resolved['error'];
        }

        $branch = $resolved['branch'];
        $dateLabel = $date->copy()->locale('id')->translatedFormat('d F Y');

        $query = Reservation::query()
            ->with(['branch', 'customer', 'capacitySlot', 'payment', 'items.menu'])
            ->whereDate('reservations.reservation_date', $date->toDateString())
            ->where('reservations.status', '!=', ReservationStatus::Canceled)
            ->leftJoin('capacity_slots', 'reservations.capacity_slot_id', '=', 'capacity_slots.id')
            ->orderBy('capacity_slots.start_time')
            ->orderBy('reservations.branch_id')
            ->orderBy('reservations.id')
            ->select('reservations.*');

        if ($branch !== null) {
            $query->where('reservations.branch_id', $branch->id);
        }

        /** @var EloquentCollection<int, Reservation> $reservations */
        $reservations = $query->get();
        $scopeLabel = $branch !== null ? $branch->name : 'Semua Cabang';

        if ($reservations->isEmpty()) {
            return "{$title} — {$scopeLabel} ({$dateLabel}): belum ada reservasi aktif.";
        }

        $lines = ["{$title} — {$scopeLabel} ({$dateLabel}):"];

        foreach ($reservations as $reservation) {
            $lines[] = $this->formatReservationLine($reservation, $includePrepDetails);
        }

        $lines[] = 'Ketik /detail <kode> untuk rincian atau /konfirmasi <kode>.';

        return implode("\n", $lines);
    }

    private function pending(string $branchFilter): string
    {
        $resolved = $this->resolveBranchFilter($branchFilter);
        if ($resolved['error'] !== null) {
            return $resolved['error'];
        }

        $branch = $resolved['branch'];

        $query = Reservation::query()
            ->with(['branch', 'customer', 'capacitySlot', 'payment'])
            ->needsAction()
            ->leftJoin('capacity_slots', 'reservations.capacity_slot_id', '=', 'capacity_slots.id')
            ->orderBy('reservations.reservation_date')
            ->orderBy('capacity_slots.start_time')
            ->orderBy('reservations.id')
            ->select('reservations.*')
            ->limit(25);

        if ($branch !== null) {
            $query->where('reservations.branch_id', $branch->id);
        }

        /** @var EloquentCollection<int, Reservation> $reservations */
        $reservations = $query->get();
        $scopeLabel = $branch !== null ? $branch->name : 'Semua Cabang';

        if ($reservations->isEmpty()) {
            return "Reservasi pending — {$scopeLabel}: semua reservasi sudah ditangani.";
        }

        $lines = ["Reservasi menunggu konfirmasi — {$scopeLabel}:"];

        foreach ($reservations as $reservation) {
            $branchName = $this->shortBranchName($reservation->branch?->name);
            $date = $reservation->reservation_date?->copy()->locale('id')->translatedFormat('d M') ?? '-';
            $time = $this->slotStart($reservation);
            $priority = ReservationPriorityDetector::isHighPriority($reservation) ? ' [PRIORITAS TINGGI]' : '';
            $lines[] = "- {$reservation->reservation_code} · [{$branchName}] · {$date} {$time} · {$reservation->guest_count} tamu · {$reservation->status->label()} · {$reservation->contactName()}{$priority}";
        }

        $lines[] = 'Balas /konfirmasi <kode> atau /detail <kode>.';

        return implode("\n", $lines);
    }

    private function detail(string $argument): string
    {
        $reservation = $this->findByCodeOrId($argument);
        if ($reservation === null) {
            return 'Reservasi tidak ditemukan. Periksa kode reservasi lalu coba lagi.';
        }

        $reservation->loadMissing(['branch', 'customer', 'capacitySlot', 'items.menu', 'payment']);

        $branchName = $reservation->branch?->name ?? 'Nabe Coffee';
        $date = $reservation->reservation_date?->copy()->locale('id')->translatedFormat('d F Y') ?? '-';
        $time = $this->slotRange($reservation);
        $priority = ReservationPriorityDetector::isHighPriority($reservation) ? ' [PRIORITAS TINGGI]' : '';

        $lines = [
            "[{$branchName}] DETAIL RESERVASI",
            'Kode: '.$reservation->reservation_code,
            'Status: '.$reservation->statusLabel(),
            'Tanggal: '.$date,
            'Jam: '.$time,
            'Tamu: '.$reservation->guest_count.' orang'.$priority,
            'Pelanggan: '.$reservation->contactName(),
        ];

        if (filled($reservation->event_purpose)) {
            $lines[] = 'Acara: '.ReservationNotificationMessage::sanitizeGroupText((string) $reservation->event_purpose);
        }

        if (is_array($reservation->facilities) && $reservation->facilities !== []) {
            $lines[] = 'Fasilitas: '.implode(', ', $reservation->facilities);
        }

        $orderLines = $reservation->orderLines();
        if ($orderLines === []) {
            $lines[] = 'Pre-order: Order langsung di outlet';
        } else {
            $itemsSummary = array_map(
                fn (array $item): string => "{$item['quantity']}× {$item['label']}",
                $orderLines,
            );
            $lines[] = 'Pre-order: '.implode(', ', $itemsSummary).' (Total Rp'.number_format($reservation->preorderTotal(), 0, ',', '.').')';
        }

        $payment = $reservation->payment;
        if ($payment === null) {
            $lines[] = 'Pembayaran: Belum ada catatan pembayaran';
        } else {
            $paymentLine = 'Pembayaran: '.$payment->status->label()
                .' · Total Rp'.number_format((int) $payment->total_amount, 0, ',', '.');
            if ((int) ($payment->down_payment_amount ?? 0) > 0) {
                $paymentLine .= ' · Acuan DP Rp'.number_format((int) $payment->down_payment_amount, 0, ',', '.');
            }
            if ((int) ($payment->paid_amount ?? 0) > 0) {
                $paymentLine .= ' · Diterima Rp'.number_format((int) $payment->paid_amount, 0, ',', '.');
            }
            $lines[] = $paymentLine;
        }

        if (filled($reservation->cancel_reason)) {
            $lines[] = 'Alasan Batal: '.$reservation->cancel_reason;
        }

        if (filled($reservation->notes)) {
            $lines[] = 'Catatan: '.ReservationNotificationMessage::sanitizeGroupText((string) $reservation->notes);
        }

        return implode("\n", $lines);
    }

    private function confirm(string $argument): string
    {
        $reservation = $this->findByCodeOrId($argument);
        if ($reservation === null) {
            return 'Reservasi tidak ditemukan. Periksa kode reservasi lalu coba lagi.';
        }

        $reservation->loadMissing(['branch', 'customer', 'capacitySlot']);
        $branchName = $reservation->branch?->name ?? 'Nabe Coffee';

        if ($reservation->status === ReservationStatus::Confirmed) {
            return "[{$branchName}] Reservasi {$reservation->reservation_code} sudah dikonfirmasi.";
        }

        if (! $reservation->status->canTransitionTo(ReservationStatus::Confirmed)) {
            return "[{$branchName}] Reservasi {$reservation->reservation_code} tidak dapat dikonfirmasi dari status {$reservation->status->label()}.";
        }

        $started = $reservation->hasStarted();
        $reservation->update(['status' => ReservationStatus::Confirmed]);

        try {
            SendReservationEticket::dispatch($reservation->id);
        } catch (Throwable $e) {
            report($e);
        }

        if ($started) {
            return "[{$branchName}] Reservasi {$reservation->reservation_code} berhasil dikonfirmasi. (Jadwal sudah lewat, e-tiket email tidak dikirim.)";
        }

        return "[{$branchName}] Reservasi {$reservation->reservation_code} berhasil dikonfirmasi. E-tiket dikirim ke email pelanggan.";
    }

    private function cancel(string $argument, string $reason): string
    {
        $reservation = $this->findByCodeOrId($argument);
        if ($reservation === null) {
            return 'Reservasi tidak ditemukan. Periksa kode reservasi lalu coba lagi.';
        }

        $reservation->loadMissing(['branch', 'customer', 'capacitySlot']);
        $branchName = $reservation->branch?->name ?? 'Nabe Coffee';

        if ($reservation->status === ReservationStatus::Canceled) {
            return "[{$branchName}] Reservasi {$reservation->reservation_code} sudah dibatalkan.";
        }

        if (! $reservation->status->canTransitionTo(ReservationStatus::Canceled)) {
            return "[{$branchName}] Reservasi {$reservation->reservation_code} tidak dapat dibatalkan dari status {$reservation->status->label()}.";
        }

        $started = $reservation->hasStarted();
        $reservation->update([
            'status' => ReservationStatus::Canceled,
            'cancel_reason' => $reason !== '' ? mb_substr($reason, 0, 200) : null,
        ]);

        app(PaymentService::class)->cancelForReservation($reservation);
        SendReservationNotice::notify($reservation->fresh(), WhatsAppNotificationService::KIND_REJECTED);

        if ($started) {
            return "[{$branchName}] Reservasi {$reservation->reservation_code} berhasil dibatalkan. (Jadwal sudah lewat, email pemberitahuan tidak dikirim.)";
        }

        return "[{$branchName}] Reservasi {$reservation->reservation_code} berhasil dibatalkan dan email pemberitahuan telah dikirim ke pelanggan.";
    }

    private function checkIn(string $argument): string
    {
        $reservation = $this->findByCodeOrId($argument);
        if ($reservation === null) {
            return 'Reservasi tidak ditemukan. Periksa kode reservasi lalu coba lagi.';
        }

        $reservation->loadMissing('branch');
        $branchName = $reservation->branch?->name ?? 'Nabe Coffee';

        if ($reservation->status === ReservationStatus::Completed) {
            return "[{$branchName}] Reservasi {$reservation->reservation_code} sudah tercatat hadir (Selesai).";
        }

        if (! $reservation->status->canTransitionTo(ReservationStatus::Completed)) {
            return "[{$branchName}] Check-in gagal: status reservasi {$reservation->reservation_code} saat ini {$reservation->status->label()}.";
        }

        $reservation->update(['status' => ReservationStatus::Completed]);

        return "[{$branchName}] Check-in reservasi {$reservation->reservation_code} berhasil dicatat (Selesai).";
    }

    private function markDownPayment(string $argument, string $rawAmount): string
    {
        $reservation = $this->findByCodeOrId($argument);
        if ($reservation === null) {
            return 'Reservasi tidak ditemukan. Periksa kode reservasi lalu coba lagi.';
        }

        $reservation->loadMissing(['branch', 'payment', 'items']);
        $branchName = $reservation->branch?->name ?? 'Nabe Coffee';

        if ($reservation->status === ReservationStatus::Canceled) {
            return "[{$branchName}] Reservasi {$reservation->reservation_code} sudah dibatalkan sehingga DP tidak dapat ditandai.";
        }

        $parsedAmount = null;
        if ($rawAmount !== '') {
            $parsedAmount = $this->parseNominal($rawAmount);
            if ($parsedAmount === null) {
                return 'Format nominal DP tidak valid. Contoh: /dp '.$reservation->reservation_code.' 100000, /dp '.$reservation->reservation_code.' 100.000, atau /dp '.$reservation->reservation_code.' 100rb.';
            }

            if ((int) ($reservation->payment?->total_amount ?? 0) === 0 && $parsedAmount > 100000000) {
                return "[{$branchName}] Nominal DP melebihi batas wajar (maksimal Rp100.000.000). Periksa kembali nominalnya.";
            }
        }

        $previousStatus = $reservation->payment?->status;
        $notesToSave = blank($reservation->payment?->notes)
            ? 'Ditandai lewat grup WhatsApp admin.'
            : null;

        try {
            $payment = app(PaymentService::class)->mark(
                $reservation,
                null,
                PaymentStatus::DownPaymentReceived,
                $parsedAmount,
                $notesToSave,
            );
        } catch (ValidationException $e) {
            $firstError = collect($e->errors())->flatten()->first() ?? 'Gagal menandai DP.';

            return "[{$branchName}] {$firstError}";
        }

        $paidLabel = 'Rp'.number_format((int) ($payment->paid_amount ?? 0), 0, ',', '.');
        $emailSent = $payment->status !== $previousStatus || $parsedAmount !== null;

        if ($emailSent) {
            app(WhatsAppNotificationService::class)->sendCustomerNotice(
                $reservation->fresh(),
                WhatsAppNotificationService::KIND_PAYMENT,
            );

            return "[{$branchName}] DP untuk {$reservation->reservation_code} ditandai diterima ({$paidLabel}). Konfirmasi DP dikirim ke email pelanggan.";
        }

        return "[{$branchName}] DP untuk {$reservation->reservation_code} sudah berstatus DP diterima ({$paidLabel}).";
    }

    /**
     * Parse nominal DP secara ketat: mendukung angka polos (100000), pemisah titik ribuan
     * (100.000 / 50.000,00), awalan Rp (Rp 100.000), atau akhiran k/rb/ribu/jt/juta.
     * Input negatif atau bercampur teks lain ditolak.
     */
    private function parseNominal(string $rawAmount): ?int
    {
        $trimmed = trim($rawAmount);
        if ($trimmed === '') {
            return null;
        }

        $withoutPrefix = trim((string) preg_replace('/^rp\.?\s*/i', '', $trimmed));
        if ($withoutPrefix === '' || str_starts_with($withoutPrefix, '-')) {
            return null;
        }

        $amount = null;

        if (preg_match('/^\d+$/', $withoutPrefix) === 1) {
            $amount = (int) $withoutPrefix;
        } elseif (preg_match('/^\d{1,3}(?:\.\d{3})+(?:,00)?$/', $withoutPrefix) === 1) {
            $digits = str_replace('.', '', (string) preg_replace('/,00$/', '', $withoutPrefix));
            $amount = (int) $digits;
        } elseif (preg_match('/^\d+,00$/', $withoutPrefix) === 1) {
            $amount = (int) preg_replace('/,00$/', '', $withoutPrefix);
        } elseif (preg_match('/^(\d+(?:[.,]\d{1,2})?)\s*(k|rb|ribu|jt|juta)$/i', $withoutPrefix, $matches) === 1) {
            $base = (float) str_replace(',', '.', $matches[1]);
            $unit = strtolower($matches[2]);
            $multiplier = in_array($unit, ['jt', 'juta'], true) ? 1000000 : 1000;
            $amount = (int) round($base * $multiplier);
        }

        return $amount !== null && $amount > 0 ? $amount : null;
    }

    private function help(): string
    {
        return implode("\n", [
            'Daftar perintah Bot Admin Nabe Coffee:',
            '1. /hariini [cabang] — jadwal reservasi hari ini',
            '2. /besok [cabang] — jadwal besok (persiapan ruang & bahan)',
            '3. /pending [cabang] — daftar reservasi menunggu konfirmasi',
            '4. /detail <kode> — rincian lengkap 1 reservasi',
            '5. /konfirmasi <kode> — konfirmasi & kirim e-tiket email',
            '6. /batal <kode> [alasan] — batalkan & kirim email pembeli',
            '7. /checkin <kode> — tandai tamu sudah hadir',
            '8. /dp <kode> [nominal] — tandai DP diterima & kirim email DP',
            '9. /bantuan — tampilkan daftar perintah ini',
        ]);
    }

    /**
     * @return array{branch: Branch|null, error: string|null}
     */
    private function resolveBranchFilter(string $branchFilter): array
    {
        $needle = trim($branchFilter);
        if ($needle === '') {
            return ['branch' => null, 'error' => null];
        }

        $branches = Branch::query()->orderBy('id')->get();
        $lowerNeedle = mb_strtolower($needle);

        $matches = $branches->filter(
            fn (Branch $branch): bool => str_contains(mb_strtolower($branch->name), $lowerNeedle)
        )->values();

        if ($matches->isEmpty()) {
            $available = $branches
                ->map(fn (Branch $branch): string => $this->shortBranchName($branch->name))
                ->implode(', ');

            return [
                'branch' => null,
                'error' => "Cabang \"{$needle}\" tidak ditemukan. Pilihan cabang: {$available}.",
            ];
        }

        if ($matches->count() > 1) {
            $matchedNames = $matches
                ->map(fn (Branch $branch): string => $this->shortBranchName($branch->name))
                ->implode(', ');

            return [
                'branch' => null,
                'error' => "Filter cabang \"{$needle}\" cocok dengan beberapa cabang. Pilih salah satu: {$matchedNames}.",
            ];
        }

        return ['branch' => $matches->first(), 'error' => null];
    }

    private function findByCodeOrId(string $argument): ?Reservation
    {
        if ($argument === '') {
            return null;
        }

        if (ctype_digit($argument)) {
            $byId = Reservation::query()->where('id', (int) $argument)->first();
            if ($byId !== null) {
                return $byId;
            }
        }

        return Reservation::query()
            ->whereRaw('UPPER(reservation_code) = ?', [strtoupper($argument)])
            ->first();
    }

    private function formatReservationLine(Reservation $reservation, bool $includePrepDetails): string
    {
        $branchName = $this->shortBranchName($reservation->branch?->name);
        $time = $this->slotStart($reservation);
        $payment = $reservation->payment?->status->label() ?? 'Belum ada catatan';
        $priority = ReservationPriorityDetector::isHighPriority($reservation) ? ' [PRIORITAS TINGGI]' : '';

        $line = "- [{$branchName}] {$reservation->reservation_code} · {$time} · {$reservation->guest_count} tamu · {$reservation->statusLabel()} · {$payment} · {$reservation->contactName()}{$priority}";

        if ($includePrepDetails) {
            $prep = [];
            if (filled($reservation->event_purpose)) {
                $prep[] = ReservationNotificationMessage::sanitizeGroupText((string) $reservation->event_purpose);
            }
            if (is_array($reservation->facilities) && $reservation->facilities !== []) {
                $prep[] = implode(', ', $reservation->facilities);
            }
            $orderCount = array_sum(array_column($reservation->orderLines(), 'quantity'));
            if ($orderCount > 0) {
                $prep[] = "Pre-order {$orderCount} item";
            }
            if ($prep !== []) {
                $line .= ' ('.implode(' · ', $prep).')';
            }
        }

        return $line;
    }

    private function shortBranchName(?string $name): string
    {
        $trimmed = trim((string) preg_replace('/^Nabe Coffee\s*/i', '', (string) $name));

        return $trimmed !== '' ? $trimmed : ((string) $name ?: 'Nabe Coffee');
    }

    private function slotStart(Reservation $reservation): string
    {
        return $reservation->capacitySlot
            ? substr((string) $reservation->capacitySlot->start_time, 0, 5)
            : '-';
    }

    private function slotRange(Reservation $reservation): string
    {
        if ($reservation->capacitySlot === null) {
            return '-';
        }

        $start = substr((string) $reservation->capacitySlot->start_time, 0, 5);
        $end = substr((string) $reservation->capacitySlot->end_time, 0, 5);

        return "{$start} - {$end} WIB";
    }
}
