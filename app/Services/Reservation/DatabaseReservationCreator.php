<?php

namespace App\Services\Reservation;

use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Customer;
use App\Models\Reservation;
use App\Notifications\BranchNotificationDispatcher;
use App\Services\QuotaService;
use App\Services\Reservation\Contracts\ReservationCreatorInterface;
use Illuminate\Validation\ValidationException;
use Throwable;

class DatabaseReservationCreator implements ReservationCreatorInterface
{
    public function __construct(
        private readonly QuotaService $quotaService,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function createPending(array $data): array
    {
        $branch = Branch::query()->find($data['branch_id']);

        $slot = CapacitySlot::query()
            ->where('branch_id', (int) $data['branch_id'])
            ->whereDate('date', (string) $data['reservation_date'])
            ->where('start_time', $this->normalizeStartTime((string) $data['reservation_time']))
            ->first();

        if ($slot === null) {
            throw ValidationException::withMessages([
                'reservation_time' => 'Slot jam yang dipilih sudah penuh atau sisa kuota tidak mencukupi untuk jumlah tamu. Silakan pilih jam atau cabang lain.',
            ]);
        }

        $remaining = (int) $this->quotaService->checkAvailability($slot)['remaining_quota'];

        if ($remaining < (int) $data['guests']) {
            throw ValidationException::withMessages([
                'reservation_time' => 'Slot jam yang dipilih sudah penuh atau sisa kuota tidak mencukupi untuk jumlah tamu. Silakan pilih jam atau cabang lain.',
            ]);
        }

        $customer = Customer::query()->firstOrCreate(
            ['phone' => $data['customer_phone']],
            [
                'name' => $data['customer_name'],
                'email' => $data['customer_email'],
            ]
        );

        $reservation = Reservation::create([
            'customer_id' => $customer->id,
            'branch_id' => (int) $data['branch_id'],
            'capacity_slot_id' => $slot->id,
            'reservation_date' => $data['reservation_date'],
            'guest_count' => (int) $data['guests'],
            'status' => ReservationStatus::Pending,
        ]);

        try {
            app(BranchNotificationDispatcher::class)->dispatchNewReservation($reservation, [
                'event_purpose' => $data['event_purpose'] ?? null,
                'facilities' => array_values($data['facilities'] ?? []),
                'notes' => $data['notes'] ?? null,
            ]);
        } catch (Throwable $e) {
            report($e);
        }

        $ticket = [
            'code' => $reservation->reservation_code,
            'reservation_id' => $reservation->id,
            'status' => 'pending',
            'status_label' => 'Pending',
            'branch_id' => (int) $data['branch_id'],
            'branch_name' => $branch?->name ?? 'Nabe Coffee',
            'branch_address' => $branch?->address ?? '',
            'branch_whatsapp' => $branch?->admin_whatsapp,
            'reservation_date' => $data['reservation_date'],
            'reservation_time' => $data['reservation_time'],
            'reservation_time_label' => str_replace(':', '.', (string) $data['reservation_time']),
            'guests' => (int) $data['guests'],
            'is_large_group' => (bool) $reservation->is_large_group,
            'preorder_pathway' => $data['preorder_pathway'],
            'preorder_pathway_label' => $data['preorder_pathway'] === 'preorder'
                ? 'Pre-Order Menu (5.1)'
                : 'Order Langsung di Outlet',
            'event_purpose' => $data['event_purpose'] ?? null,
            'facilities' => array_values($data['facilities'] ?? []),
            'notes' => $data['notes'] ?? null,
            'customer_name' => $data['customer_name'],
            'customer_phone' => $data['customer_phone'],
            'customer_email' => $data['customer_email'],
            'payment_scheme' => $data['payment_scheme'],
            'payment_scheme_label' => match ($data['payment_scheme']) {
                'dp' => 'DP / Uang Muka',
                'full' => 'Pelunasan Penuh',
                default => 'Bayar di Outlet',
            },
            'created_at' => $reservation->created_at?->toIso8601String() ?? now()->toIso8601String(),
        ];

        session(['reservation_ticket' => $ticket]);

        return $ticket;
    }

    private function normalizeStartTime(string $time): string
    {
        $clean = str_replace('.', ':', trim($time));

        if (preg_match('/^(\d{2}:\d{2})$/', $clean)) {
            return $clean.':00';
        }

        return $clean;
    }
}
