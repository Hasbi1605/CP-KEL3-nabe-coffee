<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Menu;
use App\Models\Promotion;
use App\Models\User;
use Database\Seeders\BranchSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\MenuSeeder;
use Database\Seeders\PromotionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_mengisi_data_awal_sesuai_ketentuan(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertEquals(4, Branch::count());
        $this->assertEquals(1, User::where('role', 'owner')->count());

        $admins = User::where('role', 'branch_admin')->get();
        $this->assertCount(4, $admins);
        foreach ($admins as $admin) {
            $this->assertNotNull($admin->branch_id);
        }

        $this->assertEquals(320, Menu::count());
        $this->assertEquals(28, CapacitySlot::count());
        $this->assertEquals(0, Promotion::count());
    }

    public function test_daftar_menu_resmi_berjumlah_80_dengan_kategori_sistem_valid(): void
    {
        $items = MenuSeeder::officialMenus();

        $this->assertCount(80, $items);
        $this->assertCount(80, array_unique(array_column($items, 'name')));

        $counts = array_count_values(array_column($items, 'category'));
        $this->assertSame([
            'coffee' => 26,
            'non_coffee' => 28,
            'heavy_meal' => 15,
            'snack' => 11,
        ], $counts);

        foreach ($items as $item) {
            $this->assertContains($item['category'], Menu::CATEGORIES);
            $this->assertGreaterThan(0, $item['price']);
        }
    }

    public function test_menu_seeder_mengisi_80_menu_resmi_per_cabang_tanpa_dummy_factory(): void
    {
        $this->seed(BranchSeeder::class);
        $this->seed(MenuSeeder::class);

        $branches = Branch::all();
        $this->assertCount(4, $branches);

        foreach ($branches as $branch) {
            $this->assertSame(80, Menu::where('branch_id', $branch->id)->count());
        }

        // Harga basis dan keterangan varian dipertahankan dari dokumen sumber.
        $ramu = Menu::where('name', 'Ramu')->firstOrFail();
        $this->assertSame('coffee', $ramu->category);
        $this->assertSame(27000, (int) $ramu->price);
        $this->assertContains('Varian: R 27000 / L 32000', $ramu->tags);

        $cappuccino = Menu::where('name', 'Cappuccino')->firstOrFail();
        $this->assertSame(22000, (int) $cappuccino->price);
        $this->assertContains('Varian: Hot/Ice R 22000 / 24000; Ice L 28000', $cappuccino->tags);

        $sambalMatah = Menu::where('name', 'Rice Bowl Sambal Matah (Chicken/Beef)')->firstOrFail();
        $this->assertSame('heavy_meal', $sambalMatah->category);
        $this->assertSame(32000, (int) $sambalMatah->price);
        $this->assertContains('Varian: Chicken 32000 / Beef 35000', $sambalMatah->tags);

        $syrup = Menu::where('name', 'Additional Syrup')->firstOrFail();
        $this->assertSame(4000, (int) $syrup->price);

        // Tidak ada menu dummy acak dari MenuFactory pada seed utama.
        foreach (['Es Kopi Nabe', 'V60 Arabika', 'Nasi Goreng Nabe', 'Roti Bakar Coklat'] as $dummyName) {
            $this->assertDatabaseMissing('menus', ['name' => $dummyName]);
        }

        // Re-running seeder tetap idempoten.
        $this->seed(MenuSeeder::class);
        $this->assertSame(320, Menu::count());
    }

    public function test_foto_menu_resmi_yang_dirujuk_merupakan_aset_menu_drive_yang_ada(): void
    {
        $this->seed(BranchSeeder::class);
        $this->seed(MenuSeeder::class);

        $branch = Branch::firstOrFail();
        $menus = Menu::where('branch_id', $branch->id)->get();

        $withPhoto = $menus->filter(fn (Menu $menu) => $menu->photo !== null);
        $withoutPhoto = $menus->filter(fn (Menu $menu) => $menu->photo === null);

        $this->assertCount(39, $withPhoto);
        $this->assertCount(41, $withoutPhoto);

        foreach ($withPhoto as $menu) {
            $this->assertStringStartsWith('images/menu-drive/', $menu->photo);
            $this->assertFileExists(public_path($menu->photo));
        }

        // Contoh menu yang terpetakan dan belum terpetakan di manifest.
        $affogato = $menus->firstWhere('name', 'Affogato');
        $this->assertSame('images/menu-drive/affogato.jpg', $affogato?->photo);

        $ramu = $menus->firstWhere('name', 'Ramu');
        $this->assertNull($ramu?->photo);
    }

    public function test_dokumentasi_menu_resmi_mempertahankan_varian_harga_sumber(): void
    {
        $doc = file_get_contents(base_path('docs/daftar-menu-resmi.md'));
        $this->assertIsString($doc);
        $this->assertStringContainsString('R 27000 / L 32000', $doc);
        $this->assertStringContainsString('Hot/Ice R 22000 / 24000; Ice L 28000', $doc);
        $this->assertStringContainsString('Chicken 32000 / Beef 35000', $doc);
    }

    public function test_promotion_seeder_tidak_membuat_promo_dummy_factory_saat_promo_resmi_belum_ada(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(PromotionSeeder::class);

        $this->assertSame([], PromotionSeeder::officialPromotions());
        $this->assertSame(0, Promotion::count());

        foreach ([
            'Diskon 20% Semua Menu Kopi',
            'Beli 2 Gratis 1',
            'Happy Hour 15.00–17.00',
            'Promo Akhir Pekan',
        ] as $dummyTitle) {
            $this->assertDatabaseMissing('promotions', ['title' => $dummyTitle]);
        }
    }
}
