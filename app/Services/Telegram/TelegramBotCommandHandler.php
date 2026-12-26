<?php

namespace App\Services\Telegram;

use App\Enums\ReservationStatus;
use App\Jobs\SendReservationEticket;
use App\Jobs\SendReservationNotice;
use App\Models\Branch;
use App\Models\Reservation;
use App\Notifications\BranchNotificationDispatcher;
use App\Services\Payment\PaymentService;
use App\Services\WhatsApp\WhatsAppNotificationService;
use Throwable;

class TelegramBotCommandHandler
{
    public function __construct(
        private readonly TelegramBranchResolver $branches,
        private readonly BranchNotificationDispatcher $notifications,
    ) {}

    /**
     * Tangani satu pesan teks dari chat Telegram.
     *
     * Chat yang tidak terdaftar tidak mendapat balasan dan tidak dapat
     * membaca/mengubah data apa pun. Untuk chat terdaftar, semua query
     * selalu dibatasi branch_id cabang tersebut.
     *
     * @return array{handled: bool, branch_id: int|null, reply: string|null}
     */
    public function handle(string $chatId, string $text): array
    {
        $branch = $this->branches->resolve($chatId);

        if ($branch === null) {
            return ['handled' => false, 'branch_id' => null, 'reply' => null];
        }

        $trimmed = trim($text);

        // Abaikan obrolan grup biasa yang tidak diawali "/" agar bot tidak spam.
        if (! str_starts_with($trimmed, '/')) {
            return ['handled' => false, 'branch_id' => $branch->id, 'reply' => null];
        }

        $parts = preg_split('/\s+/', $trimmed) ?: [];
        $command = strtolower((string) ($parts[0] ?? ''));
        $command = preg_replace('/@.+$/', '', $command) ?? $command;
        $argument = isset($parts[1]) ? trim((string) $parts[1]) : '';

        $reply = match ($command) {
            '/hariini' => $this->today($branch),
            '/konfirmasi' => $this->confirm($branch, $argument),
            '/batal' => $this->cancel($branch, $argument, implode(' ', array_slice($parts, 2))),
            default => 'Perintah tidak dikenali. Gunakan /hariini, /konfirmasi <kode reservasi>, atau /batal <kode reservasi> <alasan>.',
        };

        return ['handled' => true, 'branch_id' => $branch->id, 'reply' => $reply];
    }

    private function today(Branch $branch): string
    {
        $reservations = Reservation::query()
            ->with(['customer', 'capacitySlot', 'payment'])
            ->where('reservations.branch_id', $branch->id)
            ->whereDate('reservations.reservation_date', today())
            ->leftJoin('capacity_slots', 'reservations.capacity_slot_id', '=', 'capacity_slots.id')
            ->orderBy('capacity_slots.start_time')
            ->orderBy('reservations.id')
            ->select('reservations.*')
            ->get();

        if ($reservations->isEmpty()) {
            return 'Reservasi hari ini di '.$branch->name.': belum ada reservasi.';
        }

        $lines = [
            'Reservasi hari ini — '.$branch->name.' ('.today()->translatedFormat('d F Y').'):',
        ];

        foreach ($reservations as $reservation) {
            $time = $reservation->capacitySlot
                ? substr((string) $reservation->capacitySlot->start_time, 0, 5)
                : '-';
            $payment = $reservation->payment?->status->label() ?? 'Belum ada catatan pembayaran';
            $lines[] = '- '.$reservation->reservation_code.' · '.$time.' · '.$reservation->guest_count.' tamu · '
                .$reservation->status->label().' · Pembayaran: '.$payment.' · '.$reservation->contactName();
        }

        $lines[] = 'Gunakan /konfirmasi <kode reservasi> atau /batal <kode reservasi> <alasan>.';

        return implode("\n", $lines);
    }

    private function confirm(Branch $branch, string $argument): string
    {
        $reservation = $this->findForBranch($branch, $argument);

        if ($reservation === null) {
            return 'Reservasi tidak ditemukan untuk cabang ini. Periksa kode reservasi lalu coba lagi.';
        }

        if ($reservation->status === ReservationStatus::Confirmed) {
            return 'Reservasi '.$reservation->reservation_code.' sudah dikonfirmasi.';
        }

        if (! $reservation->status->canTransitionTo(ReservationStatus::Confirmed)) {
            return 'Reservasi '.$reservation->reservation_code.' tidak dapat dikonfirmasi dari status '.$reservation->status->label().'.';
        }

        $previousStatus = $reservation->status->label();
        $reservation->update(['status' => ReservationStatus::Confirmed]);

        // E-tiket WhatsApp mengikuti konfirmasi yang sama seperti dashboard
        // web 5.3. Kegagalan antrean tidak membatalkan konfirmasi bot.
        try {
            SendReservationEticket::dispatch($reservation->id);
        } catch (Throwable $e) {
            report($e);
        }

        $this->notifyStatusChanged($reservation, $previousStatus);

        return 'Reservasi '.$reservation->reservation_code.' berhasil dikonfirmasi untuk '.$branch->name.'.';
    }

    private function cancel(Branch $branch, string $argument, string $reason): string
    {
        $reservation = $this->findForBranch($branch, $argument);

        if ($reservation === null) {
            return 'Reservasi tidak ditemukan untuk cabang ini. Periksa kode reservasi lalu coba lagi.';
        }

        if ($reservation->status === ReservationStatus::Canceled) {
            return 'Reservasi '.$reservation->reservation_code.' sudah dibatalkan.';
        }

        if (! $reservation->status->canTransitionTo(ReservationStatus::Canceled)) {
            return 'Reservasi '.$reservation->reservation_code.' tidak dapat dibatalkan dari status '.$reservation->status->label().'.';
        }

        $previousStatus = $reservation->status->label();
        $reservation->update([
            'status' => ReservationStatus::Canceled,
            'cancel_reason' => $reason !== '' ? mb_substr($reason, 0, 200) : null,
        ]);
        app(PaymentService::class)->cancelForReservation($reservation);
        SendReservationNotice::notify($reservation, WhatsAppNotificationService::KIND_REJECTED);
        $this->notifyCanceled($reservation, $previousStatus);

        return 'Reservasi '.$reservation->reservation_code.' berhasil dibatalkan untuk '.$branch->name.'.';
    }

    private function findForBranch(Branch $branch, string $argument): ?Reservation
    {
        if ($argument === '') {
            return null;
        }

        $query = Reservation::query()->where('branch_id', $branch->id);

        // Sintaks PRD memakai <ID>; terima ID numerik internal, tetapi kode
        // reservasi tetap menjadi pengenal utama yang ditampilkan bot.
        if (ctype_digit($argument)) {
            $byId = (clone $query)->where('id', (int) $argument)->first();
            if ($byId !== null) {
                return $byId;
            }
        }

        return $query
            ->whereRaw('UPPER(reservation_code) = ?', [strtoupper($argument)])
            ->first();
    }

    private function notifyStatusChanged(Reservation $reservation, string $previousStatus): void
    {
        try {
            $this->notifications->dispatchStatusChanged($reservation, $previousStatus, ['skip_whatsapp_group' => true]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function notifyCanceled(Reservation $reservation, string $previousStatus): void
    {
        try {
            $this->notifications->dispatchCanceled($reservation, [
                'previous_status' => $previousStatus,
                'skip_whatsapp_group' => true,
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
