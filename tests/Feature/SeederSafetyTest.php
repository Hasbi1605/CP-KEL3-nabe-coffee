<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Reservation;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\LocalDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeederSafetyTest extends TestCase
{
    use RefreshDatabase;

    public function test_seed_utama_tidak_membuat_pelanggan_atau_reservasi_contoh(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(0, Customer::count());
        $this->assertSame(0, Reservation::count());
        $this->assertDatabaseMissing('customers', ['name' => 'Andi Pratama']);
        $this->assertDatabaseMissing('customers', ['name' => 'Keluarga Wijaya']);
    }

    public function test_seed_utama_di_production_tidak_membuat_user_tanpa_kredensial_env(): void
    {
        $originalEnv = app()->environment();
        app()->instance('env', 'production');
        putenv('SEED_OWNER_PASSWORD');
        putenv('SEED_BRANCH_ADMIN_PASSWORD');
        unset($_ENV['SEED_OWNER_PASSWORD'], $_ENV['SEED_BRANCH_ADMIN_PASSWORD'], $_SERVER['SEED_OWNER_PASSWORD'], $_SERVER['SEED_BRANCH_ADMIN_PASSWORD']);

        try {
            $this->artisan('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true]);

            $this->assertSame(0, User::count());
        } finally {
            app()->instance('env', $originalEnv);
        }
    }

    public function test_local_demo_seeder_eksplisit_membuat_data_contoh_lokal(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(LocalDemoSeeder::class);

        $this->assertGreaterThan(0, Customer::count());
        $this->assertGreaterThan(0, Reservation::count());
    }

    public function test_local_demo_seeder_dilewati_di_luar_local_dan_testing(): void
    {
        $originalEnv = app()->environment();
        app()->instance('env', 'production');

        try {
            $this->artisan('db:seed', ['--class' => LocalDemoSeeder::class, '--force' => true]);

            $this->assertSame(0, Customer::count());
            $this->assertSame(0, Reservation::count());
        } finally {
            app()->instance('env', $originalEnv);
        }
    }
}
