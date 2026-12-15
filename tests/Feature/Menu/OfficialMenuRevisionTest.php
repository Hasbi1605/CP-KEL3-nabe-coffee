<?php

namespace Tests\Feature\Menu;

use App\Models\Branch;
use App\Models\Menu;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Services\Menu\MenuCatalogService;
use Database\Seeders\BranchSeeder;
use Database\Seeders\MenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Revisi daftar menu resmi 15 Des 2026 (issue #116): 20 menu dihapus,
 * 4 menu dibatasi cakupan cabangnya, dan re-seed aman terhadap histori
 * `reservation_items` (FK cascadeOnDelete).
 */
class OfficialMenuRevisionTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private const REMOVED_MENUS = [
        'Additional Syrup',
        "Chick'n Shrimp Rolls",
        'Gyoza',
        'Bright & Bitter',
        'Dancing Queen',
        'In Bloom',
        'Indigo',
        'Javantee',
        'Laguna',
        'Kumo Latte',
        'Little Joy',
        'Mango Juice',
        'Midnight Berry',
        'Ocean Pineapple',
        'Pandan Fumi',
        'Peachpop',
        'Sakuberry',
        'Soursop Juice',
        'Tofu Crispy',
        'Red Velvet (Flavored Latte)',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(BranchSeeder::class);
        $this->seed(MenuSeeder::class);
    }

    private function branch(string $name): Branch
    {
        return Branch::where('name', $name)->firstOrFail();
    }

    public function test_20_menu_yang_dihapus_tidak_muncul_di_katalog_publik(): void
    {
        $catalogNames = app(MenuCatalogService::class)
            ->catalog([], deduplicateAcrossBranches: true)
            ->pluck('name')
            ->all();

        foreach (self::REMOVED_MENUS as $name) {
            $this->assertNotContains($name, $catalogNames, "Menu {$name} seharusnya sudah dihapus dari katalog.");
            $this->assertDatabaseMissing('menus', ['name' => $name]);
        }

        $this->assertCount(60, $catalogNames);
    }

    public function test_menu_khusus_soragan_hanya_tersedia_di_soragan(): void
    {
        $soragan = $this->branch('Nabe Coffee Soragan');

        foreach (['Croffle', 'Katsudon', 'Lemongrass Tea'] as $name) {
            $records = Menu::where('name', $name)->get();

            $this->assertCount(1, $records, "Menu {$name} seharusnya hanya ada di satu cabang.");
            $this->assertSame($soragan->id, $records->first()->branch_id);
            $this->assertTrue($records->first()->is_available);
        }

        // Label pada tampilan Semua Cabang menyebut cabang tunggalnya.
        $catalog = app(MenuCatalogService::class)->catalog([], deduplicateAcrossBranches: true);
        foreach (['Croffle', 'Katsudon', 'Lemongrass Tea'] as $name) {
            $item = $catalog->firstWhere('name', $name);
            $this->assertNotNull($item);
            $this->assertSame('Nabe Coffee Soragan', $item['branch_label']);
            $this->assertSame(1, $item['branch_count']);
        }
    }

    public function test_yakimeshi_hanya_tersedia_di_soragan_dan_demangan(): void
    {
        $branchNames = Menu::where('name', 'Yakimeshi')
            ->with('branch')
            ->get()
            ->map(fn (Menu $menu): string => $menu->branch->name)
            ->sort()
            ->values()
            ->all();

        $this->assertSame(['Nabe Coffee Demangan', 'Nabe Coffee Soragan'], $branchNames);

        $item = app(MenuCatalogService::class)
            ->catalog([], deduplicateAcrossBranches: true)
            ->firstWhere('name', 'Yakimeshi');

        $this->assertNotNull($item);
        $this->assertSame('Tersedia di 2 cabang', $item['branch_label']);
        $this->assertSame(2, $item['branch_count']);
    }

    public function test_filter_per_cabang_dan_preorder_hanya_menampilkan_menu_cabang_terpilih(): void
    {
        $kusumanegara = $this->branch('Nabe Coffee Kusumanegara');
        $soragan = $this->branch('Nabe Coffee Soragan');

        $catalog = app(MenuCatalogService::class);

        $kusumanegaraNames = $catalog->catalog(['branch_id' => $kusumanegara->id])->pluck('name')->all();
        foreach (['Croffle', 'Katsudon', 'Lemongrass Tea', 'Yakimeshi'] as $name) {
            $this->assertNotContains($name, $kusumanegaraNames);
        }
        $this->assertCount(56, $kusumanegaraNames);

        $soraganNames = $catalog->catalog(['branch_id' => $soragan->id])->pluck('name')->all();
        foreach (['Croffle', 'Katsudon', 'Lemongrass Tea', 'Yakimeshi'] as $name) {
            $this->assertContains($name, $soraganNames);
        }
        $this->assertCount(60, $soraganNames);
    }

    public function test_jumlah_record_menu_per_cabang_sesuai_cakupan_baru(): void
    {
        $this->assertSame(229, Menu::count());
        $this->assertSame(60, Menu::where('branch_id', $this->branch('Nabe Coffee Soragan')->id)->count());
        $this->assertSame(57, Menu::where('branch_id', $this->branch('Nabe Coffee Demangan')->id)->count());
        $this->assertSame(56, Menu::where('branch_id', $this->branch('Nabe Coffee Kusumanegara')->id)->count());
        $this->assertSame(56, Menu::where('branch_id', $this->branch('Nabe Coffee Batikan')->id)->count());
    }

    public function test_red_velvet_dipertahankan_dengan_foto_latte_dan_flavored_latte_dihapus(): void
    {
        // Keputusan PM poin 22 (issue #116): Red Velvet (Flavored Latte)
        // dihapus, Red Velvet (Frappe, Rp28.000) dipertahankan di semua
        // cabang dengan foto red-velvet-latte.jpg (ralat PM).
        $this->assertDatabaseMissing('menus', ['name' => 'Red Velvet (Flavored Latte)']);

        $records = Menu::where('name', 'Red Velvet')->get();
        $this->assertCount(4, $records);
        foreach ($records as $record) {
            $this->assertSame('images/menu-drive/red-velvet-latte.jpg', $record->photo);
            $this->assertSame(28000, (int) $record->price);
            $this->assertTrue($record->is_available);
        }

        $catalogNames = app(MenuCatalogService::class)
            ->catalog([], deduplicateAcrossBranches: true)
            ->pluck('name')
            ->all();
        $this->assertContains('Red Velvet', $catalogNames);
        $this->assertNotContains('Red Velvet (Flavored Latte)', $catalogNames);
    }

    public function test_reseed_memperbarui_foto_lama_red_velvet_tanpa_menimpa_unggahan_owner(): void
    {
        $kusumanegara = $this->branch('Nabe Coffee Kusumanegara');
        $batikan = $this->branch('Nabe Coffee Batikan');

        // Simulasikan database lama: Red Velvet masih memakai foto lama
        // red-velvet-frape.jpg (dengan harga/tag kustom admin), dan satu
        // cabang sudah memakai unggahan manual Owner.
        Menu::where('branch_id', $kusumanegara->id)
            ->where('name', 'Red Velvet')
            ->firstOrFail()
            ->update([
                'photo' => 'images/menu-drive/red-velvet-frape.jpg',
                'price' => 30000,
                'tags' => ['Tag kustom admin'],
            ]);
        Menu::where('branch_id', $batikan->id)
            ->where('name', 'Red Velvet')
            ->firstOrFail()
            ->update(['photo' => 'menus/unggahan-owner-red-velvet.jpg']);

        $this->seed(MenuSeeder::class);

        $updated = Menu::where('branch_id', $kusumanegara->id)
            ->where('name', 'Red Velvet')
            ->firstOrFail();
        $this->assertSame('images/menu-drive/red-velvet-latte.jpg', $updated->photo);
        // Harga dan tag kustom admin tidak tertimpa seeder.
        $this->assertSame(30000, (int) $updated->price);
        $this->assertContains('Tag kustom admin', $updated->tags);

        $ownerUpload = Menu::where('branch_id', $batikan->id)
            ->where('name', 'Red Velvet')
            ->firstOrFail();
        $this->assertSame('menus/unggahan-owner-red-velvet.jpg', $ownerUpload->photo);
    }

    public function test_reseed_tidak_menghapus_histori_reservasi_menu_pensiun_dan_luar_cakupan(): void
    {
        $kusumanegara = $this->branch('Nabe Coffee Kusumanegara');
        $batikan = $this->branch('Nabe Coffee Batikan');

        // Simulasikan database lama sebelum revisi #116: menu pensiun dan
        // menu khusus cabang masih ada di cabang yang tidak lagi berlaku.
        $gyoza = Menu::factory()->create([
            'branch_id' => $kusumanegara->id,
            'name' => 'Gyoza',
            'is_available' => true,
        ]);
        $laguna = Menu::factory()->create([
            'branch_id' => $kusumanegara->id,
            'name' => 'Laguna',
            'is_available' => true,
        ]);
        $croffleKusumanegara = Menu::factory()->create([
            'branch_id' => $kusumanegara->id,
            'name' => 'Croffle',
            'is_available' => true,
        ]);
        $yakimeshiBatikan = Menu::factory()->create([
            'branch_id' => $batikan->id,
            'name' => 'Yakimeshi',
            'is_available' => true,
        ]);

        // Gyoza dan Croffle Kusumanegara sudah pernah dipakai pre-order.
        $reservation = Reservation::factory()->create(['branch_id' => $kusumanegara->id]);
        $gyozaItem = ReservationItem::create([
            'reservation_id' => $reservation->id,
            'menu_id' => $gyoza->id,
            'quantity' => 2,
            'unit_price' => 27000,
            'subtotal' => 54000,
        ]);
        $croffleItem = ReservationItem::create([
            'reservation_id' => $reservation->id,
            'menu_id' => $croffleKusumanegara->id,
            'quantity' => 1,
            'unit_price' => 25000,
            'subtotal' => 25000,
        ]);

        $this->seed(MenuSeeder::class);

        // Record berhistori dipertahankan tetapi dinonaktifkan, dan item
        // reservasi historisnya tidak ikut terhapus cascade.
        $this->assertDatabaseHas('menus', ['id' => $gyoza->id, 'is_available' => false]);
        $this->assertDatabaseHas('menus', ['id' => $croffleKusumanegara->id, 'is_available' => false]);
        $this->assertDatabaseHas('reservation_items', ['id' => $gyozaItem->id, 'menu_id' => $gyoza->id]);
        $this->assertDatabaseHas('reservation_items', ['id' => $croffleItem->id, 'menu_id' => $croffleKusumanegara->id]);

        // Record tanpa histori aman dihapus.
        $this->assertDatabaseMissing('menus', ['id' => $laguna->id]);
        $this->assertDatabaseMissing('menus', ['id' => $yakimeshiBatikan->id]);

        // Menu pensiun/luar cakupan yang dinonaktifkan tidak muncul di katalog.
        $catalogNames = app(MenuCatalogService::class)
            ->catalog([], deduplicateAcrossBranches: true)
            ->pluck('name')
            ->all();
        $this->assertNotContains('Gyoza', $catalogNames);
        $this->assertNotContains('Laguna', $catalogNames);

        // Menu khusus cabang di cabang yang benar tetap tersedia.
        $this->assertDatabaseHas('menus', [
            'branch_id' => $this->branch('Nabe Coffee Soragan')->id,
            'name' => 'Croffle',
            'is_available' => true,
        ]);
        $this->assertDatabaseHas('menus', [
            'branch_id' => $this->branch('Nabe Coffee Demangan')->id,
            'name' => 'Yakimeshi',
            'is_available' => true,
        ]);

        // Re-seed sekali lagi tetap idempoten: tidak ada record baru dan
        // histori tetap utuh.
        $countBefore = Menu::count();
        $this->seed(MenuSeeder::class);
        $this->assertSame($countBefore, Menu::count());
        $this->assertDatabaseHas('reservation_items', ['id' => $gyozaItem->id]);
    }
}
