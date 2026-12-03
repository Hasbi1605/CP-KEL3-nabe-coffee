<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Data contoh untuk pengembangan lokal.
 *
 * Seeder ini TIDAK dipanggil dari DatabaseSeeder. Jalankan eksplisit
 * hanya pada lingkungan lokal/testing:
 *
 *   php artisan db:seed --class=LocalDemoSeeder
 */
class LocalDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('LocalDemoSeeder dilewati: data contoh hanya untuk lingkungan local/testing.');

            return;
        }

        $this->call([
            CustomerSeeder::class,
            ReservationSeeder::class,
        ]);
    }
}
