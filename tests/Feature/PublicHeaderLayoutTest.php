<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Menu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Layout header publik 3 zona: logo kiri, navigasi tengah, CTA kanan (#103),
 * serta penanda aktif client-side untuk Tentang Kami / Cabang / Kontak (#112).
 */
class PublicHeaderLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_header_memakai_layout_tiga_zona_dalam_container_terbatasi(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('header-pill max-w-[1440px] mx-auto w-full pr-2 pl-5 lg:pr-3 lg:pl-7 h-[60px] lg:h-[68px]', false);
        $response->assertSee('lg:grid lg:grid-cols-[1fr_auto_1fr]', false);
        $response->assertDontSee('lg:h-[99px]', false);

        // Logo resmi diperbesar, tidak diwarnai ulang.
        $response->assertSee('images/brand/logo-nabe-160.webp', false);
        $response->assertSee('h-10 lg:h-[46px] w-auto object-contain', false);

        // CTA kanan tetap ada.
        $response->assertSee('Reservasi Sekarang', false);
        $response->assertSee(route('reservation.create'), false);

        // Anchor berhenti tepat di bawah header sticky.
        $response->assertSee('scroll-pt-[76px] lg:scroll-pt-[88px]', false);
    }

    public function test_navigasi_tengah_berisi_enam_tautan_sesuai_urutan(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $labels = array_map(
            fn (string $label): string => trim($label),
            $this->navLinks($html)
        );

        $this->assertSame(
            ['Beranda', 'Tentang Kami', 'Cabang', 'Menu', 'Cek Status', 'Kontak'],
            $labels
        );
    }

    public function test_halaman_kerja_sama_ada_di_navbar_laci_dan_footer(): void
    {
        $html = $this->get(route('partnership.create'))->assertOk()->getContent();

        preg_match('/<div id="nav-join"[^>]*>(.*?)<\/div>/s', $html, $panel);
        preg_match('/<div id="mobile-nav-drawer"[^>]*>(.*?)<\/div>/s', $html, $drawer);
        preg_match('/<footer.*<\/footer>/s', $html, $footer);

        foreach ([$panel[1], $drawer[1], $footer[0]] as $area) {
            $this->assertStringContainsString(route('partnership.create'), $area);
            $this->assertStringContainsString(route('proposal.create'), $area);
        }

        $this->assertStringContainsString('aria-current="page"', $panel[1]);
        $this->assertStringNotContainsString('data-nav-key', $panel[1]);
    }

    public function test_beranda_ditandai_aktif_di_halaman_utama(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertSame(['Beranda'], $this->activeNavLinks($html));
    }

    public function test_menu_ditandai_aktif_di_katalog_menu(): void
    {
        $branch = Branch::factory()->create();
        Menu::factory()->create(['branch_id' => $branch->id, 'is_available' => true]);

        $html = $this->get(route('menu.index'))->assertOk()->getContent();

        $this->assertSame(['Menu'], $this->activeNavLinks($html));
    }

    public function test_cek_status_ditandai_aktif_di_halaman_status(): void
    {
        $html = $this->get(route('reservation.status'))->assertOk()->getContent();

        $this->assertSame(['Cek Status'], $this->activeNavLinks($html));
    }

    public function test_drawer_mobile_dan_tombol_hamburger_tetap_tersedia(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('id="mobile-nav-toggle"', false);
        $response->assertSee('aria-controls="mobile-nav-drawer"', false);
        $response->assertSee('id="mobile-nav-drawer"', false);
        $response->assertSee('Cek Status Reservasi', false);
        $response->assertSee('Login Admin', false);
        $response->assertSee('Reservasi ↗', false);
        $response->assertDontSee('Panel Admin', false);
    }

    public function test_enam_tautan_desktop_dan_drawer_memiliki_data_nav_key_untuk_skrip_aktif(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        $expected = ['home', 'about', 'outlet', 'menu', 'status', 'contact'];

        preg_match('/<nav aria-label="Navigasi utama"[^>]*>(.*?)<\/nav>/s', $html, $nav);
        preg_match_all('/data-nav-key="([a-z]+)"/', $nav[1], $desktopKeys);
        $this->assertSame($expected, $desktopKeys[1]);

        preg_match('/<div id="mobile-nav-drawer"[^>]*>(.*?)<\/div>/s', $html, $drawer);
        preg_match_all('/data-nav-key="([a-z]+)"/', $drawer[1], $drawerKeys);
        $this->assertSame($expected, $drawerKeys[1]);

        // Login Admin tetap di luar penanda aktif.
        $this->assertStringNotContainsString('data-nav-key="login"', $html);
    }

    public function test_grup_navigasi_membawa_kelas_aktif_dari_token_desain(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('data-nav-group="desktop" data-nav-active-class="bg-primary text-white" data-nav-inactive-class="text-ink"', false);
        $response->assertSee('data-nav-group="drawer" data-nav-active-class="text-primary" data-nav-inactive-class="text-ink"', false);
    }

    public function test_header_menandai_route_awal_untuk_skrip_navigasi(): void
    {
        $this->get('/')->assertOk()->assertSee('data-nav-route="home"', false);
        $this->get(route('reservation.status'))->assertOk()->assertSee('data-nav-route="status"', false);

        $branch = Branch::factory()->create();
        Menu::factory()->create(['branch_id' => $branch->id, 'is_available' => true]);
        $this->get(route('menu.index'))->assertOk()->assertSee('data-nav-route="menu"', false);
    }

    public function test_tautan_anchor_tidak_aktif_dari_server_agar_hanya_satu_yang_aktif(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        preg_match('/<nav aria-label="Navigasi utama"[^>]*>(.*?)<\/nav>/s', $html, $nav);
        preg_match_all('/<a\b[^>]*data-nav-key="(about|outlet|contact)"[^>]*>/', $nav[1], $anchors);

        $this->assertCount(3, $anchors[0]);
        foreach ($anchors[0] as $anchor) {
            $this->assertStringNotContainsString('aria-current', $anchor);
            $this->assertStringNotContainsString('bg-primary', $anchor);
        }
    }

    public function test_skrip_penanda_aktif_terdaftar_tanpa_library_tambahan(): void
    {
        $script = resource_path('js/public-nav-active.js');

        $this->assertFileExists($script);
        $this->assertStringContainsString("import './public-nav-active';", file_get_contents(resource_path('js/app.js')));

        $source = file_get_contents($script);

        $this->assertDoesNotMatchRegularExpression('/^\s*import\s/m', $source);
        // Tidak ada kode warna hex (nomor issue seperti #112 tetap boleh di komentar).
        $this->assertDoesNotMatchRegularExpression('/#(?=[0-9a-fA-F]*[a-fA-F])[0-9a-fA-F]{3,8}\b/', $source);

        foreach (['hashchange', 'scroll', 'aria-current', 'data-nav-group', 'data-public-header'] as $needle) {
            $this->assertStringContainsString($needle, $source);
        }
    }

    /**
     * Ambil teks semua tautan di dalam <nav aria-label="Navigasi utama">.
     *
     * @return list<string>
     */
    private function navLinks(string $html): array
    {
        $this->assertMatchesRegularExpression('/<nav aria-label="Navigasi utama"[^>]*>/', $html);
        preg_match('/<nav aria-label="Navigasi utama"[^>]*>(.*?)<\/nav>/s', $html, $nav);
        // Isi panel "Bareng Nabe" dites terpisah.
        $main = preg_replace('/<div id="nav-join".*?<\/div>/s', '', $nav[1]);
        preg_match_all('/<a\b[^>]*>(.*?)<\/a>/s', $main, $links);

        return $links[1];
    }

    /**
     * Ambil teks tautan navigasi utama yang memiliki aria-current="page".
     *
     * @return list<string>
     */
    private function activeNavLinks(string $html): array
    {
        preg_match('/<nav aria-label="Navigasi utama"[^>]*>(.*?)<\/nav>/s', $html, $nav);
        preg_match_all('/<a\b[^>]*aria-current="page"[^>]*>(.*?)<\/a>/s', $nav[1] ?? '', $links);

        return array_map('trim', $links[1]);
    }
}
