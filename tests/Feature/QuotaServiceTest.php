<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Customer;
use App\Models\Reservation;
use App\Services\QuotaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuotaServiceTest extends TestCase
{
    use RefreshDatabase;

    private function makeSlot(int $maxQuota = 20, int $walkIn = 2): CapacitySlot
    {
        return CapacitySlot::factory()->create([
            'branch_id' => Branch::factory()->create()->id,
            'max_quota' => $maxQuota,
            'estimated_walk_in' => $walkIn,
        ]);
    }

    private function book(CapacitySlot $slot, int $guests, string $status): Reservation
    {
        return Reservation::factory()->create([
            'customer_id' => Customer::factory()->create()->id,
            'branch_id' => $slot->branch_id,
            'capacity_slot_id' => $slot->id,
            'reservation_date' => $slot->date,
            'guest_count' => $guests,
            'status' => $status,
        ]);
    }

    public function test_slot_tersedia_saat_masih_ada_sisa_kuota(): void
    {
        $slot = $this->makeSlot(20, 2); // sisa awal: 20 - 0 - 2 = 18
        $result = (new QuotaService)->checkAvailability($slot);

        $this->assertTrue($result['is_available']);
        $this->assertEquals(18, $result['remaining_quota']);
    }

    public function test_slot_penuh_saat_kuota_habis(): void
    {
        $slot = $this->makeSlot(10, 0);
        $this->book($slot, 6, 'confirmed');
        $this->book($slot, 4, 'pending'); // total booked 10 = kuota

        $result = (new QuotaService)->checkAvailability($slot);

        $this->assertFalse($result['is_available']);
        $this->assertEquals(0, $result['remaining_quota']);
    }

    public function test_sisa_kuota_tidak_pernah_negatif(): void
    {
        $slot = $this->makeSlot(5, 2);
        $this->book($slot, 10, 'confirmed'); // booked melebihi kuota

        $result = (new QuotaService)->checkAvailability($slot);

        $this->assertEquals(0, $result['remaining_quota']);
        $this->assertFalse($result['is_available']);
    }

    public function test_status_rescheduled_tetap_mengurangi_kuota_slot_tujuan(): void
    {
        $slot = $this->makeSlot(10, 0);
        $this->book($slot, 7, 'rescheduled'); // pindah ke slot ini, menunggu konfirmasi jadwal baru
        $this->book($slot, 1, 'confirmed');

        $result = (new QuotaService)->checkAvailability($slot);

        $this->assertEquals(2, $result['remaining_quota']);
    }

    public function test_status_completed_tidak_mengurangi_kuota(): void
    {
        $slot = $this->makeSlot(10, 0);
        $this->book($slot, 10, 'completed'); // kunjungan selesai = kursi bebas

        $result = (new QuotaService)->checkAvailability($slot);

        $this->assertEquals(10, $result['remaining_quota']);
        $this->assertTrue($result['is_available']);
    }

    public function test_status_dibatalkan_tidak_mengurangi_kuota(): void
    {
        $slot = $this->makeSlot(10, 0);
        $this->book($slot, 8, 'canceled'); // batal = kursi balik
        $this->book($slot, 2, 'confirmed');

        $result = (new QuotaService)->checkAvailability($slot);

        $this->assertEquals(8, $result['remaining_quota']);
    }

    public function test_kuota_terisolasi_per_cabang(): void
    {
        $slotA = $this->makeSlot(10, 0);
        $slotB = $this->makeSlot(10, 0); // cabang lain, tanggal/jam boleh sama
        $this->book($slotA, 10, 'confirmed'); // cabang A penuh

        $resultB = (new QuotaService)->checkAvailability($slotB);

        $this->assertTrue($resultB['is_available']);
        $this->assertEquals(10, $resultB['remaining_quota']);
    }
}
