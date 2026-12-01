<?php

namespace Database\Seeders;

use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Customer;
use App\Models\Reservation;
use Illuminate\Database\Seeder;

class ReservationSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * Data contoh lintas cabang, tanggal, dan status, memakai slot
     * nyata dari CapacitySlotSeeder (skema 4.1): tanggal reservasi
     * selalu sama dengan tanggal slot-nya. Satu rombongan besar
     * (12 tamu) per cabang supaya penanda prioritas terlihat, dan
     * tepat satu reservasi confirmed untuk besok per cabang (dipakai
     * uji pengingat H-1 di 7.3). Kode reservasi dibuat otomatis model
     * (NABE-YYYYMMDD-XXXX). Seeder ini tidak membuat slot baru —
     * CapacitySlotSeeder hanya menyediakan slot +1..+7 hari, jadi
     * tidak ada data contoh untuk hari ini.
     */
    public function run(): void
    {
        foreach (Branch::all() as $branch) {
            $plusOne = now()->addDay()->format('Y-m-d');
            $plusTwo = now()->addDays(2)->format('Y-m-d');
            $plusThree = now()->addDays(3)->format('Y-m-d');

            $slotPlusOne = $this->slotFor($branch, $plusOne);
            $slotPlusTwo = $this->slotFor($branch, $plusTwo);
            $slotPlusThree = $this->slotFor($branch, $plusThree);

            if ($slotPlusOne !== null) {
                $this->createReservation($branch, $slotPlusOne, $plusOne, 'Andi Pratama', '082276279382', 4, ReservationStatus::Pending);
                $this->createReservation($branch, $slotPlusOne, $plusOne, 'Citra Lestari', '082276279383', 3, ReservationStatus::Confirmed);
            }

            if ($slotPlusTwo !== null) {
                $this->createReservation($branch, $slotPlusTwo, $plusTwo, 'Budi Santoso', '084414544816', 2, ReservationStatus::Confirmed);
                $this->createReservation($branch, $slotPlusTwo, $plusTwo, 'Keluarga Wijaya', '084239386874', 12, ReservationStatus::Confirmed, 'Rombongan keluarga, minta meja besar.');
            }

            if ($slotPlusThree !== null) {
                $this->createReservation($branch, $slotPlusThree, $plusThree, 'Eko Purnomo', '081234567890', 2, ReservationStatus::Completed);
                $this->createReservation($branch, $slotPlusThree, $plusThree, 'Dewi Anggraini', '081298765432', 5, ReservationStatus::Canceled);
            }
        }
    }

    private function slotFor(Branch $branch, string $date): ?CapacitySlot
    {
        return CapacitySlot::where('branch_id', $branch->id)
            ->whereDate('date', $date)
            ->where('start_time', '09:00:00')
            ->first();
    }

    private function createReservation(Branch $branch, CapacitySlot $slot, string $date, string $name, string $phone, int $guests, ReservationStatus $status, ?string $notes = null): void
    {
        $customer = Customer::factory()->create([
            'name' => $name,
            'phone' => $phone,
        ]);

        // Pakai create() langsung (bukan factory) dan isi kode +
        // penanda rombongan secara eksplisit: DatabaseSeeder memakai
        // WithoutModelEvents sehingga hook creating model tidak jalan
        // saat seed (kode tidak akan terisi otomatis di sini).
        Reservation::create([
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'reservation_code' => Reservation::generateCode($date),
            'is_large_group' => $guests >= 10,
            'reservation_date' => $date,
            'guest_count' => $guests,
            'status' => $status,
            'notes' => $notes,
        ]);
    }
}
