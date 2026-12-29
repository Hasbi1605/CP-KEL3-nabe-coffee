<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustHosts;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\URL;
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
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
            ->assertHeader('Content-Security-Policy', "object-src 'none'; base-uri 'self'; frame-ancestors 'self'");

        $this->assertNotNull($response->headers->get('Content-Security-Policy-Report-Only'));
        $this->assertNull($response->headers->get('Strict-Transport-Security'));
    }

    public function test_respons_https_menyertakan_hsts_dan_x_forwarded_host_diabaikan(): void
    {
        $response = $this->withServerVariables([
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_HOST' => 'evil.example.com',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.10',
        ])->get('/');

        $response->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        $this->assertStringNotContainsString('evil.example.com', $response->getContent());
    }

    public function test_sesi_terenkripsi_secara_default(): void
    {
        $prevEnv = $_ENV['SESSION_ENCRYPT'] ?? null;
        $prevServer = $_SERVER['SESSION_ENCRYPT'] ?? null;
        $prevGetenv = getenv('SESSION_ENCRYPT');

        unset($_ENV['SESSION_ENCRYPT'], $_SERVER['SESSION_ENCRYPT']);
        putenv('SESSION_ENCRYPT');

        try {
            $sessionConfig = require base_path('config/session.php');
            $this->assertTrue((bool) $sessionConfig['encrypt']);
        } finally {
            if ($prevEnv !== null) {
                $_ENV['SESSION_ENCRYPT'] = $prevEnv;
            }
            if ($prevServer !== null) {
                $_SERVER['SESSION_ENCRYPT'] = $prevServer;
            }
            if ($prevGetenv !== false) {
                putenv('SESSION_ENCRYPT='.$prevGetenv);
            }
        }
    }

    public function test_trust_hosts_hanya_mengizinkan_host_app_url_www_dan_loopback(): void
    {
        config(['app.url' => 'https://nabecoffe.app']);
        $trustHosts = app(TrustHosts::class);
        $patterns = $trustHosts->hosts();

        $matches = static fn (string $host): bool => collect($patterns)->contains(
            static fn (string $pattern): bool => preg_match('/'.$pattern.'/i', $host) === 1
        );

        $this->assertTrue($matches('nabecoffe.app'));
        $this->assertTrue($matches('www.nabecoffe.app'));
        $this->assertTrue($matches('127.0.0.1'));
        $this->assertTrue($matches('localhost'));
        $this->assertFalse($matches('evil.example.com'));
        $this->assertFalse($matches('sub.nabecoffe.app'));
    }

    public function test_host_www_diarahkan_permanen_ke_app_url_kanonis(): void
    {
        config(['app.url' => 'https://nabecoffe.app']);

        $this->get('https://www.nabecoffe.app/reservasi?branch=2')
            ->assertStatus(301)
            ->assertRedirect('https://nabecoffe.app/reservasi?branch=2');
    }

    public function test_app_service_provider_memaksa_root_url_di_mode_production(): void
    {
        $prevEnv = $this->app['env'];
        $prevUrl = config('app.url');
        config(['app.url' => 'https://nabecoffe.app']);
        $this->app['env'] = 'production';

        try {
            (new AppServiceProvider($this->app))->boot();
            $this->assertSame('https://nabecoffe.app/status', route('reservation.status'));
        } finally {
            $this->app['env'] = $prevEnv;
            config(['app.url' => $prevUrl]);
            URL::forceRootUrl(null);
            URL::forceScheme(null);
        }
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
