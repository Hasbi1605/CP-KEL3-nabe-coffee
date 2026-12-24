<?php

namespace App\Services\Reservation;

use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Customer;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Notifications\BranchNotificationDispatcher;
use App\Services\Payment\PaymentService;
use App\Services\QuotaService;
use App\Services\Reservation\Contracts\ReservationCreatorInterface;
use App\Services\WhatsApp\WaMeLink;
use Carbon\Carbon;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class DatabaseReservationCreator implements ReservationCreatorInterface
{
    public function __construct(
        private readonly QuotaService $quotaService,
        private readonly PreorderService $preorderService,
        private readonly PaymentService $paymentService,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function createPending(array $data): array
    {
        $branch = Branch::query()->find($data['branch_id']);

        $visit = Carbon::parse($data['reservation_date'].' '.$this->normalizeStartTime((string) $data['reservation_time']));
        $preorder = $data['preorder_pathway'] === 'preorder'
            ? $this->preorderService->resolveAndValidateItems((int) $data['branch_id'], (array) ($data['preorder_items'] ?? []), $visit)
            : ['items' => [], 'total' => 0];

        if ($data['preorder_pathway'] === 'outlet') {
            $data['payment_scheme'] = 'outlet';
        }

        $eventPurpose = isset($data['event_purpose']) && trim((string) $data['event_purpose']) !== ''
            ? trim((string) $data['event_purpose'])
            : null;
        $facilities = array_values(array_filter(
            (array) ($data['facilities'] ?? []),
            fn ($item): bool => is_string($item) && trim($item) !== ''
        ));
        $notes = isset($data['notes']) && trim((string) $data['notes']) !== ''
            ? trim((string) $data['notes'])
            : null;

        $reservation = DB::transaction(function () use ($data, $preorder, $eventPurpose, $facilities, $notes): Reservation {
            // Kunci baris slot selama pengecekan & penyimpanan untuk mencegah
            // TOCTOU double-booking saat dua pelanggan memesan bersamaan.
            $slot = CapacitySlot::query()
                ->where('branch_id', (int) $data['branch_id'])
                ->whereDate('date', (string) $data['reservation_date'])
                ->where('start_time', $this->normalizeStartTime((string) $data['reservation_time']))
                ->lockForUpdate()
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

            // Reservasi, item pre-order, dan catatan status pembayaran dibuat
            // atomik. Pencocokan lintas format (08.. / 628.. / +628..) mencegah
            // duplikasi baris Customer sambil mempertahankan format lokal bersih.
            $rawPhone = (string) $data['customer_phone'];
            $normalizedPhone = WaMeLink::normalizePhone($rawPhone);
            $localPhone = str_starts_with($normalizedPhone, '62')
                ? '0'.substr($normalizedPhone, 2)
                : $rawPhone;
            $phoneCandidates = array_values(array_unique(array_filter([
                $rawPhone,
                $normalizedPhone,
                $localPhone,
                $normalizedPhone !== '' ? '+'.$normalizedPhone : null,
            ])));

            $customer = Customer::query()
                ->whereIn('phone', $phoneCandidates)
                ->first();

            if ($customer === null) {
                $customer = Customer::create([
                    'phone' => $localPhone !== '' ? $localPhone : $rawPhone,
                    'name' => $data['customer_name'],
                    'email' => $data['customer_email'],
                ]);
            }

            $alreadyBooked = Reservation::query()
                ->where('customer_id', $customer->id)
                ->where('capacity_slot_id', $slot->id)
                ->whereNotIn('status', [ReservationStatus::Canceled, ReservationStatus::Completed])
                ->exists();

            if ($alreadyBooked) {
                throw ValidationException::withMessages([
                    'customer_phone' => 'Nomor ini sudah punya reservasi di jam yang sama. Buka Cek Status untuk melihat atau mengubahnya.',
                ]);
            }

            $reservation = Reservation::create([
                'customer_id' => $customer->id,
                'branch_id' => (int) $data['branch_id'],
                'capacity_slot_id' => $slot->id,
                'reservation_date' => $data['reservation_date'],
                'guest_count' => (int) $data['guests'],
                'status' => ReservationStatus::Pending,
                'event_purpose' => $eventPurpose,
                'facilities' => $facilities !== [] ? $facilities : null,
                'notes' => $notes,
                'contact_name' => $data['customer_name'],
                'contact_email' => $data['customer_email'],
            ]);

            foreach ($preorder['items'] as $item) {
                ReservationItem::create(['reservation_id' => $reservation->id, ...Arr::except($item, ['name', 'label', 'image'])]);
            }

            $this->paymentService->createForReservation(
                $reservation,
                $data['payment_scheme'],
                (int) $preorder['total'],
            );

            return $reservation;
        });

        $reservation->loadMissing(['branch', 'customer', 'capacitySlot', 'items.menu', 'payment']);
        $payment = $reservation->payment;
        $orderLines = $reservation->orderLines();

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
                ? 'Pre-Order Menu'
                : 'Order Langsung di Outlet',
            'preorder_items' => $orderLines,
            'preorder_item_count' => array_sum(array_column($orderLines, 'quantity')),
            'preorder_total' => $preorder['total'],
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
            'payment_status' => $payment?->status->value,
            'payment_status_label' => $payment?->status->label() ?? 'Menunggu konfirmasi',
            'payment_total' => (int) ($payment?->total_amount ?? $preorder['total']),
            'down_payment_amount' => $payment?->down_payment_amount !== null ? (int) $payment->down_payment_amount : null,
            'whatsapp_url' => $this->paymentService->whatsappUrl($reservation),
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
