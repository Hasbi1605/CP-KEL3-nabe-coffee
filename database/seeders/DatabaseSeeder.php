<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            BranchSeeder::class,
            UserSeeder::class,
            MenuSeeder::class,
            CapacitySlotSeeder::class,
            PromotionSeeder::class,
            CustomerSeeder::class,
            JobOpeningSeeder::class,
            // ReservationSeeder sengaja TIDAK dipanggil dari seed utama:
            // data reservasi/pelanggan contoh hanya untuk pengembangan
            // lokal dan dijalankan eksplisit lewat LocalDemoSeeder.
        ]);
    }
}
