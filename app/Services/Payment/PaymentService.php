<?php

namespace App\Services\Payment;

use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\ReservationStatus;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use App\Services\WhatsApp\WaMeLink;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    public function __construct(private readonly PaymentSettingsService $settings) {}

    /**
     * Buat catatan pembayaran manual untuk reservasi baru. Website tidak
     * menerima pembayaran; catatan ini hanya menjadi acuan admin ketika
     * pelanggan menyelesaikan DP/pelunasan melalui WhatsApp.
     */
    public function createForReservation(Reservation $reservation, string $paymentScheme, int $total): Payment
    {
        $total = max(0, $total);

        $attributes = match ($paymentScheme) {
            'full' => [
                'status' => PaymentStatus::AwaitingConfirmation,
                'down_payment_amount' => $total,
            ],
            'outlet' => [
                'status' => PaymentStatus::NotRequired,
                'down_payment_amount' => 0,
            ],
            default => [
                'status' => PaymentStatus::AwaitingConfirmation,
                'down_payment_amount' => $this->settings->dpAmount($total),
            ],
        };

        return Payment::query()->firstOrCreate(
            ['reservation_id' => $reservation->id],
            [
                ...$attributes,
                'total_amount' => $total,
                'paid_amount' => null,
            ],
        );
    }

    /**
     * Tandai hasil verifikasi manual admin. Nominal diterima tidak pernah
     * boleh melebihi total reservasi dan transisi terminal tidak dapat
     * dibuka kembali dari halaman ini.
     */
    public function mark(Reservation $reservation, ?User $admin, PaymentStatus $target, ?int $paidAmount = null, ?string $notes = null): Payment
    {
        $payment = $reservation->payment()->first()
            ?? $this->createForReservation($reservation, $this->schemeFor($reservation), $reservation->preorderTotal());
        $total = max(0, (int) $payment->total_amount);

        if ($target !== $payment->status && ! $payment->status->canTransitionTo($target)) {
            throw ValidationException::withMessages([
                'payment_status' => 'Status pembayaran tidak dapat diubah dari '.$payment->status->label().' ke '.$target->label().'.',
            ]);
        }

        // Memperbarui catatan verifikasi atau koreksi nominal tanpa mengubah status
        // tetap diperbolehkan selama nominal valid terhadap aturan status saat ini.
        if ($target === $payment->status) {
            $update = [
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : $payment->notes,
                'marked_by' => $admin?->id ?? $payment->marked_by,
                'marked_at' => now(),
            ];

            if ($paidAmount !== null && in_array($target, [PaymentStatus::DownPaymentReceived, PaymentStatus::PaidInFull], true)) {
                if ($target === PaymentStatus::DownPaymentReceived && $paidAmount <= 0) {
                    throw ValidationException::withMessages([
                        'paid_amount' => 'Nominal DP yang diterima wajib lebih dari Rp0.',
                    ]);
                }

                if ($paidAmount < 0 || ($total > 0 && $paidAmount > $total)) {
                    throw ValidationException::withMessages([
                        'paid_amount' => 'Nominal yang diterima tidak boleh melebihi total reservasi.',
                    ]);
                }

                if ($target === PaymentStatus::PaidInFull && $total > 0 && $paidAmount !== $total) {
                    throw ValidationException::withMessages([
                        'paid_amount' => 'Nominal pelunasan harus sama dengan total reservasi.',
                    ]);
                }

                $update['paid_amount'] = $paidAmount;
            }

            $payment->update($update);

            return $payment->refresh();
        }

        $paidAmount = match ($target) {
            PaymentStatus::PaidInFull => $paidAmount ?? $total,
            PaymentStatus::DownPaymentReceived => $paidAmount ?? (int) ($payment->down_payment_amount ?? 0),
            // Uang yang sudah masuk tetap tercatat supaya pengembaliannya bisa diurus.
            PaymentStatus::Canceled => $payment->paid_amount,
            PaymentStatus::NotRequired => null,
            default => $paidAmount,
        };

        if ($target === PaymentStatus::DownPaymentReceived && ($paidAmount === null || $paidAmount <= 0)) {
            throw ValidationException::withMessages([
                'paid_amount' => 'Nominal DP yang diterima wajib lebih dari Rp0.',
            ]);
        }

        if ($paidAmount !== null && ($paidAmount < 0 || ($total > 0 && $paidAmount > $total))) {
            throw ValidationException::withMessages([
                'paid_amount' => 'Nominal yang diterima tidak boleh melebihi total reservasi.',
            ]);
        }

        if ($target === PaymentStatus::PaidInFull && $total > 0 && $paidAmount !== $total) {
            throw ValidationException::withMessages([
                'paid_amount' => 'Nominal pelunasan harus sama dengan total reservasi.',
            ]);
        }

        $payment->update([
            'status' => $target,
            'paid_amount' => $paidAmount,
            'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : $payment->notes,
            'marked_by' => $admin?->id ?? $payment->marked_by,
            'marked_at' => now(),
        ]);

        return $payment->refresh();
    }

    /**
     * Sinkronkan status pembayaran menjadi `canceled` saat reservasi dibatalkan
     * (oleh admin, bot Telegram, maupun pelanggan) agar catatan pembayaran tidak menggantung.
     */
    public function cancelForReservation(Reservation $reservation, ?User $actor = null): void
    {
        $payment = $reservation->payment()->first();

        if ($payment === null || ! $payment->status->canTransitionTo(PaymentStatus::Canceled)) {
            return;
        }

        $payment->update([
            'status' => PaymentStatus::Canceled,
            'marked_by' => $actor?->id ?? $payment->marked_by,
            'marked_at' => now(),
        ]);
    }

    /** Catat uang dari reservasi yang batal: dikembalikan atau hangus. */
    public function settleRefund(Reservation $reservation, User $admin, RefundStatus $outcome): void
    {
        $payment = $reservation->payment;

        if ($reservation->status !== ReservationStatus::Canceled || (int) ($payment?->paid_amount ?? 0) <= 0) {
            throw ValidationException::withMessages([
                'refund_status' => 'Hanya untuk reservasi batal yang uangnya sudah diterima.',
            ]);
        }

        $payment->update(['refund_status' => $outcome, 'marked_by' => $admin->id, 'marked_at' => now()]);
    }

    /**
     * Pesan aman untuk tautan wa.me. Tidak menyertakan email atau nomor
     * telepon pelanggan; bukti transfer tetap dikirim pelanggan di chat.
     */
    public function whatsappMessage(Reservation $reservation): string
    {
        $reservation->loadMissing(['branch', 'customer', 'capacitySlot', 'items.menu', 'payment']);
        $payment = $reservation->payment;
        $total = $payment !== null ? (int) $payment->total_amount : $reservation->preorderTotal();
        $date = $reservation->reservation_date
            ? Carbon::parse($reservation->reservation_date)->translatedFormat('d F Y')
            : '-';
        $time = $reservation->capacitySlot
            ? substr((string) $reservation->capacitySlot->start_time, 0, 5).'–'.substr((string) $reservation->capacitySlot->end_time, 0, 5)
            : '-';

        $isOutletOnly = $payment?->status === PaymentStatus::NotRequired;

        $lines = [
            $isOutletOnly
                ? 'Halo admin '.($reservation->branch?->name ?? 'Nabe Coffee').', saya ingin mengonfirmasi reservasi (bayar di outlet).'
                : 'Halo admin '.($reservation->branch?->name ?? 'Nabe Coffee').', saya ingin menyelesaikan pembayaran reservasi.',
            'Kode reservasi: '.$reservation->reservation_code,
            'Nama: '.($reservation->contactName()),
            'Tanggal: '.$date,
            'Jam: '.$time,
            'Jumlah tamu: '.$reservation->guest_count.' orang',
            'Jenis penyelesaian: '.$this->settlementLabel($reservation),
        ];

        if ($reservation->items->isNotEmpty()) {
            $lines[] = 'Pre-order:';
            foreach ($reservation->orderLines() as $line) {
                $detail = $line['detail'] === null ? '' : ' ['.$line['detail'].']';
                $lines[] = '- '.$line['label'].$detail.' x'.$line['quantity'].' ('.$this->formatRupiah($line['subtotal']).')';
            }
        }

        if (! $isOutletOnly || $total > 0) {
            $lines[] = 'Total pre-order: '.$this->formatRupiah($total);
        }

        if ($payment !== null && ! $isOutletOnly && (int) ($payment->down_payment_amount ?? 0) > 0) {
            $lines[] = 'Acuan DP: '.$this->formatRupiah((int) $payment->down_payment_amount);
        }

        $lines[] = 'Status pembayaran saat ini: '.($payment?->status->label() ?? 'Menunggu konfirmasi');
        $lines[] = $isOutletOnly
            ? 'Pemesanan dan pembayaran akan dilakukan langsung di outlet. Mohon konfirmasi ketersediaan jadwal reservasi ini. Terima kasih.'
            : 'Saya akan mengirim bukti transfer melalui chat WhatsApp ini. Mohon verifikasi dan penandaan status pembayaran oleh admin. Terima kasih.';

        return implode("\n", $lines);
    }

    public function whatsappUrl(Reservation $reservation): ?string
    {
        $reservation->loadMissing('branch');
        $whatsapp = $reservation->branch?->admin_whatsapp;

        if (! is_string($whatsapp) || trim($whatsapp) === '') {
            return null;
        }

        $phone = WaMeLink::normalizePhone($whatsapp);

        if ($phone === '') {
            return null;
        }

        // rawurlencode menjaga format tautan tiket yang sudah dipakai sejak 5.1.
        return 'https://wa.me/'.$phone.'?text='.rawurlencode($this->whatsappMessage($reservation));
    }

    private function settlementLabel(Reservation $reservation): string
    {
        $payment = $reservation->payment;

        if ($payment?->status === PaymentStatus::NotRequired) {
            return 'Bayar di outlet';
        }

        if ($payment !== null && (int) $payment->total_amount > 0 && (int) ($payment->down_payment_amount ?? 0) >= (int) $payment->total_amount) {
            return 'Pelunasan penuh';
        }

        return 'DP / Uang Muka';
    }

    private function schemeFor(Reservation $reservation): string
    {
        return $reservation->preorderTotal() > 0 ? 'dp' : 'outlet';
    }

    private function formatRupiah(int $amount): string
    {
        return 'Rp'.number_format(max(0, $amount), 0, ',', '.');
    }
}
