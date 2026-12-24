<?php

namespace App\Services\Inquiry;

use App\Enums\InquiryStatus;
use App\Enums\InquiryType;
use App\Enums\ReservationStatus;
use App\Models\CapacitySlot;
use App\Models\Customer;
use App\Models\Inquiry;
use App\Models\Reservation;
use App\Services\Payment\PaymentService;
use App\Services\QuotaService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Memesankan tempat untuk proposal acara yang disetujui supaya kuotanya ikut terpotong. */
class EventBookingService
{
    public function __construct(private readonly QuotaService $quota, private readonly PaymentService $payments) {}

    public function canBook(Inquiry $inquiry): bool
    {
        return $inquiry->type === InquiryType::Proposal
            && $inquiry->status === InquiryStatus::Approved
            && $inquiry->branch_id !== null
            && $inquiry->event_date?->gte(today()) === true;
    }

    /**
     * Sesi di tanggal acara yang belum dipesan untuk proposal ini.
     *
     * @return Collection<int, array{slot: CapacitySlot, seats: int, remaining: int}>
     */
    public function sessions(Inquiry $inquiry): Collection
    {
        $slots = CapacitySlot::query()
            ->where('branch_id', $inquiry->branch_id)
            ->whereDate('date', $inquiry->event_date)
            ->whereNotIn('id', $inquiry->activeReservations()->pluck('capacity_slot_id'))
            ->orderBy('start_time')->get();
        $availability = $this->quota->checkAvailabilityBatch($slots);

        return $slots->map(fn (CapacitySlot $slot): array => [
            'slot' => $slot,
            'remaining' => $remaining = (int) $availability[$slot->id]['remaining_quota'],
            'seats' => $this->seats($inquiry, $remaining),
        ]);
    }

    /** @param  list<int>  $slotIds */
    public function book(Inquiry $inquiry, array $slotIds): int
    {
        return DB::transaction(function () use ($inquiry, $slotIds): int {
            $inquiry = Inquiry::query()->lockForUpdate()->findOrFail($inquiry->id);
            $slots = CapacitySlot::query()
                ->where('branch_id', $inquiry->branch_id)
                ->whereDate('date', $inquiry->event_date)
                ->whereKey($slotIds)
                ->orderBy('id')->lockForUpdate()->get();

            if (! $this->canBook($inquiry)
                || $slots->count() !== count($slotIds)
                || $inquiry->activeReservations()->whereIn('capacity_slot_id', $slotIds)->exists()) {
                throw ValidationException::withMessages(['slots' => 'Data proposal atau sesinya baru saja berubah. Muat ulang lalu pilih lagi.']);
            }

            $customer = Customer::forPhone($inquiry->whatsapp, $inquiry->name, $inquiry->email);

            foreach ($slots as $slot) {
                $seats = $this->seats($inquiry, (int) $this->quota->checkAvailability($slot)['remaining_quota']);

                if ($seats < 1) {
                    throw ValidationException::withMessages(['slots' => 'Sesi '.substr((string) $slot->start_time, 0, 5).' sudah penuh.']);
                }

                $reservation = Reservation::create([
                    'inquiry_id' => $inquiry->id,
                    'customer_id' => $customer->id,
                    'branch_id' => $inquiry->branch_id,
                    'capacity_slot_id' => $slot->id,
                    'reservation_date' => $inquiry->event_date->toDateString(),
                    'guest_count' => $seats,
                    'status' => ReservationStatus::Confirmed,
                    'event_purpose' => $inquiry->event_name,
                    'facilities' => $inquiry->facilities,
                    'notes' => $seats < $inquiry->guests ? 'Acara '.$inquiry->guests.' orang, memakai semua sisa kuota sesi ini.' : null,
                    'contact_name' => $inquiry->name,
                    'contact_email' => $inquiry->email,
                ]);
                $this->payments->createForReservation($reservation, 'outlet', 0);
            }

            return $slots->count();
        });
    }

    /** Acara yang lebih besar dari sisa kuota memakai semua kursi yang tersisa. */
    private function seats(Inquiry $inquiry, int $remaining): int
    {
        return min($remaining, max(1, (int) $inquiry->guests));
    }
}
