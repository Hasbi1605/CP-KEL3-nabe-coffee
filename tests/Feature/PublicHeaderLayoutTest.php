<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Menu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Layout header publik 3 zona: logo kiri, navigasi tengah, CTA kanan (#103).
 */
class PublicHeaderLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_header_memakai_layout_tiga_zona_dalam_container_terbatasi(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('max-w-[1440px] mx-auto w-full px-6 lg:px-10 h-[76px] lg:h-[84px]', false);
        $response->assertSee('lg:grid lg:grid-cols-[1fr_auto_1fr]', false);
        $response->assertDontSee('lg:h-[99px]', false);

        // Logo resmi diperbesar, tidak diwarnai ulang.
        $response->assertSee('images/brand/logo-nabe-480.png', false);
        $response->assertSee('h-11 lg:h-[56px] w-auto object-contain', false);

        // CTA kanan tetap ada.
        $response->assertSee('Reservasi Sekarang', false);
        $response->assertSee(route('reservation.create'), false);

        // Anchor berhenti tepat di bawah header sticky.
        $response->assertSee('scroll-pt-[76px] lg:scroll-pt-[84px]', false);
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

    /**
     * Ambil teks semua tautan di dalam <nav aria-label="Navigasi utama">.
     *
     * @return list<string>
     */
    private function navLinks(string $html): array
    {
        $this->assertMatchesRegularExpression('/<nav aria-label="Navigasi utama"[^>]*>/', $html);
        preg_match('/<nav aria-label="Navigasi utama"[^>]*>(.*?)<\/nav>/s', $html, $nav);
        preg_match_all('/<a\b[^>]*>(.*?)<\/a>/s', $nav[1], $links);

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
