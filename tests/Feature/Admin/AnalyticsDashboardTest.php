<?php

namespace Tests\Feature\Admin;

use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Customer;
use App\Models\Menu;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AnalyticsDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Hindari timeout HTTP ke FastAPI lokal di tes yang tidak mem-mock AI.
        config(['services.ai.url' => null]);
    }

    private function actingAsVerifiedOwner(): User
    {
        $owner = User::factory()->owner()->create([
            'name' => 'Owner Pusat',
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);

        $this->actingAs($owner)->withSession(['two_factor.passed' => true]);

        return $owner;
    }

    public function test_tamu_diarahkan_ke_halaman_login(): void
    {
        $this->get(route('admin.analytics'))
            ->assertRedirect(route('login'));
    }

    public function test_admin_cabang_ditolak_dengan_403(): void
    {
        $branch = Branch::factory()->create(['name' => 'Nabe Coffee Kusumanegara']);
        $branchAdmin = User::factory()->branchAdmin()->create([
            'branch_id' => $branch->id,
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);

        $this->actingAs($branchAdmin)
            ->withSession(['two_factor.passed' => true])
            ->get(route('admin.analytics'))
            ->assertForbidden();
    }

    public function test_owner_melihat_statistik_semua_cabang_heatmap_dan_top_5_menu(): void
    {
        $this->actingAsVerifiedOwner();

        $branchA = Branch::factory()->create(['name' => 'Nabe Coffee Kusumanegara']);
        $branchB = Branch::factory()->create(['name' => 'Nabe Coffee Batikan']);
        $today = today()->format('Y-m-d');

        $slotSepi = CapacitySlot::factory()->create([
            'branch_id' => $branchA->id,
            'date' => $today,
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
            'max_quota' => 20,
            'estimated_walk_in' => 0,
        ]);

        $slotRamai = CapacitySlot::factory()->create([
            'branch_id' => $branchB->id,
            'date' => $today,
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
            'max_quota' => 20,
            'estimated_walk_in' => 2,
        ]);

        $customer = Customer::factory()->create(['name' => 'Budi Santoso']);

        // 4 tamu di slotSepi => 4/20 = 20% (Sepi)
        Reservation::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $branchA->id,
            'capacity_slot_id' => $slotSepi->id,
            'guest_count' => 4,
            'status' => ReservationStatus::Confirmed,
            'reservation_date' => $today,
        ]);

        // 16 tamu + 2 walk-in di slotRamai => 18/20 = 90% (Ramai)
        Reservation::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $branchB->id,
            'capacity_slot_id' => $slotRamai->id,
            'guest_count' => 16,
            'status' => ReservationStatus::Pending,
            'reservation_date' => $today,
        ]);

        // Reservasi canceled tidak masuk hitungan aktif atau kuota
        Reservation::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $branchB->id,
            'capacity_slot_id' => $slotRamai->id,
            'guest_count' => 5,
            'status' => ReservationStatus::Canceled,
            'reservation_date' => $today,
        ]);

        Menu::factory()->count(6)->create([
            'branch_id' => $branchA->id,
            'is_available' => true,
            'is_best_seller' => true,
        ]);

        $response = $this->get(route('admin.analytics', ['date' => $today]));

        $response->assertOk()
            ->assertSee('Dashboard Analitik')
            ->assertSee('Semua cabang')
            ->assertSee('Nabe Coffee Kusumanegara')
            ->assertSee('Nabe Coffee Batikan')
            ->assertSee('20%')
            ->assertSee('Sepi')
            ->assertSee('90%')
            ->assertSee('Ramai')
            ->assertSee('Top 5 Menu')
            ->assertSee('Terlaris')
            ->assertSee('Belum tersedia')
            ->assertDontSee('Stok 0')
            ->assertDontSee('Est. 0.0 porsi');
    }

    public function test_owner_dapat_memfilter_per_cabang_dan_rentang_30_hari(): void
    {
        $this->actingAsVerifiedOwner();

        $branchA = Branch::factory()->create(['name' => 'Nabe Coffee Jakal']);
        $branchB = Branch::factory()->create(['name' => 'Nabe Coffee Gejayan']);
        $today = today()->format('Y-m-d');

        Menu::factory()->create([
            'branch_id' => $branchA->id,
            'name' => 'Kopi Susu Nabe Jakal',
            'is_available' => true,
            'is_best_seller' => true,
        ]);

        Menu::factory()->create([
            'branch_id' => $branchB->id,
            'name' => 'Matcha Signature Gejayan',
            'is_available' => true,
            'is_best_seller' => true,
        ]);

        $slotA = CapacitySlot::factory()->create([
            'branch_id' => $branchA->id,
            'date' => $today,
            'start_time' => '13:00:00',
            'end_time' => '16:00:00',
            'max_quota' => 20,
            'estimated_walk_in' => 0,
        ]);

        Reservation::factory()->create([
            'branch_id' => $branchA->id,
            'capacity_slot_id' => $slotA->id,
            'guest_count' => 12,
            'status' => ReservationStatus::Confirmed,
            'reservation_date' => $today,
        ]);

        $response = $this->get(route('admin.analytics', [
            'branch_id' => $branchA->id,
            'period' => 30,
            'date' => $today,
        ]));

        $response->assertOk()
            ->assertSee('Dashboard Analitik — Nabe Coffee Jakal')
            ->assertSee('Tren Reservasi 30 Hari Terakhir')
            ->assertSee('60%')
            ->assertSee('Sedang')
            ->assertSee('Kopi Susu Nabe Jakal')
            ->assertDontSee('Matcha Signature Gejayan');
    }

    public function test_empty_state_menampilkan_data_tidak_ditemukan(): void
    {
        $this->actingAsVerifiedOwner();

        $this->get(route('admin.analytics'))
            ->assertOk()
            ->assertSee('Data tidak ditemukan');
    }

    public function test_daftar_risiko_tinggi_noshow_menampilkan_tautan_detail_reservasi(): void
    {
        $this->actingAsVerifiedOwner();
        config(['services.ai.url' => 'http://127.0.0.1:5000']);

        $branch = Branch::factory()->create(['name' => 'Nabe Coffee Kusumanegara']);
        $customer = Customer::factory()->create([
            'name' => 'Siti Rahmawati',
            'phone' => '081234567890',
        ]);
        $tomorrow = today()->addDay()->format('Y-m-d');
        $slot = CapacitySlot::factory()->create([
            'branch_id' => $branch->id,
            'date' => $tomorrow,
            'start_time' => '17:00:00',
            'end_time' => '20:00:00',
        ]);

        $reservation = Reservation::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'reservation_code' => 'NABE-20261202-0001',
            'status' => ReservationStatus::Pending,
            'reservation_date' => $tomorrow,
            'guest_count' => 8,
        ]);

        Http::fake([
            'http://127.0.0.1:5000/no-show-score' => Http::response([
                'score' => 0.82,
                'risk_label' => 'tinggi',
                'model' => 'logistic_regression',
                'trained_rows' => 45,
            ], 200),
            'http://127.0.0.1:5000/forecast' => Http::response([], 500),
        ]);

        $response = $this->get(route('admin.analytics', ['date' => $tomorrow]));

        $response->assertOk()
            ->assertSee('Siti Rahmawati')
            ->assertSee('NABE-20261202-0001')
            ->assertSee('82%')
            ->assertSee('Tinggi')
            ->assertSee(route('admin.reservations.show', $reservation));
    }

    public function test_proyeksi_menu_ai_menampilkan_angka_saran_stok_bila_tersedia(): void
    {
        $this->actingAsVerifiedOwner();
        config(['services.ai.url' => 'http://127.0.0.1:5000']);

        $branch = Branch::factory()->create(['name' => 'Nabe Coffee Kusumanegara']);
        $menu = Menu::factory()->create([
            'branch_id' => $branch->id,
            'name' => 'Kopi Susu Nabe',
            'is_available' => true,
            'is_best_seller' => true,
        ]);

        Http::fake([
            'http://127.0.0.1:5000/forecast' => Http::response([
                'branch_id' => $branch->id,
                'cold_start' => false,
                'method' => 'moving_average_ets',
                'horizon_days' => 7,
                'ranking' => [
                    [
                        'rank' => 1,
                        'menu_id' => $menu->id,
                        'score' => 0.94,
                        'forecast_next_period' => 15.5,
                        'is_best_seller' => true,
                        'label' => 'Terlaris',
                        'suggested_stock' => 18,
                    ],
                ],
            ], 200),
            'http://127.0.0.1:5000/no-show-score' => Http::response([], 500),
        ]);

        $this->get(route('admin.analytics', ['branch_id' => $branch->id]))
            ->assertOk()
            ->assertSee('Kopi Susu Nabe')
            ->assertSee('Stok 18')
            ->assertSee('Est. 15.5 porsi')
            ->assertSee('AI Forecast');
    }

    public function test_filter_tidak_valid_ditolak_validasi(): void
    {
        $this->actingAsVerifiedOwner();

        $this->get(route('admin.analytics', [
            'branch_id' => 99999,
            'period' => 14,
            'date' => 'bukan-tanggal',
        ]))->assertSessionHasErrors(['branch_id', 'period', 'date']);
    }
}
