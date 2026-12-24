<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_page_renders_all_required_company_profile_sections(): void
    {
        $this->seed(DatabaseSeeder::class);

        $response = $this->get('/');

        $response->assertStatus(200);

        // 1. Hero Section
        $response->assertSee('LIGHT UP YOUR DAY', false);
        $response->assertSee('with Nabe.', false);
        $response->assertSee('YOUR EVERYDAY HAPPY PLACE', false);
        $response->assertDontSee('YOUR EVERYDAY HAPPY PLACE &middot; YOGYAKARTA', false);
        $response->assertSee('Reservasi Sekarang', false);
        $response->assertSee(route('reservation.create'), false);
        $this->assertSame(6, substr_count($response->getContent(), 'data-charm '));

        // 2. Info Strip
        $response->assertSee('4 Cabang di Jogja', false);
        $response->assertSee('07.00–00.00 WIB', false);

        foreach (['nabe', 'honey', 'aren', 'salted-caramel'] as $flavor) {
            $response->assertSee('images/signature/eskopsu-'.$flavor.'.webp', false);
        }
        $this->assertSame(4, substr_count($response->getContent(), 'data-day-switch'));
        $this->assertSame(4, substr_count($response->getContent(), 'title="Peta Google Maps'));

        // 3. Cerita Brand & Visi Misi
        $response->assertSee('BUKAN CUMA KOPI.<br />', false);
        $response->assertSee('INI TEMPAT KITA.', false);
        $response->assertDontSee('Majja Decospace');
        $response->assertSee('A place to belong.', false);
        $response->assertSee('Make good days happen.', false);

        // 4. Galeri Suasana
        $response->assertSee('Suasana Nabe', false);
        $response->assertSee('Tampak depan saat senja');
        $response->assertSee('Papan nama Nabe');
        $response->assertSee('THE EVERYDAY, BUT BETTER.', false);

        // 5. Section Promo
        $response->assertSee('PROMO &amp; SPESIAL BULAN INI', false);
        $response->assertSee('Belum ada promo yang aktif saat ini.');
        $response->assertDontSee('Pratinjau Konsep');
        $response->assertDontSee('Contoh Promo');
        $response->assertDontSee('Morning Fuel Combo');
        $response->assertDontSee('Group Table Gathering');

        // 6. Section 4 Cabang
        $response->assertSee('id="outlet"', false);
        $response->assertSee('INFO CABANG NABE COFFEE.', false); // judul default CMS 3.4 (sebelumnya FIND YOUR NABE.)
        $response->assertSee('Kusumanegara', false);
        $response->assertSee('Demangan', false);
        $response->assertSee('Soragan', false);
        // Nama cabang berasal dari database (BranchSeeder), bukan Blade statis.
        $response->assertSee('Batikan', false);
        $response->assertSee('https://wa.me/6282375534060', false);
        $response->assertSee('https://wa.me/62895378125684', false);
        $response->assertSee('https://wa.me/62895320865084', false);
        $response->assertDontSee('WhatsApp segera hadir', false);
        $response->assertDontSee('WhatsApp Belum Dikonfigurasi', false);
        $response->assertDontSee('6281234567890');
    }

    public function test_storefront_menampilkan_empty_state_promo_setelah_seed_utama(): void
    {
        $this->seed(DatabaseSeeder::class);

        $response = $this->get('/')
            ->assertOk()
            ->assertSee('PROMO &amp; SPESIAL BULAN INI', false)
            ->assertSee('Belum ada promo yang aktif saat ini.');

        foreach ([
            'Diskon 20% Semua Menu Kopi',
            'Beli 2 Gratis 1',
            'Happy Hour 15.00–17.00',
            'Promo Akhir Pekan',
        ] as $dummyTitle) {
            $response->assertDontSee($dummyTitle);
        }

        $this->get(route('menu.index'))
            ->assertOk()
            ->assertDontSee('data-promo="Promo"', false);
    }

    public function test_landing_page_has_no_duplicate_sections(): void
    {
        $this->seed(DatabaseSeeder::class);

        $html = (string) $this->get('/')->getContent();

        foreach (['id="about"', 'id="gallery"', 'id="promo"', 'id="outlet"'] as $needle) {
            $this->assertSame(1, substr_count($html, $needle), "Section {$needle} muncul lebih dari sekali.");
        }
    }

    public function test_storefront_dan_halaman_publik_memakai_foto_nabe_asli_tanpa_placeholder(): void
    {
        $this->seed(DatabaseSeeder::class);

        $expectedGalleryAssets = [
            'images/branches/kusumanegara.jpg',
            'images/branches/kusumanegara-night.jpg',
            'images/branches/phone/kusumanegara.avif',
            'images/branches/phone/kusumanegara-late.webp',
            'images/branches/wide/kusumanegara-3200.avif',
            'images/branches/wide/kusumanegara-night-2400.avif',
            'images/branches/wide/kusumanegara-late-2400.avif',
            'images/gallery/bar-kopi.webp',
            'images/gallery/w1600/dscf3424x.webp',
            'images/gallery/w1600/vy6_0532-1.webp',
            'images/gallery/meja-komunal.webp',
            'images/gallery/w1600/005-nabe-meandpartners.webp',
            'images/gallery/previews/005-nabe-meandpartners.webp',
            'images/gallery/w1600/008-nabe-meandpartners.webp',
        ];

        $homeResponse = $this->get('/')->assertOk()->assertDontSee('images/placeholders/', false);

        foreach ($expectedGalleryAssets as $assetPath) {
            $homeResponse->assertSee($assetPath, false);
            $this->assertFileExists(public_path($assetPath));
        }

        $this->get(route('menu.index'))
            ->assertOk()
            ->assertDontSee('images/placeholders/', false)
            ->assertSee('images/menu-cutout/', false);

        $this->get(route('reservation.status'))
            ->assertOk()
            ->assertDontSee('images/placeholders/', false);

        $this->assertDirectoryDoesNotExist(public_path('images/placeholders'));
    }
}
