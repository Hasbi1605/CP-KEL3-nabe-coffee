<?php

namespace Tests\Feature\Admin;

use App\Models\Branch;
use App\Models\Menu;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MenuPriceSyncTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, Menu> */
    private array $menus;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->withSession(['two_factor.passed' => true]);
        $this->actingAs(User::factory()->owner()->create([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]));

        foreach (['Satu', 'Dua', 'Tiga'] as $name) {
            $this->menus[] = Menu::factory()->create([
                'branch_id' => Branch::factory()->create(['name' => "Nabe Coffee {$name}"])->id,
                'name' => 'Kopi Uji', 'category' => 'coffee', 'price' => 20000,
                'tags' => ["Tag {$name}", 'Varian: R 20000 / L 24000'], 'is_best_seller' => false,
            ]);
        }
    }

    /** @return array<string, mixed> */
    private function data(array $extra = []): array
    {
        return [
            'branch_id' => $this->menus[0]->branch_id, 'name' => 'Kopi Uji', 'category' => 'coffee',
            'price' => 22000, 'tags' => 'Tag Baru, Varian: R 22000 / L 27000', 'is_available' => '1', ...$extra,
        ];
    }

    public function test_form_menampilkan_menu_bernama_sama_di_cabang_lain_tanpa_tercentang(): void
    {
        $other = Menu::factory()->create(['name' => 'Menu Lain']);

        $this->get(route('admin.menus.edit', $this->menus[0]))->assertOk()
            ->assertSee('Terapkan harga ini juga ke:')
            ->assertSee('name="apply_to[]" value="'.$this->menus[1]->id.'"', false)
            ->assertSee('name="apply_to[]" value="'.$this->menus[2]->id.'"', false)
            ->assertDontSee('name="apply_to[]" value="'.$this->menus[0]->id.'"', false)
            ->assertDontSee('name="apply_to[]" value="'.$other->id.'"', false)
            ->assertSee('Regular Rp20.000, Large Rp24.000');

        $html = (string) $this->get(route('admin.menus.edit', $this->menus[0]))->getContent();
        $this->assertDoesNotMatchRegularExpression('/name="apply_to\[\]"[^>]*\schecked/', $html);

        $this->get(route('admin.menus.edit', $other))->assertDontSee('Terapkan harga ini juga ke:');
    }

    public function test_hanya_harga_di_cabang_yang_dicentang_yang_berubah(): void
    {
        $this->put(route('admin.menus.update', $this->menus[0]), $this->data(['apply_to' => [$this->menus[1]->id]]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Menu berhasil diperbarui. Harga juga diterapkan ke 1 cabang lain.');

        $second = $this->menus[1]->refresh();
        $this->assertSame(22000, (int) $second->price);
        $this->assertSame(['Tag Dua', 'Varian: R 22000 / L 27000'], $second->tags);
        $this->assertSame('Kopi Uji', $second->name);
        $this->assertSame(20000, (int) $this->menus[2]->refresh()->price);
        $this->assertSame(['Tag Tiga', 'Varian: R 20000 / L 24000'], $this->menus[2]->tags);
    }

    public function test_harga_per_ukuran_lama_dibuang_bila_sumbernya_harga_tunggal(): void
    {
        $this->put(route('admin.menus.update', $this->menus[0]), $this->data([
            'tags' => 'Tag Baru',
            'apply_to' => [$this->menus[1]->id, $this->menus[2]->id],
        ]))->assertSessionHas('success', 'Menu berhasil diperbarui. Harga juga diterapkan ke 2 cabang lain.');

        $this->assertSame(['Tag Dua'], $this->menus[1]->refresh()->tags);
        $this->assertSame(22000, (int) $this->menus[2]->refresh()->price);
    }

    public function test_tanpa_centang_cabang_lain_tidak_berubah(): void
    {
        $this->put(route('admin.menus.update', $this->menus[0]), $this->data())
            ->assertSessionHas('success', 'Menu berhasil diperbarui.');

        $this->assertSame(20000, (int) $this->menus[1]->refresh()->price);
    }

    public function test_id_menu_lain_ditolak_dan_tidak_ada_yang_berubah(): void
    {
        $foreign = Menu::factory()->create(['name' => 'Menu Lain', 'price' => 15000]);
        // Nama baru tidak boleh dipakai untuk menjangkau menu yang tadinya bukan pasangannya.
        foreach ([[$foreign->id], [$this->menus[0]->id], [999999], [$this->menus[1]->id, $foreign->id]] as $ids) {
            $this->put(route('admin.menus.update', $this->menus[0]), $this->data(['name' => 'Menu Lain', 'apply_to' => $ids]))
                ->assertSessionHasErrors();
        }

        $this->assertSame(15000, (int) $foreign->refresh()->price);
        $this->assertSame(20000, (int) $this->menus[0]->refresh()->price);
        $this->assertSame(20000, (int) $this->menus[1]->refresh()->price);
    }

    public function test_pasangan_dicocokkan_dengan_nama_sebelum_diubah(): void
    {
        $this->put(route('admin.menus.update', $this->menus[0]), $this->data([
            'name' => 'Kopi Uji Baru', 'apply_to' => [$this->menus[1]->id],
        ]))->assertSessionHasNoErrors();

        $this->assertSame(22000, (int) $this->menus[1]->refresh()->price);
        $this->assertSame('Kopi Uji', $this->menus[1]->name);
    }
}
