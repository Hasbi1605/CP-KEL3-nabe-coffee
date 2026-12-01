<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case AwaitingConfirmation = 'awaiting_confirmation';
    case DownPaymentReceived = 'down_payment_received';
    case PaidInFull = 'paid_in_full';
    case Canceled = 'canceled';
    case NotRequired = 'not_required';

    public function label(): string
    {
        return match ($this) {
            self::AwaitingConfirmation => 'Menunggu konfirmasi',
            self::DownPaymentReceived => 'DP diterima',
            self::PaidInFull => 'Lunas',
            self::Canceled => 'Dibatalkan',
            self::NotRequired => 'Bayar di outlet',
        };
    }

    /**
     * Transisi penandaan manual yang diizinkan. Status lunas dan
     * dibatalkan bersifat terminal agar catatan tidak berubah diam-diam.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::AwaitingConfirmation => [self::DownPaymentReceived, self::PaidInFull, self::Canceled, self::NotRequired],
            self::NotRequired => [self::AwaitingConfirmation, self::DownPaymentReceived, self::PaidInFull, self::Canceled],
            self::DownPaymentReceived => [self::PaidInFull, self::Canceled],
            self::PaidInFull, self::Canceled => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }
}
