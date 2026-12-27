<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Customer;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Admin\AnalyticsDashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Hindari timeout HTTP ke FastAPI lokal di tes yang tidak mem-mock AI.
        config(['services.ai.url' => null]);

        $owner = User::factory()->owner()->create([
            'name' => 'Owner Nabe Coffee',
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->actingAs($owner)->withSession(['two_factor.passed' => true]);
    }

    public function test_dashboard_owner_menampilkan_menu_owner_dan_empat_cabang(): void
    {
        Branch::factory()->create(['name' => 'Nabe Coffee Kusumanegara']);
        Branch::factory()->create(['name' => 'Nabe Coffee Demangan']);
        Branch::factory()->create(['name' => 'Nabe Coffee Soragan']);
        Branch::factory()->create(['name' => 'Nabe Coffee Batikan']);

        $this->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('Owner Nabe Coffee')
            ->assertSee('Semua cabang')
            ->assertSee('Analitik')
            ->assertSee('Nabe Coffee Kusumanegara')
            ->assertSee('Nabe Coffee Demangan')
            ->assertSee('Nabe Coffee Soragan')
            ->assertSee('Nabe Coffee Batikan')
            ->assertDontSee('Data di halaman ini masih contoh (dummy)');
    }

    public function test_dashboard_admin_cabang_mengikuti_akun_login(): void
    {
        $branch = Branch::factory()->create(['name' => 'Nabe Coffee Kusumanegara']);
        Branch::factory()->create(['name' => 'Nabe Coffee Batikan']);
        $admin = User::factory()->branchAdmin()->create([
            'name' => 'Admin Kusumanegara',
            'branch_id' => $branch->id,
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);

        $this->actingAs($admin)->withSession(['two_factor.passed' => true])
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('Admin Kusumanegara')
            ->assertSeeInOrder(['Menu admin', 'Dashboard', 'Reservasi', 'Proposal'])
            ->assertDontSee('Reservasi Hari Ini')
            ->assertDontSee('Analitik')
            ->assertSee('Nabe Coffee Kusumanegara')
            ->assertDontSee('Nabe Coffee Batikan');
    }

    public function test_query_role_tidak_mengubah_mode_dashboard(): void
    {
        // Akun owner yang membuka ?role=branch tetap melihat tampilan owner.
        $this->get('/admin/dashboard?role=branch')
            ->assertOk()
            ->assertSee('Analitik')
            ->assertSee('Semua cabang');
    }

    public function test_tautan_dashboard_mode_owner_tanpa_parameter_demo(): void
    {
        $this->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('href="'.route('admin.dashboard').'"', false)
            ->assertDontSee('role=branch', false);
    }

    public function test_identitas_user_dan_cabang_tersedia_di_layout(): void
    {
        $this->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('Owner Nabe Coffee')
            ->assertSee('Semua cabang');
    }

    public function test_sidebar_punya_tombol_buka_dan_tutup_untuk_layar_kecil(): void
    {
        $this->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('id="sidebar-open"', false)
            ->assertSee('id="sidebar-close"', false)
            ->assertSee('inert', false);
    }

    public function test_dashboard_owner_menampilkan_tombol_logout_di_sidebar(): void
    {
        $this->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('action="'.route('logout').'"', false)
            ->assertSee('method="POST"', false)
            ->assertSee('name="_token"', false)
            ->assertSee('Keluar');
    }

    public function test_dashboard_admin_cabang_menampilkan_tombol_logout_di_sidebar(): void
    {
        $branchAdmin = User::factory()->branchAdmin()->create([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);

        $this->actingAs($branchAdmin)
            ->withSession(['two_factor.passed' => true])
            ->get('/admin/dashboard?role=branch')
            ->assertOk()
            ->assertSee('action="'.route('logout').'"', false)
            ->assertSee('method="POST"', false)
            ->assertSee('name="_token"', false)
            ->assertSee('Keluar');
    }

    public function test_admin_dapat_logout_dari_dashboard_dan_kembali_ke_login(): void
    {
        $this->get('/admin/dashboard')->assertOk();

        $this->post(route('logout'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', 'Anda telah berhasil keluar. Sampai jumpa kembali.')
            ->assertSessionMissing('two_factor.passed');

        $this->assertGuest();
    }

    public function test_setelah_logout_membuka_dashboard_diarahkan_ke_login(): void
    {
        $this->post(route('logout'))
            ->assertRedirect(route('login'));

        $this->assertGuest();

        $this->get('/admin/dashboard')
            ->assertRedirect(route('login'));
    }

    public function test_dashboard_menampilkan_keadaan_kosong_bila_database_kosong(): void
    {
        $response = $this->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('Belum ada data cabang.')
            ->assertDontSee('Data di halaman ini masih contoh (dummy)')
            ->assertDontSee('Nabe Coffee Kusumanegara');

        $stats = $response->viewData('stats');
        $this->assertSame(0, $stats[0]['value']);
        $this->assertSame(0, $stats[1]['value']);
        $this->assertSame(0, $stats[2]['value']);
        $this->assertSame(0, $stats[3]['value']);
        $this->assertSame([], $response->viewData('branchRows'));
    }

    public function test_dashboard_menampilkan_pesan_kosong_reservasi_bila_cabang_ada_tanpa_reservasi(): void
    {
        Branch::factory()->create(['name' => 'Nabe Coffee Kusumanegara']);

        $response = $this->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('Nabe Coffee Kusumanegara')
            ->assertSee('Belum ada data reservasi pada database untuk ditampilkan.')
            ->assertDontSee('Belum ada data cabang.');

        $branchRows = $response->viewData('branchRows');
        $this->assertSame([
            ['name' => 'Nabe Coffee Kusumanegara', 'today' => 0, 'week' => 0, 'month' => 0],
        ], $branchRows);
    }

    public function test_dashboard_owner_menghitung_data_reservasi_dari_database_dan_berubah_mengikuti_data(): void
    {
        $branchA = Branch::factory()->create(['name' => 'Nabe Coffee Batikan']);
        $branchB = Branch::factory()->create(['name' => 'Nabe Coffee Kusumanegara']);
        $customer = Customer::factory()->create();

        $today = today();
        $threeDaysAgo = $today->copy()->subDays(3);
        $fifteenDaysAgo = $today->copy()->subDays(15);
        $tomorrow = $today->copy()->addDay();

        $slotA = CapacitySlot::factory()->create(['branch_id' => $branchA->id, 'date' => $today->toDateString()]);
        $slotB = CapacitySlot::factory()->create(['branch_id' => $branchB->id, 'date' => $today->toDateString()]);

        // Branch A: 1 confirmed hari ini (4 tamu), 1 completed 3 hari lalu, 1 canceled hari ini (diabaikan)
        Reservation::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $branchA->id,
            'capacity_slot_id' => $slotA->id,
            'guest_count' => 4,
            'status' => ReservationStatus::Confirmed,
            'reservation_date' => $today->toDateString(),
        ]);
        Reservation::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $branchA->id,
            'capacity_slot_id' => $slotA->id,
            'guest_count' => 2,
            'status' => ReservationStatus::Completed,
            'reservation_date' => $threeDaysAgo->toDateString(),
        ]);
        Reservation::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $branchA->id,
            'capacity_slot_id' => $slotA->id,
            'guest_count' => 6,
            'status' => ReservationStatus::Canceled,
            'reservation_date' => $today->toDateString(),
        ]);

        // Branch B: 1 pending hari ini (5 tamu), 1 pending besok, 1 confirmed 15 hari lalu
        $pendingToday = Reservation::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $branchB->id,
            'capacity_slot_id' => $slotB->id,
            'guest_count' => 5,
            'status' => ReservationStatus::Pending,
            'reservation_date' => $today->toDateString(),
        ]);
        Reservation::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $branchB->id,
            'capacity_slot_id' => $slotB->id,
            'guest_count' => 3,
            'status' => ReservationStatus::Pending,
            'reservation_date' => $tomorrow->toDateString(),
        ]);
        Reservation::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $branchB->id,
            'capacity_slot_id' => $slotB->id,
            'guest_count' => 2,
            'status' => ReservationStatus::Confirmed,
            'reservation_date' => $fifteenDaysAgo->toDateString(),
        ]);

        $response = $this->get('/admin/dashboard')->assertOk();

        $stats = $response->viewData('stats');
        // Hari ini: 2 aktif (Confirmed A + Pending B); tamu = 9
        $this->assertSame(2, $stats[0]['value']);
        $this->assertSame('9 tamu terjadwal hari ini', $stats[0]['detail']);
        // Pending: 2 (pendingToday + pending tomorrow)
        $this->assertSame(2, $stats[1]['value']);
        // 7 hari terakhir: 3 aktif (2 hari ini + 1 tiga hari lalu)
        $this->assertSame(3, $stats[2]['value']);
        // Selaras dengan perhitungan trend 7 hari dan daily pada AnalyticsDashboardService
        $analytics = app(AnalyticsDashboardService::class)->build(null, 7, $today->toDateString());
        $this->assertSame($analytics['summary']['daily'], $stats[0]['value']);
        $this->assertSame($analytics['trend']['total'], $stats[2]['value']);

        $this->assertSame([
            ['name' => 'Nabe Coffee Batikan', 'today' => 1, 'week' => 2, 'month' => 2],
            ['name' => 'Nabe Coffee Kusumanegara', 'today' => 1, 'week' => 1, 'month' => 2],
        ], $response->viewData('branchRows'));

        // Ubah database: batalkan pending hari ini & tambah reservasi baru hari ini di Branch A
        $pendingToday->update(['status' => ReservationStatus::Canceled]);
        Reservation::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $branchA->id,
            'capacity_slot_id' => $slotA->id,
            'guest_count' => 3,
            'status' => ReservationStatus::Pending,
            'reservation_date' => $today->toDateString(),
        ]);

        $updated = $this->get('/admin/dashboard')->assertOk();
        $updatedStats = $updated->viewData('stats');
        $this->assertSame(2, $updatedStats[0]['value']);
        $this->assertSame('7 tamu terjadwal hari ini', $updatedStats[0]['detail']);
        $this->assertSame(2, $updatedStats[1]['value']);
        $this->assertSame([
            ['name' => 'Nabe Coffee Batikan', 'today' => 2, 'week' => 3, 'month' => 3],
            ['name' => 'Nabe Coffee Kusumanegara', 'today' => 0, 'week' => 0, 'month' => 1],
        ], $updated->viewData('branchRows'));
    }

    public function test_dashboard_admin_cabang_hanya_menghitung_reservasi_cabang_sendiri(): void
    {
        $branchA = Branch::factory()->create(['name' => 'Nabe Coffee Kusumanegara']);
        $branchB = Branch::factory()->create(['name' => 'Nabe Coffee Batikan']);
        $customer = Customer::factory()->create();
        $today = today()->toDateString();

        $slotA = CapacitySlot::factory()->create(['branch_id' => $branchA->id, 'date' => $today]);
        $slotB = CapacitySlot::factory()->create(['branch_id' => $branchB->id, 'date' => $today]);

        Reservation::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $branchA->id,
            'capacity_slot_id' => $slotA->id,
            'guest_count' => 4,
            'status' => ReservationStatus::Pending,
            'reservation_date' => $today,
        ]);

        // Reservasi cabang lain tidak boleh masuk hitungan Admin Cabang A
        Reservation::factory()->count(3)->create([
            'customer_id' => $customer->id,
            'branch_id' => $branchB->id,
            'capacity_slot_id' => $slotB->id,
            'guest_count' => 6,
            'status' => ReservationStatus::Pending,
            'reservation_date' => $today,
        ]);

        $adminA = User::factory()->branchAdmin()->create([
            'name' => 'Admin Kusumanegara',
            'branch_id' => $branchA->id,
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);

        $response = $this->actingAs($adminA)
            ->withSession(['two_factor.passed' => true])
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('Nabe Coffee Kusumanegara')
            ->assertDontSee('Nabe Coffee Batikan');

        $stats = $response->viewData('stats');
        $this->assertSame(1, $stats[0]['value']);
        $this->assertSame('4 tamu terjadwal hari ini', $stats[0]['detail']);
        $this->assertSame(1, $stats[1]['value']);
        $this->assertSame(1, $stats[2]['value']);
        $this->assertSame([
            ['name' => 'Nabe Coffee Kusumanegara', 'today' => 1, 'week' => 1, 'month' => 1],
        ], $response->viewData('branchRows'));
    }

    public function test_dashboard_menampilkan_jumlah_risiko_noshow_tinggi_saat_ai_aktif(): void
    {
        config(['services.ai.url' => 'http://127.0.0.1:5000']);

        $branch = Branch::factory()->create(['name' => 'Nabe Coffee Kusumanegara']);
        $tomorrow = today()->addDay()->toDateString();
        $slot = CapacitySlot::factory()->create(['branch_id' => $branch->id, 'date' => $tomorrow]);

        Reservation::factory()->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'status' => ReservationStatus::Pending,
            'reservation_date' => $tomorrow,
            'guest_count' => 8,
        ]);

        Http::fake([
            'http://127.0.0.1:5000/no-show-score' => Http::response([
                'score' => 0.84,
                'risk_label' => 'tinggi',
                'model' => 'logistic_regression',
                'trained_rows' => 45,
            ], 200),
        ]);

        $response = $this->get('/admin/dashboard')->assertOk();
        $stats = $response->viewData('stats');

        $this->assertSame(1, $stats[3]['value']);
        $this->assertSame('Perlu konfirmasi H-1', $stats[3]['detail']);
    }
}
