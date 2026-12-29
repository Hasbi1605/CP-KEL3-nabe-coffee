<?php

namespace App\Jobs;

use App\Models\NotificationLog;
use App\Notifications\EmailViewDataBuilder;
use App\Services\Reservation\BookingCircuitBreaker;
use App\Services\Security\EmailBudgetService;
use Throwable;

class SendBranchEmailNotification extends SendBranchNotificationJob
{
    private ?string $reservedCircuitSlotKey = null;

    protected function blocker(NotificationLog $log): ?string
    {
        $base = parent::blocker($log);
        if ($base !== null) {
            return $base;
        }

        $reservation = $log->reservation;
        $decoded = is_string($log->payload) ? json_decode($log->payload, true) : null;
        $context = is_array($decoded['context'] ?? null) ? $decoded['context'] : [];

        $circuitActive = (bool) ($context['circuit_breaker_active'] ?? false);
        $circuitScope = is_string($context['circuit_scope'] ?? null) ? $context['circuit_scope'] : null;

        if (! $circuitActive && $reservation !== null) {
            $activeScope = app(BookingCircuitBreaker::class)->activeAlertScope(
                $this->branchId,
                $reservation->reservation_date?->toDateString() ?? today()->toDateString(),
            );
            if ($activeScope !== null) {
                $circuitActive = true;
                $circuitScope = $activeScope['scope'];
            }
        }

        $check = app(EmailBudgetService::class)->checkInternalBranchEmail(
            (string) $log->kind,
            $this->branchId,
            $circuitActive,
            $circuitScope,
        );

        if (! $check['allowed']) {
            return $check['reason'] ?? 'Jatah email internal tercapai.';
        }

        $this->reservedCircuitSlotKey = $check['circuit_slot_key'];

        return null;
    }

    protected function deliver(NotificationLog $log): ?array
    {
        try {
            $reservation = $log->reservation;
            if ($reservation !== null) {
                $decoded = is_string($log->payload) ? json_decode($log->payload, true) : null;
                $context = is_array($decoded['context'] ?? null) ? $decoded['context'] : [];
                $viewData = EmailViewDataBuilder::forAdminReservation($reservation, $log->kind, $context);

                return $this->sendEmail($log, 'emails.admin-notification', $viewData);
            }

            return $this->sendEmail($log);
        } catch (Throwable $e) {
            app(EmailBudgetService::class)->releaseSlot($this->reservedCircuitSlotKey);
            $this->reservedCircuitSlotKey = null;

            throw $e;
        }
    }
}
