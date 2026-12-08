<?php

namespace Tests\Feature\Menu;

use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Menu;
use App\Services\Reservation\PreorderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MenuPhotoFallbackTest extends TestCase
{
    use RefreshDatabase;

    public function test_menu_without_photo_returns_null_image_in_catalog_array(): void
    {
        $menu = Menu::factory()->create(['photo' => null]);

        $this->assertNull($menu->toCatalogArray()['image']);
    }

    public function test_menu_with_menu_drive_photo_returns_that_path(): void
    {
        $menu = Menu::factory()->create(['photo' => 'images/menu-drive/affogato.jpg']);

        $this->assertSame('images/menu-drive/affogato.jpg', $menu->toCatalogArray()['image']);
        $this->assertFileExists(public_path('images/menu-drive/affogato.jpg'));
    }

    public function test_preorder_service_returns_null_image_for_menu_without_photo(): void
    {
        $branch = Branch::factory()->create();
        $menu = Menu::factory()->create([
            'branch_id' => $branch->id,
            'photo' => null,
            'is_available' => true,
        ]);

        $result = (new PreorderService)->resolveAndValidateItems($branch->id, [$menu->id => 2]);

        $this->assertNull($result['items'][0]['image']);
    }

    public function test_preorder_service_returns_photo_path_when_menu_has_photo(): void
    {
        $branch = Branch::factory()->create();
        $menu = Menu::factory()->create([
            'branch_id' => $branch->id,
            'photo' => 'images/menu-drive/affogato.jpg',
            'is_available' => true,
        ]);

        $result = (new PreorderService)->resolveAndValidateItems($branch->id, [$menu->id => 1]);

        $this->assertSame('images/menu-drive/affogato.jpg', $result['items'][0]['image']);
    }

    public function test_catalog_page_has_no_stock_photo_for_menus_without_photo(): void
    {
        $branch = Branch::factory()->create();
        Menu::factory()->create([
            'branch_id' => $branch->id,
            'name' => 'Menu Tanpa Foto Unik',
            'is_available' => true,
        ]);

        $this->get('/menu')
            ->assertOk()
            ->assertSee('Menu Tanpa Foto Unik')
            ->assertSee('images/gallery/dscf3469x.jpg', false)
            ->assertDontSee('images/placeholders/', false)
            ->assertDontSee('1461023058943')
            ->assertSee('images/brand/logo-nabe-160.png', false);
    }

    public function test_reservation_create_page_has_no_stock_photo_for_menus_without_photo(): void
    {
        $branch = Branch::factory()->create();
        CapacitySlot::factory()->create([
            'branch_id' => $branch->id,
            'date' => now()->addDay()->toDateString(),
        ]);
        Menu::factory()->create([
            'branch_id' => $branch->id,
            'name' => 'Menu Preorder Tanpa Foto Unik',
            'is_available' => true,
        ]);

        $this->get(route('reservation.create', ['branch' => $branch->id]))
            ->assertOk()
            ->assertSee('Menu Preorder Tanpa Foto Unik')
            ->assertDontSee('1461023058943')
            ->assertSee('images/brand/logo-nabe-160.png', false);
    }

    public function test_manifest_official_photo_paths_exist_on_disk(): void
    {
        $manifest = file_get_contents(base_path('docs/manifest-aset-drive.md'));
        $this->assertNotFalse($manifest);

        preg_match_all('#public/images/[A-Za-z0-9_.\-/]+#', $manifest, $matches);
        $paths = array_values(array_unique($matches[0]));
        $this->assertNotEmpty($paths, 'Manifest tidak memuat path foto repo apa pun.');

        foreach ($paths as $path) {
            $this->assertFileExists(base_path($path), "Foto resmi dari manifest tidak ada di repo: {$path}");
        }
    }

    public function test_branch_card_without_image_has_no_unsplash_and_shows_neutral_logo(): void
    {
        $view = $this->blade('<x-branch-card :branch="$branch" />', ['branch' => [
            'name' => 'Nabe Coffee Tanpa Foto',
            'address' => 'Jl. Contoh No. 1, Yogyakarta',
            'hours' => '07.00–00.00',
            'admin_whatsapp' => null,
        ]]);

        $view->assertSee('Nabe Coffee Tanpa Foto');
        $view->assertDontSee('unsplash');
        $view->assertDontSee('images/branches/kusumanegara.jpg');
        $view->assertSee('images/brand/logo-nabe-480.png', false);
    }

    public function test_branch_card_without_branches_renders_no_static_branch(): void
    {
        $view = $this->blade('<x-branch-card />');

        $view->assertDontSee('Nabe Coffee Kusumanegara');
        $view->assertDontSee('unsplash');
    }
}
