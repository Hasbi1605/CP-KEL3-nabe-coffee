<?php

namespace App\Services\Reservation;

use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Notifications\ReservationPriorityDetector;
use App\Services\Payment\PaymentSettingsService;

/**
 * Aturan Hybrid Auto-Confirm reservasi (keputusan PM 25 Des 2026):
 * - Reservasi reguler (<= 9 orang, bukan acara/meeting room, bayar di outlet /
 *   tidak memerlukan verifikasi DP atau transfer via WhatsApp) langsung confirmed.
 * - Pre-order dengan skema Bayar di Outlet tetap auto-confirm bila dp_required nonaktif.
 * - Rombongan >= 10 orang, meeting room/acara, atau yang memerlukan verifikasi
 *   DP/transfer via WhatsApp tetap menunggu konfirmasi admin.
 */
class ReservationAutoConfirmPolicy
{
    public function __construct(private readonly PaymentSettingsService $paymentSettings) {}

    /**
     * @param  array<string, mixed>  $context
     */
    public function shouldAutoConfirmOnCreate(
        Reservation $reservation,
        string $paymentScheme,
        int $preorderTotal = 0,
        array $context = [],
        bool $circuitBreakerActive = false,
    ): bool {
        if ($circuitBreakerActive) {
            return false;
        }

        if (ReservationPriorityDetector::isHighPriority($reservation, $context)) {
            return false;
        }

        if ($paymentScheme !== 'outlet') {
            return false;
        }

        if ($preorderTotal > 0 && (bool) $this->paymentSettings->get('dp_required')) {
            return false;
        }

        return true;
    }

    public function shouldAutoConfirmOnCustomerReschedule(Reservation $reservation): bool
    {
        $reservation->loadMissing('payment');

        if (ReservationPriorityDetector::isHighPriority($reservation)) {
            return false;
        }

        if ($reservation->payment !== null) {
            $status = $reservation->payment->status;
            $allowedPayment = in_array($status, [PaymentStatus::NotRequired, PaymentStatus::PaidInFull], true)
                || ($status === PaymentStatus::DownPaymentReceived && $reservation->status === ReservationStatus::Confirmed);

            if (! $allowedPayment) {
                return false;
            }
        }

        return true;
    }
}
