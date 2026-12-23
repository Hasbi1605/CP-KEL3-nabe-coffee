<?php

namespace Tests\Feature\Menu;

use App\Models\Branch;
use App\Models\Menu;
use App\Models\Promotion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MenuCatalogBackendTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_reads_menus_from_database_not_dummy(): void
    {
        $branch = Branch::factory()->create(['name' => 'Nabe Coffee Kusumanegara']);
        $menu = Menu::factory()->create([
            'branch_id' => $branch->id,
            'name' => 'Menu Dari Database Unik',
            'category' => 'coffee',
            'price' => 17000,
            'is_available' => true,
            'is_best_seller' => true,
        ]);
        Menu::factory()->create([
            'branch_id' => $branch->id,
            'name' => 'Menu Tidak Tersedia Unik',
            'category' => 'coffee',
            'price' => 17000,
            'is_available' => false,
        ]);

        $this->assertSame('coffee', $menu->category);
        $this->assertSame('Kopi', $menu->toCatalogArray()['category']);

        $this->get('/menu')
            ->assertOk()
            ->assertSee('Menu Dari Database Unik')
            ->assertSee('Terlaris')
            ->assertDontSee('Menu Tidak Tersedia Unik')
            ->assertDontSee('Eskopsu Lait');
    }

    public function test_catalog_filters_by_category_price_branch_and_search(): void
    {
        $branchA = Branch::factory()->create(['name' => 'Cabang A']);
        $branchB = Branch::factory()->create(['name' => 'Cabang B']);

        Menu::factory()->create(['branch_id' => $branchA->id, 'name' => 'Kopi Murah A', 'category' => 'coffee', 'price' => 12000]);
        Menu::factory()->create(['branch_id' => $branchA->id, 'name' => 'Kopi Mahal A', 'category' => 'coffee', 'price' => 45000]);
        Menu::factory()->create(['branch_id' => $branchA->id, 'name' => 'Camilan A', 'category' => 'snack', 'price' => 15000]);
        Menu::factory()->create(['branch_id' => $branchB->id, 'name' => 'Kopi Cabang B', 'category' => 'coffee', 'price' => 13000]);

        $this->get('/menu?category=coffee&max_price=20000&branch_id='.$branchA->id)
            ->assertOk()
            ->assertSee('Kopi Murah A')
            ->assertDontSee('Kopi Mahal A')
            ->assertDontSee('Camilan A')
            ->assertDontSee('Kopi Cabang B');

        $this->get('/menu?search='.urlencode('Camilan A'))
            ->assertOk()
            ->assertSee('Camilan A')
            ->assertDontSee('Kopi Murah A');
    }

    public function test_catalog_marks_promo_when_active_promotion_exists(): void
    {
        $branch = Branch::factory()->create();
        Menu::factory()->create(['branch_id' => $branch->id, 'name' => 'Menu Promo Unik', 'category' => 'coffee']);
        Promotion::factory()->create([
            'branch_id' => null,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDay(),
        ]);

        $this->get('/menu')
            ->assertOk()
            ->assertSee('Menu Promo Unik')
            ->assertSee('Promo');

        // Promo yang sudah lewat tidak menandai menu.
        Promotion::query()->delete();
        Promotion::factory()->create([
            'branch_id' => null,
            'starts_at' => now()->subDays(10),
            'ends_at' => now()->subDay(),
        ]);

        $this->get('/menu')->assertOk()->assertDontSee('>Promo<', false);
    }

    public function test_catalog_rejects_invalid_filter_values(): void
    {
        Branch::factory()->create();

        $this->get('/menu?category=kategori-ngawur')->assertSessionHasErrors('category');
        $this->get('/menu?branch_id=999999')->assertSessionHasErrors('branch_id');
    }

    public function test_catalog_deduplicates_across_branches_shows_empty_state_and_clean_public_copy(): void
    {
        $branchA = Branch::factory()->create(['name' => 'Nabe Coffee A']);
        $branchB = Branch::factory()->create(['name' => 'Nabe Coffee B']);
        // Label cabang hanya tampil bila menunya tidak ada di semua cabang.
        $branchC = Branch::factory()->create(['name' => 'Nabe Coffee C']);

        Menu::factory()->create([
            'branch_id' => $branchA->id,
            'name' => 'Signature Latte',
            'category' => 'coffee',
            'price' => 35000,
            'photo' => 'images/menu-drive/affogato.jpg',
        ]);
        Menu::factory()->create([
            'branch_id' => $branchB->id,
            'name' => 'Signature Latte',
            'category' => 'coffee',
            'price' => 35000,
            'photo' => 'menus/uploaded-latte.jpg',
        ]);

        // Semua cabang: deduplikasi 1 kartu unik, tampil label cabang, harga hingga Rp50.000, tanpa teks internal.
        $response = $this->get('/menu');
        $response->assertOk()
            ->assertSee('Signature Latte')
            ->assertSee('Tersedia di 2 cabang')
            ->assertSee('Sampai Rp50.000')
            ->assertSee('loading="lazy"', false)
            ->assertDontSee('(tugas 3.4)')
            ->assertDontSee('Tombol belum terhubung ke reservasi.')
            ->assertDontSee('src=""', false)
            ->assertSee(route('menu.index'), false)
            ->assertSee(route('reservation.status'), false)
            ->assertDontSee('/#menu', false);

        $this->assertSame(1, substr_count($response->getContent(), 'data-menu-card'));

        Menu::factory()->create(['branch_id' => $branchC->id, 'name' => 'Signature Latte', 'category' => 'coffee', 'price' => 35000]);
        $this->get('/menu')->assertOk()->assertDontSee('Tersedia di 3 cabang');

        // Pencarian server-side kosong: empty state langsung tampil (tanpa class hidden).
        $emptyResponse = $this->get('/menu?search=TIDAKADA999');
        $emptyResponse->assertOk()
            ->assertSee('Menu belum tersedia')
            ->assertDontSee('id="menu-empty-state" class="hidden', false);
    }

    public function test_menu_photo_url_resolves_seed_and_uploaded_storage_paths_symmetrically(): void
    {
        $branch = Branch::factory()->create();
        $seeded = Menu::factory()->create([
            'branch_id' => $branch->id,
            'name' => 'Menu Seeded',
            'photo' => 'images/menu-drive/affogato.jpg',
        ]);
        $uploaded = Menu::factory()->create([
            'branch_id' => $branch->id,
            'name' => 'Menu Uploaded',
            'photo' => 'menus/custom-upload.jpg',
        ]);

        $this->assertStringEndsWith('/images/menu-drive/affogato.jpg', (string) $seeded->photoUrl());
        $this->assertStringEndsWith('/storage/menus/custom-upload.jpg', (string) $uploaded->photoUrl());

        // Storefront memakai versi tanpa latar untuk foto resmi dan foto apa adanya untuk unggahan admin.
        $this->get('/menu?branch_id='.$branch->id)
            ->assertOk()
            ->assertSee('/images/menu-cutout/affogato.webp', false)
            ->assertSee('/storage/menus/custom-upload.jpg', false);

        // Panel admin juga menampilkan kedua URL dengan benar (tidak lagi /storage/images/...).
        $owner = User::factory()->owner()->create([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);

        $this->actingAs($owner)
            ->withSession(['two_factor.passed' => true])
            ->get(route('admin.menus.index'))
            ->assertOk()
            ->assertSee('/images/menu-drive/affogato.jpg', false)
            ->assertSee('/storage/menus/custom-upload.jpg', false)
            ->assertDontSee('/storage/images/menu-drive/', false);
    }

    public function test_catalog_price_filter_options_are_relevant_and_filter_accurately(): void
    {
        $branch = Branch::factory()->create();
        Menu::factory()->create(['branch_id' => $branch->id, 'name' => 'Menu Dua Puluh Lima Ribu', 'price' => 25000]);
        Menu::factory()->create(['branch_id' => $branch->id, 'name' => 'Menu Dua Puluh Enam Ribu', 'price' => 26000]);

        $this->get('/menu')
            ->assertOk()
            ->assertSee('Sampai Rp20.000')
            ->assertSee('Sampai Rp25.000')
            ->assertSee('Sampai Rp30.000')
            ->assertSee('Sampai Rp40.000')
            ->assertSee('Sampai Rp50.000')
            ->assertDontSee('Sampai Rp15.000')
            ->assertSee('Reset filter')
            ->assertSee('2 menu ditemukan')
            ->assertDontSee('Badge Promo hanya tampil pada menu dengan promo aktif.');

        $this->get('/menu?max_price=25000')
            ->assertOk()
            ->assertSee('Menu Dua Puluh Lima Ribu')
            ->assertDontSee('Menu Dua Puluh Enam Ribu');
    }

    public function test_catalog_variant_label_is_formatted_for_size_temperature_and_protein(): void
    {
        $branch = Branch::factory()->create();

        $cases = [
            'Menu Ukuran Uji' => ['Varian: R 27000 / L 32000', 'R Rp27.000 / L Rp32.000'],
            'Menu Suhu Uji' => ['Varian: Hot/Ice R 22000 / 24000; Ice L 28000', 'Hot/Ice R Rp22.000 / Rp24.000; Ice L Rp28.000'],
            'Menu Protein Uji' => ['Varian: Chicken 32000 / Beef 35000', 'Chicken Rp32.000 / Beef Rp35.000'],
        ];

        foreach ($cases as $name => [$tag, $expectedVariant]) {
            $menu = Menu::factory()->create([
                'branch_id' => $branch->id,
                'name' => $name,
                'tags' => ['Kategori Uji', $tag],
            ]);

            $catalog = $menu->toCatalogArray();
            $this->assertSame($expectedVariant, $catalog['variant']);
            $this->assertStringNotContainsString($expectedVariant, $catalog['description']);
        }

        $this->get('/menu?branch_id='.$branch->id)
            ->assertOk()
            ->assertSee('Pilihan varian: R Rp27.000 / L Rp32.000')
            ->assertSee('Pilihan varian: Hot/Ice R Rp22.000 / Rp24.000; Ice L Rp28.000')
            ->assertSee('Pilihan varian: Chicken Rp32.000 / Beef Rp35.000');
    }

    public function test_catalog_shows_best_seller_and_promo_badges_together_when_both_active(): void
    {
        $branch = Branch::factory()->create();
        Menu::factory()->create([
            'branch_id' => $branch->id,
            'name' => 'Menu Badge Lengkap',
            'is_best_seller' => true,
        ]);
        Promotion::factory()->create([
            'branch_id' => $branch->id,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDay(),
        ]);

        $this->get('/menu?branch_id='.$branch->id)
            ->assertOk()
            ->assertSee('Menu Badge Lengkap')
            ->assertSee('bg-gold', false)
            ->assertSee('Terlaris')
            ->assertSee('bg-blush', false)
            ->assertSee('>Promo<', false);
    }
}
