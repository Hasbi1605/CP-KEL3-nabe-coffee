<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Menu;
use App\Models\Promotion;
use App\Models\User;
use Database\Seeders\BranchSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class VisualPolishAndA11yTest extends TestCase
{
    use RefreshDatabase;

    public function test_beranda_bebas_simbol_ascii_rusak_dan_memakai_branch_card_google_maps(): void
    {
        $this->seed(BranchSeeder::class);

        $response = $this->get('/');

        $response->assertOk();
        $response->assertDontSee('&empty;', false);
        $response->assertDontSee('&starf;', false);
        $response->assertDontSee('23.59');

        // Hero "with Nabe." memakai font tulisan tangan dengan kapitalisasi normal (8.1).
        $response->assertSee('font-hand normal-case', false);

        // Hero bersih dari teks noise (issue #118); eyebrow tetap tampil tanpa kota.
        // Catatan: caption foto section #about ("FOTO SUASANA NABE · JOGJA") di luar scope hero dan tetap ada,
        // jadi yang di-assert tidak muncul adalah badge hero persisnya.
        $response->assertDontSee('FOTO SUASANA &middot; NABE COFFEE', false);
        $response->assertDontSee('04 CABANG AKTIF', false);
        $response->assertDontSee('YOUR EVERYDAY HAPPY PLACE &middot; YOGYAKARTA', false);
        $response->assertSee('YOUR EVERYDAY HAPPY PLACE', false);

        // Hero memakai pasangan foto siang dan malam yang sama sudutnya (8.1).
        $response->assertSeeInOrder(['images/branches/kusumanegara.jpg', 'images/branches/kusumanegara-night.jpg', 'hero-night'], false);
        $response->assertDontSee('brightness-75', false);

        // Tautan jelajah menuju cerita Nabe.
        $response->assertSee('href="#about"', false);
        $response->assertSee('Jelajahi Nabe ↓');
        $response->assertSee('<section id="about"', false);
        $response->assertSee('href="'.route('menu.index').'"', false);
        // Hero tanpa tombol; reservasi dan menu dibuka dari header (permintaan PM).
        $hero = Str::betweenFirst($response->getContent(), 'data-hero', '</section>');
        $this->assertStringNotContainsString(route('reservation.create'), $hero);
        $this->assertStringNotContainsString(route('menu.index'), $hero);

        // Section #outlet mengintegrasikan <x-branch-card> dengan embed Google Maps.
        $response->assertSee('Peta Lokasi Google Maps', false);
        $response->assertSee('output=embed', false);
        $response->assertSee('Reservasi di Cabang Ini', false);

        // Tag <div ...> dan </div> di welcome.blade.php seimbang (tidak ada ekstra </div>).
        $welcomeSource = (string) file_get_contents(resource_path('views/welcome.blade.php'));
        $openDivs = preg_match_all('/<div\b/i', $welcomeSource);
        $closeDivs = preg_match_all('/<\/div>/i', $welcomeSource);
        $this->assertSame($openDivs, $closeDivs, 'Tag <div> dan </div> di welcome.blade.php harus seimbang.');
    }

    public function test_footer_publik_membaca_cabang_utama_secara_dinamis_dari_database(): void
    {
        Branch::factory()->create([
            'name' => 'Nabe Coffee Kusumanegara',
            'address' => 'Jl. Kusumanegara No.11, Semaki, Umbulharjo, Kota Yogyakarta 55166',
            'opens_at' => '07:00:00',
            'closes_at' => '23:59:59',
            'admin_whatsapp' => '62895320865084',
        ]);

        $soragan = Branch::factory()->create([
            'name' => 'Nabe Coffee Soragan',
            'address' => 'Jl. Soragan No.29, Ngestiharjo, Kasihan, Bantul 55184',
            'opens_at' => '07:00:00',
            'closes_at' => '23:59:59',
            'admin_whatsapp' => '6282375534060',
        ]);

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('Cabang Utama (Soragan)');
        $response->assertSee('Jl. Soragan No.29, Ngestiharjo, Kasihan, Bantul 55184');
        $response->assertSee('Buka setiap hari · 07.00 – 00.00 WIB');
        $response->assertSee('+62 823-7553-4060');
        $response->assertSee('https://wa.me/6282375534060?text=Halo%20Nabe%20Coffee%20Soragan', false);
        $response->assertDontSee('Cabang Utama (Kusumanegara)');
        $this->assertNotNull($soragan->id);
    }

    public function test_halaman_reservasi_pakai_stepper_mobile_rapi_dan_svg_radio(): void
    {
        $branch = Branch::factory()->create([
            'name' => 'Nabe Coffee Kusumanegara',
            'opens_at' => '07:00:00',
            'closes_at' => '23:59:59',
        ]);
        $normalBranch = Branch::factory()->create([
            'name' => 'Nabe Coffee Soragan',
            'opens_at' => '09:00:00',
            'closes_at' => '22:00:00',
        ]);

        $response = $this->get(route('reservation.create', ['branch' => $branch->id]));

        $response->assertOk();
        $response->assertSee('reservation-progress grid grid-cols-6', false);
        $response->assertSee('aria-label="Langkah 1 dari 6, Cabang"', false);
        $response->assertSee('id="step-heading" tabindex="-1"', false);
        $response->assertSee('aria-current="step"', false);
        $response->assertDontSee('◉');
        $response->assertSee('data-branch-radio-dot', false);
        $response->assertSee('aria-pressed="true"', false);
        $response->assertSee('07.00–00.00 WIB');
        $response->assertSee('09.00–22.00 WIB');
        $response->assertDontSee('23.59');
        $this->assertNotNull($normalBranch->id);
    }

    public function test_daftar_dan_detail_cabang_admin_menormalisasi_jam_tutup_tengah_malam(): void
    {
        $owner = User::factory()->owner()->create([
            'two_factor_secret' => 'SECRET',
            'two_factor_confirmed_at' => now(),
        ]);
        $midnightBranch = Branch::factory()->create([
            'name' => 'Nabe Coffee Kusumanegara',
            'opens_at' => '07:00:00',
            'closes_at' => '23:59:59',
        ]);
        $regularBranch = Branch::factory()->create([
            'name' => 'Nabe Coffee Soragan',
            'opens_at' => '09:00:00',
            'closes_at' => '22:00:00',
        ]);

        $this->actingAs($owner)
            ->withSession(['two_factor.passed' => true])
            ->get(route('admin.branches.index'))
            ->assertOk()
            ->assertSee('07:00–00:00')
            ->assertSee('09:00–22:00')
            ->assertDontSee('23:59');

        $this->actingAs($owner)
            ->withSession(['two_factor.passed' => true])
            ->get(route('admin.branches.show', $midnightBranch))
            ->assertOk()
            ->assertSee('07:00–00:00')
            ->assertDontSee('23:59');

        $this->actingAs($owner)
            ->withSession(['two_factor.passed' => true])
            ->get(route('admin.branches.show', $regularBranch))
            ->assertOk()
            ->assertSee('09:00–22:00');
    }

    public function test_katalog_menu_tidak_memakai_role_tablist_invalid_pada_tautan(): void
    {
        $branch = Branch::factory()->create();
        Menu::factory()->create(['branch_id' => $branch->id, 'is_available' => true]);

        $response = $this->get(route('menu.index'));

        $response->assertOk();
        $response->assertDontSee('role="tablist"', false);
        $response->assertSee('<nav class="mt-3 flex gap-2 overflow-x-auto py-2" aria-label="Kategori menu">', false);
        $response->assertSee('aria-current="page"', false);
    }

    public function test_form_admin_memperbaiki_hidden_best_seller_rel_noopener_dan_alamat_nullable(): void
    {
        $owner = User::factory()->owner()->create([
            'two_factor_secret' => 'SECRET',
            'two_factor_confirmed_at' => now(),
        ]);
        $branch = Branch::factory()->create();
        $menu = Menu::factory()->create([
            'branch_id' => $branch->id,
            'is_best_seller' => true,
            'is_available' => true,
        ]);
        $promotion = Promotion::create([
            'title' => 'Promo Uji',
            'description' => 'Deskripsi uji',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(5),
            'branch_id' => $branch->id,
            'banner' => 'promotions/test-banner.jpg',
        ]);

        $this->actingAs($owner)
            ->withSession(['two_factor.passed' => true])
            ->get(route('admin.menus.edit', $menu))
            ->assertOk()
            ->assertSee('<input type="hidden" name="is_best_seller" value="0">', false);

        // Memastikan uncheck is_best_seller (hidden input 0) tersimpan false ke DB.
        $this->actingAs($owner)
            ->withSession(['two_factor.passed' => true])
            ->put(route('admin.menus.update', $menu), [
                'branch_id' => $branch->id,
                'name' => $menu->name,
                'category' => $menu->category,
                'price' => $menu->price,
                'is_available' => '1',
                'is_best_seller' => '0',
            ])
            ->assertRedirect(route('admin.menus.show', $menu));

        $this->assertFalse((bool) $menu->fresh()->is_best_seller);

        $this->actingAs($owner)
            ->withSession(['two_factor.passed' => true])
            ->get(route('admin.promotions.edit', $promotion))
            ->assertOk()
            ->assertSee('target="_blank" rel="noopener noreferrer"', false);

        $this->actingAs($owner)
            ->withSession(['two_factor.passed' => true])
            ->get(route('admin.branches.create'))
            ->assertOk()
            ->assertSee('Alamat (opsional)')
            ->assertDontSee('<textarea id="address" name="address" rows="3" required', false);
    }

    public function test_panah_dropdown_select_global_berjarak_dari_border_dan_tombol_filter_menu_sejajar(): void
    {
        $css = (string) file_get_contents(resource_path('css/app.css'));

        // Rule global <select> (issue #124): panah native dimatikan, chevron
        // kustom berjarak 12px dari border kanan, ruang teks kanan 40px.
        $this->assertStringContainsString('select:not([multiple]):not([size])', $css);
        $this->assertStringContainsString('-webkit-appearance: none;', $css);
        $this->assertStringContainsString('appearance: none;', $css);
        $this->assertStringContainsString('background-position: right 0.75rem center;', $css);
        $this->assertStringContainsString('background-size: 1rem 1rem;', $css);
        $this->assertStringContainsString('padding-inline-end: 2.5rem;', $css);
        $this->assertStringContainsString('select:not([multiple]):not([size]):disabled', $css);

        // Tombol Terapkan Filter setinggi input/dropdown di sebelahnya (46px).
        $response = $this->get(route('menu.index'));
        $response->assertOk();
        $response->assertSee('inline-flex h-[46px] items-center justify-center rounded-[5px] bg-primary px-5', false);
        $response->assertDontSee('min-h-11 rounded-[5px] bg-primary px-5', false);
    }

    public function test_css_tidak_menduplikasi_font_face_fokus_keyboard_tidak_dimatikan_dan_aset_usang_bersih(): void
    {
        $css = (string) file_get_contents(resource_path('css/app.css'));
        $this->assertSame(8, substr_count($css, '@font-face'), 'app.css harus memuat tepat 8 deklarasi @font-face tanpa duplikat.');
        $this->assertStringContainsString(':focus-visible', $css);

        $viewFiles = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(resource_path('views'))
        );

        foreach ($viewFiles as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $content = (string) file_get_contents($file->getPathname());
                $this->assertStringNotContainsString(
                    'focus:outline-none',
                    $content,
                    'File view tidak boleh mematikan fokus keyboard global: '.$file->getPathname()
                );
            }
        }

        // Placeholder stok lama di public/images/menu tetap dibersihkan; 4 foto resmi tampak luar cabang tersedia.
        foreach (['kusumanegara.jpg', 'demangan.jpg', 'soragan.jpg', 'batikan.jpg'] as $branchPhoto) {
            $this->assertFileExists(public_path('images/branches/'.$branchPhoto));
        }
        $this->assertFileDoesNotExist(public_path('images/menu/1484723091739-30a097e8f929.jpg'));
    }

    public function test_signature_cutouts_have_transparent_corners_and_a_visible_center(): void
    {
        foreach (['nabe', 'honey', 'aren', 'salted-caramel'] as $flavor) {
            $path = public_path("images/signature/eskopsu-{$flavor}.webp");
            $this->assertFileExists($path);
            $this->assertSame([900, 900, IMAGETYPE_WEBP], array_slice(getimagesize($path), 0, 3));

            // VP8X feature flags include alpha, even on PHP installations without GD.
            $header = file_get_contents($path, false, null, 12, 9);
            $this->assertStringStartsWith('VP8X', $header);
            $this->assertSame(0x10, ord($header[8]) & 0x10, $flavor);
            if (function_exists('imagecreatefromwebp')) {
                $image = imagecreatefromwebp($path);
                $this->assertNotFalse($image);
                foreach ([[0, 0], [899, 0], [0, 899], [899, 899]] as [$x, $y]) {
                    $this->assertSame(127, imagecolorat($image, $x, $y) >> 24, $flavor);
                }
                $this->assertSame(0, imagecolorat($image, 450, 450) >> 24, $flavor);
            }
        }
    }
}
