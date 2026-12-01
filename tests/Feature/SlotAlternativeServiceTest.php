<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Customer;
use App\Models\Reservation;
use App\Services\SlotAlternativeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SlotAlternativeServiceTest extends TestCase
{
    use RefreshDatabase;

    private string $date = '2026-12-10';

    private function branch(string $name): Branch
    {
        return Branch::factory()->create(['name' => $name]);
    }

    private function slot(
        Branch $branch,
        string $startTime,
        int $maxQuota = 20,
        int $walkIn = 0,
    ): CapacitySlot {
        return CapacitySlot::factory()->create([
            'branch_id' => $branch->id,
            'date' => $this->date,
            'start_time' => $startTime,
            'end_time' => '23:00:00',
            'max_quota' => $maxQuota,
            'estimated_walk_in' => $walkIn,
        ]);
    }

    private function book(CapacitySlot $slot, int $guests, ReservationStatus $status): void
    {
        Reservation::factory()->forStatus($status)->create([
            'customer_id' => Customer::factory()->create()->id,
            'branch_id' => $slot->branch_id,
            'capacity_slot_id' => $slot->id,
            'reservation_date' => $this->date,
            'guest_count' => $guests,
        ]);
    }

    public function test_alternatives_are_ordered_nearest_same_branch_other_branch_then_quietest(): void
    {
        $kusuma = $this->branch('Nabe Coffee Kusumanegara');
        $demangan = $this->branch('Nabe Coffee Demangan');
        $soragan = $this->branch('Nabe Coffee Soragan');

        $requested = $this->slot($kusuma, '19:00:00', 10);
        $this->book($requested, 10, ReservationStatus::Confirmed);

        $nearSameBranch = $this->slot($kusuma, '20:00:00', 20, 5);
        $otherBranchSameTime = $this->slot($demangan, '19:00:00', 20, 2);
        $quietSlot = $this->slot($soragan, '09:00:00', 40, 0);
        $this->book($quietSlot, 2, ReservationStatus::Confirmed);

        $result = app(SlotAlternativeService::class)
            ->alternativesForFullSlot($requested, 4);

        $this->assertNull($result['message']);
        $this->assertCount(3, $result['alternatives']);
        $this->assertSame(
            ['nearest_same_branch', 'nearest_other_branch', 'quietest_time'],
            array_column($result['alternatives'], 'type')
        );
        $this->assertSame($nearSameBranch->id, $result['alternatives'][0]['slot_id']);
        $this->assertSame($otherBranchSameTime->id, $result['alternatives'][1]['slot_id']);
        $this->assertSame($quietSlot->id, $result['alternatives'][2]['slot_id']);
        $this->assertSame(15, $result['alternatives'][0]['remaining_quota']);
    }

    public function test_full_or_insufficient_slots_are_never_offered(): void
    {
        $branch = $this->branch('Nabe Coffee Kusumanegara');
        $other = $this->branch('Nabe Coffee Demangan');

        $requested = $this->slot($branch, '19:00:00', 5);
        $this->book($requested, 5, ReservationStatus::Pending);

        $insufficient = $this->slot($branch, '20:00:00', 6, 4);
        $available = $this->slot($other, '19:00:00', 10, 0);

        $result = app(SlotAlternativeService::class)
            ->alternativesForFullSlot($requested, 4);

        $offeredIds = array_column($result['alternatives'], 'slot_id');
        $this->assertNotContains($insufficient->id, $offeredIds);
        $this->assertContains($available->id, $offeredIds);
        $this->assertCount(1, $result['alternatives']);
    }

    public function test_no_alternative_returns_clear_message(): void
    {
        $branch = $this->branch('Nabe Coffee Kusumanegara');
        $requested = $this->slot($branch, '19:00:00', 3);
        $this->book($requested, 3, ReservationStatus::Confirmed);

        $otherFull = $this->slot($branch, '20:00:00', 2);
        $this->book($otherFull, 2, ReservationStatus::Confirmed);

        $result = app(SlotAlternativeService::class)
            ->alternativesForFullSlot($requested, 2);

        $this->assertSame([], $result['alternatives']);
        $this->assertStringContainsString('Belum ada alternatif', $result['message']);
    }

    public function test_requested_slot_is_not_offered_back_as_alternative(): void
    {
        $branch = $this->branch('Nabe Coffee Kusumanegara');
        $requested = $this->slot($branch, '19:00:00', 20);
        $near = $this->slot($branch, '20:00:00', 20);

        $result = app(SlotAlternativeService::class)
            ->alternativesForFullSlot($requested, 2);

        $this->assertNotContains($requested->id, array_column($result['alternatives'], 'slot_id'));
        $this->assertContains($near->id, array_column($result['alternatives'], 'slot_id'));
    }

    public function test_canceled_reservations_do_not_block_alternatives(): void
    {
        $branch = $this->branch('Nabe Coffee Kusumanegara');
        $requested = $this->slot($branch, '19:00:00', 5);
        $this->book($requested, 5, ReservationStatus::Confirmed);

        $alternative = $this->slot($branch, '20:00:00', 5);
        $this->book($alternative, 5, ReservationStatus::Canceled);

        $result = app(SlotAlternativeService::class)
            ->alternativesForFullSlot($requested, 3);

        $this->assertContains($alternative->id, array_column($result['alternatives'], 'slot_id'));
    }
}
