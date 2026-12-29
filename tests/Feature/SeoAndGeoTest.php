<?php

namespace Tests\Feature;

use App\Enums\JobStatus;
use App\Models\Branch;
use App\Models\JobOpening;
use App\Models\Menu;
use App\Models\User;
use Database\Seeders\BranchSeeder;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class SeoAndGeoTest extends TestCase
{
    use RefreshDatabase;

    public function test_sitemap_xml_valid_dan_hanya_memuat_halaman_publik_serta_lowongan_aktif(): void
    {
        $this->seed(BranchSeeder::class);
        $active = JobOpening::factory()->create(['title' => 'Barista Senior', 'slug' => 'barista-senior', 'status' => JobStatus::Open]);
        $draft = JobOpening::factory()->create(['title' => 'Draft Posisi', 'slug' => 'draft-posisi', 'status' => JobStatus::Draft]);
        $closed = JobOpening::factory()->create(['title' => 'Tutup Posisi', 'slug' => 'tutup-posisi', 'status' => JobStatus::Closed]);

        $response = $this->get('/sitemap.xml');

        $response->assertOk();
        $this->assertStringContainsString('application/xml', (string) $response->headers->get('Content-Type'));

        $xml = simplexml_load_string((string) $response->getContent());
        $this->assertNotFalse($xml);

        $locs = [];
        foreach ($xml->url as $url) {
            $locs[] = (string) $url->loc;
        }

        $base = rtrim((string) config('app.url'), '/');
        $this->assertContains($base.'/', $locs);
        $this->assertContains($base.'/menu', $locs);
        $this->assertContains($base.'/reservasi', $locs);
        $this->assertContains($base.'/career', $locs);
        $this->assertContains($base.'/career/'.$active->slug, $locs);
        $this->assertNotContains($base.'/career/'.$draft->slug, $locs);
        $this->assertNotContains($base.'/career/'.$closed->slug, $locs);
        $this->assertNotContains($base.'/login', $locs);
        $this->assertNotContains($base.'/status', $locs);
    }

    public function test_robots_txt_dan_favicon_ico_valid(): void
    {
        $robots = (string) file_get_contents(public_path('robots.txt'));
        $this->assertStringContainsString('Sitemap: https://nabecoffe.app/sitemap.xml', $robots);
        $this->assertStringContainsString('Disallow: /admin', $robots);
        $this->assertStringNotContainsString('Disallow: /login', $robots);

        $ico = (string) file_get_contents(public_path('favicon.ico'));
        $this->assertGreaterThan(500, strlen($ico));
        // Header ICONDIR resmi: reserved=0x0000, type=0x0001 (ICO).
        $this->assertSame("\x00\x00\x01\x00", substr($ico, 0, 4));
    }

    public function test_llms_txt_memuat_fakta_entitas_4_cabang_dan_aturan_reservasi(): void
    {
        $this->seed(BranchSeeder::class);

        $response = $this->get('/llms.txt');

        $response->assertOk();
        $this->assertStringContainsString('text/plain', (string) $response->headers->get('Content-Type'));
        $response->assertSee('# Nabe Coffee Yogyakarta', false);
        $response->assertSee('Nabe Coffee Kusuma', false);
        $response->assertSee('The Padel Yogyakarta', false);
        $response->assertSee('Nabe Coffee Soragan', false);
        $response->assertSee('Nabe Coffee Demangan', false);
        $response->assertSee('tanpa payment gateway', false);
    }

    public function test_canonical_selalu_bersih_dan_url_duplikat_dialihkan_301(): void
    {
        $this->seed(BranchSeeder::class);

        $this->get('/menu?branch_id=1&search=Eskopsu')
            ->assertOk()
            ->assertSee('<link rel="canonical" href="'.route('menu.index').'">', false);

        $this->get('/reservasi?branch=1')
            ->assertOk()
            ->assertSee('<link rel="canonical" href="'.route('reservation.create').'">', false);

        $kernel = app(Kernel::class);

        $trailing = $kernel->handle(Request::create('http://localhost/menu/', 'GET'));
        $this->assertSame(301, $trailing->getStatusCode());
        $this->assertSame('http://localhost/menu', $trailing->headers->get('Location'));

        $indexPhp = $kernel->handle(Request::create('http://localhost/index.php/menu', 'GET'));
        $this->assertSame(301, $indexPhp->getStatusCode());
        $this->assertSame('http://localhost/menu', $indexPhp->headers->get('Location'));
    }

    public function test_halaman_login_admin_dan_status_memiliki_noindex(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $this->get('/status')
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, follow">', false)
            ->assertHeader('X-Robots-Tag', 'noindex, follow');

        $owner = User::factory()->owner()->create([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);

        $this->actingAs($owner)
            ->withSession(['two_factor.passed' => true])
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_json_ld_beranda_menu_lowongan_valid_dan_aman_xss(): void
    {
        $this->seed(BranchSeeder::class);
        $branch = Branch::query()->firstOrFail();
        $branch->update(['maps_url' => 'https://www.google.com/maps/search/?api=1&query=Nabe+Coffee']);

        // Pastikan input dengan </script> tidak pernah memutus tag JSON-LD.
        Menu::factory()->for($branch)->create([
            'name' => 'Kopi </script><script>alert(1)</script>',
            'price' => 25000,
            'is_available' => true,
        ]);

        $opening = JobOpening::factory()->create([
            'title' => 'Barista </script> Jogja',
            'slug' => 'barista-jogja',
            'status' => JobStatus::Open,
            'branch_id' => $branch->id,
        ]);

        // 1) Beranda: Organization + WebSite + 4x CafeOrCoffeeShop + FAQ faktual
        $homeHtml = (string) $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('Nabe Coffee Kusuma', $homeHtml);
        $this->assertStringContainsString('The Padel Yogyakarta', $homeHtml);
        $homeGraph = $this->extractJsonLd($homeHtml);
        $types = array_column($homeGraph['@graph'] ?? [], '@type');
        $this->assertContains('Organization', $types);
        $this->assertContains('WebSite', $types);
        $this->assertSame(4, count(array_filter($types, fn (string $t): bool => $t === 'CafeOrCoffeeShop')));

        // 2) Menu: Menu + MenuItem + aman dari </script> mentah
        $menuHtml = (string) $this->get('/menu')->assertOk()->getContent();
        $this->assertStringNotContainsString('</script><script>alert(1)</script>', $menuHtml);
        $menuGraph = $this->extractJsonLd($menuHtml);
        $menuTypes = array_column($menuGraph['@graph'] ?? [], '@type');
        $this->assertContains('Menu', $menuTypes);
        $this->assertContains('BreadcrumbList', $menuTypes);

        // 3) Detail Lowongan: JobPosting + BreadcrumbList + aman dari </script> mentah
        $jobHtml = (string) $this->get(route('career.show', $opening))->assertOk()->getContent();
        $this->assertStringNotContainsString('Barista </script> Jogja', $jobHtml);
        $jobGraph = $this->extractJsonLd($jobHtml);
        $jobTypes = array_column($jobGraph['@graph'] ?? [], '@type');
        $this->assertContains('JobPosting', $jobTypes);
        $this->assertContains('BreadcrumbList', $jobTypes);
    }

    /**
     * @return array<string, mixed>
     */
    private function extractJsonLd(string $html): array
    {
        $matched = preg_match('/<script type="application\/ld\+json">(.*?)<\/script>/s', $html, $m);
        $this->assertSame(1, $matched, 'Tag JSON-LD tidak ditemukan di HTML.');

        $decoded = json_decode($m[1], true);
        $this->assertIsArray($decoded, 'JSON-LD tidak valid: '.json_last_error_msg());

        return $decoded;
    }
}
