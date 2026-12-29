<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class SecurityHeadersAndOpsTest extends TestCase
{
    use RefreshDatabase;

    public function test_respons_publik_menyertakan_header_keamanan_dasar(): void
    {
        $response = $this->get('/');

        $response->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
    }

    public function test_halaman_akun_yang_login_tidak_disimpan_browser(): void
    {
        $this->get(route('login'))->assertOk();
        $this->assertStringNotContainsString('no-store', (string) $this->get('/')->headers->get('Cache-Control'));

        $this->actingAs(User::factory()->owner()->create([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]))->withSession(['two_factor.passed' => true]);

        foreach (['admin.dashboard', 'admin.reservations.index', 'admin.users.index'] as $route) {
            $response = $this->get(route($route))->assertOk();
            $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'), $route);
        }
    }

    public function test_validasi_batas_numerik_dan_url_http_pada_crud_master(): void
    {
        $owner = User::factory()->owner()->create([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);
        $branch = Branch::factory()->create();

        $this->actingAs($owner)->withSession(['two_factor.passed' => true]);

        // Menu: harga > 10 juta dan file SVG non-raster ditolak.
        $this->post(route('admin.menus.store'), [
            'branch_id' => $branch->id,
            'name' => 'Menu Tidak Wajar',
            'category' => 'coffee',
            'price' => 99999999,
            'photo' => UploadedFile::fake()->create('script.svg', 10, 'image/svg+xml'),
        ])->assertSessionHasErrors(['price', 'photo']);

        // CapacitySlot: max_quota > 1000 ditolak.
        $this->post(route('admin.capacity-slots.store'), [
            'branch_id' => $branch->id,
            'date' => now()->addDay()->toDateString(),
            'start_time' => '09:00',
            'end_time' => '12:00',
            'max_quota' => 5000,
            'estimated_walk_in' => 0,
        ])->assertSessionHasErrors(['max_quota']);

        // Branch: maps_url skema non-http(s) dan nomor WA tanpa digit (hanya tanda strip) ditolak.
        $this->post(route('admin.branches.store'), [
            'name' => 'Cabang Uji',
            'opens_at' => '07:00',
            'closes_at' => '22:00',
            'admin_whatsapp' => '--------',
            'maps_url' => 'javascript:alert(1)',
        ])->assertSessionHasErrors(['maps_url', 'admin_whatsapp']);

        // Branch: nomor WA valid dengan pemisah strip diterima.
        $this->post(route('admin.branches.store'), [
            'name' => 'Cabang Uji Valid',
            'opens_at' => '07:00',
            'closes_at' => '22:00',
            'admin_whatsapp' => '0812-3456-7890',
            'maps_url' => 'https://maps.google.com/?q=nabe',
        ])->assertSessionHasNoErrors();
    }

    public function test_artefak_deploy_ec2_1gb_tersedia_di_repo(): void
    {
        $files = [
            'deploy/ec2-1gb/README.md',
            'deploy/ec2-1gb/nginx-nabe-coffee.conf',
            'deploy/ec2-1gb/supervisor-nabe-coffee.conf',
            'deploy/ec2-1gb/mysql-lowmem.cnf',
            'deploy/ec2-1gb/php-fpm-pool.conf',
        ];

        foreach ($files as $file) {
            $this->assertFileExists(base_path($file));
        }
    }
}
