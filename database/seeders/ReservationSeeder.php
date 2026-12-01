<?php

namespace Database\Seeders;

use App\Models\CapacitySlot;
use App\Models\Customer;
use App\Models\Reservation;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class ReservationSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $customers = Customer::factory()->count(5)->create();

        // Ambil 1 slot yang sudah ada dari CapacitySlotSeeder
        $slot = CapacitySlot::first();

        if ($slot === null) {
            return; // tidak ada slot — seeder slot harus jalan dulu
        }

        // 2 reservasi di slot yang sama: 1 confirmed (4 tamu), 1 pending (2 tamu)
        Reservation::create([
            'customer_id' => $customers[0]->id,
            'branch_id' => $slot->branch_id,
            'capacity_slot_id' => $slot->id,
            'reservation_code' => 'NABE-'.Carbon::parse($slot->date)->format('Ymd').'-0001',
            'guest_count' => 4,
            'status' => 'confirmed',
            'reservation_date' => $slot->date,
        ]);

        Reservation::create([
            'customer_id' => $customers[1]->id,
            'branch_id' => $slot->branch_id,
            'capacity_slot_id' => $slot->id,
            'reservation_code' => 'NABE-'.Carbon::parse($slot->date)->format('Ymd').'-0002',
            'guest_count' => 2,
            'status' => 'pending',
            'reservation_date' => $slot->date,
        ]);

        // 1 reservasi rombongan (>= 10 tamu) — is_large_group jadi true otomatis
        Reservation::create([
            'customer_id' => $customers[2]->id,
            'branch_id' => $slot->branch_id,
            'capacity_slot_id' => $slot->id,
            'reservation_code' => 'NABE-'.Carbon::parse($slot->date)->format('Ymd').'-0003',
            'guest_count' => 12,
            'status' => 'confirmed',
            'reservation_date' => $slot->date,
            'notes' => 'Rombongan acara keluarga',
        ]);
    }
}
