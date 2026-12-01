<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Customer;
use App\Models\Reservation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReservationRevisionTest extends TestCase
{
    use RefreshDatabase;

    private function createBranch(): Branch
    {
        return Branch::create([
            'name' => 'Nabe Coffee Kusumanegara',
            'address' => 'Jl. Kusumanegara No.11, Yogyakarta',
            'opens_at' => '07:00:00',
            'closes_at' => '23:59:59',
            'admin_whatsapp' => '081234567890',
        ]);
    }

    public function test_store_persists_customer_and_pending_reservation_to_database(): void
    {
        $branch = $this->createBranch();
        $date = now()->addDay()->toDateString();

        $slot = CapacitySlot::create([
            'branch_id' => $branch->id,
            'date' => $date,
            'start_time' => '11:00:00',
            'end_time' => '13:00:00',
            'max_quota' => 25,
            'estimated_walk_in' => 2,
        ]);

        $response = $this->post(route('reservation.store'), [
            'branch_id' => $branch->id,
            'reservation_date' => $date,
            'reservation_time' => '11:00',
            'guests' => 12,
            'preorder_pathway' => 'preorder',
            'event_purpose' => 'Meeting komunitas',
            'facilities' => ['Terminal charger', 'Meeting room'],
            'notes' => 'Mohon dekat colokan.',
            'customer_name' => 'Ariq Fairuza',
            'customer_phone' => '081234567890',
            'customer_email' => 'ariq@example.com',
            'payment_scheme' => 'dp',
        ]);

        $response->assertRedirect(route('reservation.create', ['step' => 6]));
        $response->assertSessionHas('reservation_ticket');

        $this->assertDatabaseHas('customers', [
            'name' => 'Ariq Fairuza',
            'phone' => '081234567890',
            'email' => 'ariq@example.com',
        ]);

        $this->assertDatabaseHas('reservations', [
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'guest_count' => 12,
            'status' => ReservationStatus::PENDING->value,
            'is_large_group' => true,
        ]);

        $reservation = Reservation::query()->firstOrFail();
        $ticket = session('reservation_ticket');

        $this->assertSame($reservation->reservation_code, $ticket['code']);
        $this->assertStringStartsWith('NABE-', $ticket['code']);
        $this->assertSame('pending', $ticket['status']);
    }

    public function test_slots_endpoint_remaining_quota_subtracts_booked_guests(): void
    {
        $branch = $this->createBranch();
        $date = now()->addDay()->toDateString();

        $slot = CapacitySlot::create([
            'branch_id' => $branch->id,
            'date' => $date,
            'start_time' => '09:00:00',
            'end_time' => '11:00:00',
            'max_quota' => 20,
            'estimated_walk_in' => 4,
        ]);

        $this->book($slot, 6, ReservationStatus::PENDING);
        $this->book($slot, 4, ReservationStatus::CONFIRMED);
        $this->book($slot, 5, ReservationStatus::CANCELLED);

        $response = $this->getJson(route('reservation.slots', [
            'branch_id' => $branch->id,
            'date' => $date,
            'guests' => 2,
            'selected_time' => '09:00',
        ]));

        // 20 - (6 pending + 4 confirmed) - 4 walk-in = 6. Reservasi cancelled tidak dihitung.
        $response->assertOk()
            ->assertJsonFragment([
                'time' => '09:00',
                'remaining' => 6,
                'is_available' => true,
            ]);
    }

    public function test_slots_endpoint_returns_alternatives_when_selected_slot_is_full(): void
    {
        $branch = $this->createBranch();
        $date = now()->addDay()->toDateString();

        CapacitySlot::create([
            'branch_id' => $branch->id,
            'date' => $date,
            'start_time' => '19:00:00',
            'end_time' => '21:00:00',
            'max_quota' => 4,
            'estimated_walk_in' => 4,
        ]);

        CapacitySlot::create([
            'branch_id' => $branch->id,
            'date' => $date,
            'start_time' => '20:00:00',
            'end_time' => '22:00:00',
            'max_quota' => 10,
            'estimated_walk_in' => 0,
        ]);

        $response = $this->getJson(route('reservation.slots', [
            'branch_id' => $branch->id,
            'date' => $date,
            'guests' => 2,
            'selected_time' => '19:00',
        ]));

        $response->assertOk()
            ->assertJsonPath('is_full', true)
            ->assertJsonFragment([
                'time' => '20:00',
                'remaining' => 10,
                'branch_name' => 'Nabe Coffee Kusumanegara',
            ]);
    }

    private function book(CapacitySlot $slot, int $guestCount, ReservationStatus $status): Reservation
    {
        return Reservation::factory()->create([
            'customer_id' => Customer::factory(),
            'branch_id' => $slot->branch_id,
            'capacity_slot_id' => $slot->id,
            'reservation_date' => $slot->date,
            'guest_count' => $guestCount,
            'status' => $status,
        ]);
    }
}
