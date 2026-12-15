<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Menu;
use App\Models\Promotion;
use App\Models\User;
use Database\Seeders\BranchSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

        // Kapitalisasi hero "with Nabe." tetap normal-case dan caption berada di atas overlay.
        $response->assertSee('font-sans font-medium normal-case', false);
        $response->assertSee('FOTO SUASANA &middot; NABE COFFEE', false);
        $response->assertSee('z-20 pointer-events-none', false);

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
        $branch = Branch::factory()->create([
            'name' => 'Nabe Coffee Kusumanegara',
            'address' => 'Jl. Kusumanegara Baru No. 88, Yogyakarta',
            'opens_at' => '08:00:00',
            'closes_at' => '23:59:00',
            'admin_whatsapp' => '62895320865084',
        ]);

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('Cabang Utama (Kusumanegara)');
        $response->assertSee('Jl. Kusumanegara Baru No. 88, Yogyakarta');
        $response->assertSee('Buka setiap hari · 08.00 – 00.00 WIB');
        $response->assertSee('https://wa.me/62895320865084', false);
        $this->assertNotNull($branch->id);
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
        $response->assertSee('grid-cols-2 sm:grid-cols-3 lg:grid-cols-6', false);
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
        $response->assertSee('<nav class="mt-7 flex gap-2 overflow-x-auto pb-2" aria-label="Kategori menu">', false);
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
}
