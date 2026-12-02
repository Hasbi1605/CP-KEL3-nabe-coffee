<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $owner = User::factory()->owner()->create([
            'name' => 'Owner Nabe Coffee',
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->actingAs($owner)->withSession(['two_factor.passed' => true]);
    }

    public function test_dashboard_owner_menampilkan_menu_owner_dan_empat_cabang(): void
    {
        $this->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('Owner Nabe Coffee')
            ->assertSee('Semua cabang')
            ->assertSee('Analitik')
            ->assertSee('Nabe Coffee Kusumanegara')
            ->assertSee('Nabe Coffee Batikan');
    }

    public function test_dashboard_admin_cabang_mengikuti_akun_login(): void
    {
        $branch = Branch::factory()->create(['name' => 'Nabe Coffee Kusumanegara']);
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
            ->assertSee('Reservasi Hari Ini')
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
}
