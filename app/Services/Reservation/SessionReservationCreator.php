<?php

namespace App\Services\Reservation;

use App\Models\Branch;
use App\Services\Reservation\Contracts\ReservationCreatorInterface;
use Illuminate\Support\Str;

class SessionReservationCreator implements ReservationCreatorInterface
{
    public function createPending(array $data): array
    {
        $branch = Branch::query()->find($data['branch_id']);
        $code = 'NB-'.now()->format('ymd').'-'.Str::upper(Str::random(4));

        $ticket = [
            'code' => $code,
            'status' => 'pending',
            'status_label' => 'Pending',
            'branch_id' => (int) $data['branch_id'],
            'branch_name' => $branch?->name ?? 'Nabe Coffee',
            'branch_address' => $branch?->address ?? '',
            'branch_whatsapp' => $branch?->admin_whatsapp,
            'reservation_date' => $data['reservation_date'],
            'reservation_time' => $data['reservation_time'],
            'reservation_time_label' => str_replace(':', '.', $data['reservation_time']),
            'guests' => (int) $data['guests'],
            'is_large_group' => (int) $data['guests'] >= 10,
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
            'created_at' => now()->toIso8601String(),
        ];

        session(['reservation_ticket' => $ticket]);

        return $ticket;
    }
}
