<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Menu;
use App\Models\Promotion;
use App\Models\User;
use App\Services\QuotaService;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CapacitySlotSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\MenuSeeder;
use Database\Seeders\PromotionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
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

        // 60 menu resmi: 56 semua cabang x 4 + 3 khusus Soragan + Yakimeshi x 2 (issue #116).
        $this->assertEquals(229, Menu::count());
        $this->assertEquals(96, CapacitySlot::count());
        $this->assertEquals(0, Promotion::count());
    }

    public function test_urutan_migrasi_notification_logs_berada_setelah_reservations_untuk_mysql8(): void
    {
        // Pengecualian eksplisit PM (Hasbi1605, 8 Des 2026): migrasi
        // notification_logs boleh diganti namanya karena belum ada
        // database produksi; database lokal yang sudah menjalankan nama
        // lama wajib migrate:fresh. Tanpa pengecualian ini, AGENTS.md
        // melarang mengubah riwayat migrasi yang sudah ter-merge.
        $files = array_map('basename', glob(database_path('migrations/*.php')) ?: []);
        sort($files);

        $reservationsIndex = null;
        $notificationLogsIndex = null;

        foreach ($files as $idx => $file) {
            if (str_contains($file, 'create_reservations_table')) {
                $reservationsIndex = $idx;
            }
            if (str_contains($file, 'create_notification_logs_table')) {
                $notificationLogsIndex = $idx;
            }
        }

        $this->assertNotNull($reservationsIndex);
        $this->assertNotNull($notificationLogsIndex);
        $this->assertGreaterThan(
            $reservationsIndex,
            $notificationLogsIndex,
            'Migrasi notification_logs wajib berada setelah reservations agar FK MySQL 8 tidak gagal (Error 1824).'
        );

        // Pastikan rollback dan migrate ulang bersih tanpa bentrok urutan tabel.
        $this->artisan('migrate:rollback')->assertSuccessful();
        $this->artisan('migrate')->assertSuccessful();
    }

    public function test_migrasi_kolom_foto_cabang_rollback_dan_migrate_ulang_bersih(): void
    {
        $this->assertTrue(Schema::hasColumn('branches', 'image'));

        // Hanya migrasi penambah kolom foto cabang (106) yang di-rollback.
        $this->artisan('migrate:rollback', ['--path' => 'database/migrations/2026_12_15_000001_add_image_to_branches_table.php'])->assertSuccessful();
        $this->assertFalse(Schema::hasColumn('branches', 'image'));

        $this->artisan('migrate')->assertSuccessful();
        $this->assertTrue(Schema::hasColumn('branches', 'image'));
    }

    public function test_capacity_slot_seeder_idempoten_menyediakan_slot_hari_ini_dan_tidak_menimpa_edit_admin(): void
    {
        $this->seed(BranchSeeder::class);
        $this->seed(CapacitySlotSeeder::class);

        $this->assertSame(96, CapacitySlot::count());

        $today = now()->format('Y-m-d');
        $this->assertSame(12, CapacitySlot::whereDate('date', $today)->count());

        $edited = CapacitySlot::firstOrFail();
        $edited->update(['max_quota' => 45, 'estimated_walk_in' => 8]);

        // Re-run harus idempoten dan mempertahankan perubahan kuota admin.
        $this->seed(CapacitySlotSeeder::class);

        $this->assertSame(96, CapacitySlot::count());
        $this->assertSame(45, $edited->fresh()->max_quota);
        $this->assertSame(8, $edited->fresh()->estimated_walk_in);
    }

    public function test_branch_dan_menu_seeder_tidak_menimpa_perubahan_admin(): void
    {
        $this->seed(BranchSeeder::class);
        $this->seed(MenuSeeder::class);

        $branch = Branch::where('name', 'Nabe Coffee Kusumanegara')->firstOrFail();
        $this->assertSame('images/branches/kusumanegara.jpg', $branch->image);
        $branch->update([
            'telegram_chat_id' => '-1001234567890',
            'pic_email' => 'pic-kusumanegara@nabe.coffee',
            'maps_url' => 'https://maps.google.com/?q=nabe-kusumanegara',
            // Foto yang sudah diganti admin tidak boleh ditimpa seeder.
            'image' => 'images/branches/demangan.jpg',
        ]);

        $menu = Menu::where('branch_id', $branch->id)->where('name', 'Affogato')->firstOrFail();
        $menu->update([
            'price' => 31000,
            'is_available' => false,
            'is_best_seller' => true,
        ]);

        $this->seed(BranchSeeder::class);
        $this->seed(MenuSeeder::class);

        $branch->refresh();
        $this->assertSame('-1001234567890', $branch->telegram_chat_id);
        $this->assertSame('pic-kusumanegara@nabe.coffee', $branch->pic_email);
        $this->assertSame('https://maps.google.com/?q=nabe-kusumanegara', $branch->maps_url);
        $this->assertSame('images/branches/demangan.jpg', $branch->image);

        // Kolom foto yang masih kosong diisi foto resmi saat seeder diulang.
        $branch->update(['image' => null]);
        $this->seed(BranchSeeder::class);
        $this->assertSame('images/branches/kusumanegara.jpg', $branch->fresh()->image);
        $this->assertSame(4, Branch::count());

        $menu->refresh();
        $this->assertSame(31000, (int) $menu->price);
        $this->assertFalse($menu->is_available);
        $this->assertTrue($menu->is_best_seller);
    }

    public function test_user_seeder_membaca_config_seeding_tanpa_env_langsung(): void
    {
        $this->seed(BranchSeeder::class);

        config()->set('seeding.owner_email', 'pm-owner@nabe.coffee');
        config()->set('seeding.owner_name', 'Owner Config');
        config()->set('seeding.owner_password', 'secret-pass-123');
        config()->set('seeding.branch_admin_password', 'admin-pass-123');

        $this->seed(UserSeeder::class);

        $this->assertDatabaseHas('users', [
            'email' => 'pm-owner@nabe.coffee',
            'name' => 'Owner Config',
            'role' => 'owner',
        ]);
        $this->assertSame(4, User::where('role', 'branch_admin')->count());
    }

    public function test_capacity_slot_menormalisasi_format_waktu_ke_detik_dan_cocok_dengan_quota_service(): void
    {
        $branch = Branch::factory()->create();
        $date = now()->addDay()->format('Y-m-d');

        $slot = CapacitySlot::create([
            'branch_id' => $branch->id,
            'date' => $date,
            'start_time' => '09:00',
            'end_time' => '12:00',
            'max_quota' => 25,
            'estimated_walk_in' => 5,
        ]);

        $this->assertSame('09:00:00', $slot->start_time);
        $this->assertSame('12:00:00', $slot->end_time);

        $availability = (new QuotaService)->checkBySlot($branch->id, $date, '09:00:00');
        $this->assertNotNull($availability);
        $this->assertSame(20, $availability['remaining_quota']);
    }

    public function test_format_jam_tutup_2359_dinormalisasi_menjadi_0000(): void
    {
        $this->assertSame('07.00–00.00', Branch::formatOperatingHours('07:00:00', '23:59:59'));
        $this->assertSame('09.00–22.00', Branch::formatOperatingHours('09:00:00', '22:00:00'));

        $branch = Branch::factory()->create([
            'opens_at' => '07:00:00',
            'closes_at' => '23:59:59',
        ]);

        $view = $this->blade('<x-branch-card :branch="$branch" />', ['branch' => $branch]);
        $view->assertSee('07.00–00.00');
        $view->assertDontSee('23.59');
    }

    public function test_daftar_menu_resmi_berjumlah_60_dengan_kategori_sistem_valid(): void
    {
        $items = MenuSeeder::officialMenus();

        $this->assertCount(60, $items);
        $this->assertCount(60, array_unique(array_column($items, 'name')));

        $counts = array_count_values(array_column($items, 'category'));
        $this->assertSame([
            'coffee' => 17,
            'non_coffee' => 20,
            'heavy_meal' => 15,
            'snack' => 8,
        ], $counts);

        foreach ($items as $item) {
            $this->assertContains($item['category'], Menu::CATEGORIES);
            $this->assertGreaterThan(0, $item['price']);
        }
    }

    public function test_menu_seeder_mengisi_60_menu_resmi_sesuai_cakupan_cabang_tanpa_dummy_factory(): void
    {
        $this->seed(BranchSeeder::class);
        $this->seed(MenuSeeder::class);

        $branches = Branch::all();
        $this->assertCount(4, $branches);

        // Cakupan cabang revisi issue #116: Soragan 60, Demangan 57,
        // Kusumanegara dan Batikan masing-masing 56.
        $expectedPerBranch = [
            'Nabe Coffee Soragan' => 60,
            'Nabe Coffee Demangan' => 57,
            'Nabe Coffee Kusumanegara' => 56,
            'Nabe Coffee Batikan' => 56,
        ];
        foreach ($branches as $branch) {
            $this->assertSame($expectedPerBranch[$branch->name], Menu::where('branch_id', $branch->id)->count());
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

        // Menu yang dihapus pada revisi issue #116 tidak lagi disemai.
        $this->assertDatabaseMissing('menus', ['name' => 'Additional Syrup']);

        // Tidak ada menu dummy acak dari MenuFactory pada seed utama.
        foreach (['Es Kopi Nabe', 'V60 Arabika', 'Nasi Goreng Nabe', 'Roti Bakar Coklat'] as $dummyName) {
            $this->assertDatabaseMissing('menus', ['name' => $dummyName]);
        }

        // Re-running seeder tetap idempoten.
        $this->seed(MenuSeeder::class);
        $this->assertSame(229, Menu::count());
    }

    public function test_foto_menu_resmi_yang_dirujuk_merupakan_aset_menu_drive_yang_ada(): void
    {
        $this->seed(BranchSeeder::class);
        $this->seed(MenuSeeder::class);

        $branch = Branch::firstOrFail();
        $menus = Menu::where('branch_id', $branch->id)->get();

        $withPhoto = $menus->filter(fn (Menu $menu) => $menu->photo !== null);
        $withoutPhoto = $menus->filter(fn (Menu $menu) => $menu->photo === null);

        // Cabang pertama (Kusumanegara) memuat 56 menu; hanya Yakitori
        // yang belum berfoto (menunggu foto susulan Nabe, issue #116).
        $this->assertCount(55, $withPhoto);
        $this->assertCount(1, $withoutPhoto);

        foreach ($withPhoto as $menu) {
            $this->assertStringStartsWith('images/menu-drive/', $menu->photo);
            $this->assertFileExists(public_path($menu->photo));
        }

        // Contoh menu yang terpetakan dan belum terpetakan di manifest.
        $affogato = $menus->firstWhere('name', 'Affogato');
        $this->assertSame('images/menu-drive/affogato.jpg', $affogato?->photo);

        $ramu = $menus->firstWhere('name', 'Ramu');
        $this->assertSame('images/menu-drive/ramu.jpg', $ramu?->photo);

        $this->assertSame(
            ['Yakitori'],
            $withoutPhoto->pluck('name')->sort()->values()->all(),
        );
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
