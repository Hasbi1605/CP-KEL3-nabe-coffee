<?php

namespace Tests\Feature\Admin;

use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Menu;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tampilan CRUD Cabang, Menu, dan Kuota mengikuti design system (#67).
 */
class DataMasterUiTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        $this->withSession(['two_factor.passed' => true]);

        return User::factory()->owner()->create([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);
    }

    public function test_daftar_kosong_menampilkan_langkah_berikutnya(): void
    {
        $this->actingAs($this->owner());

        $this->get(route('admin.branches.index'))
            ->assertOk()
            ->assertSee('Belum ada cabang.')
            ->assertSee('Tambah Cabang');

        $this->get(route('admin.menus.index'))
            ->assertOk()
            ->assertSee('Belum ada menu.')
            ->assertSee('Tambah Menu');

        $this->get(route('admin.capacity-slots.index'))
            ->assertOk()
            ->assertSee('Belum ada kuota.')
            ->assertSee('Tambah Kuota');
    }

    public function test_error_validasi_cabang_menempel_di_field(): void
    {
        $response = $this->actingAs($this->owner())
            ->followingRedirects()
            ->from(route('admin.branches.create'))
            ->post(route('admin.branches.store'), [
                'name' => '',
                'opens_at' => '07:00',
                'closes_at' => '22:00',
                'maps_url' => 'bukan-tautan',
            ]);

        $response->assertOk();
        $response->assertSee('id="name-error"', false);
        $response->assertSee('id="maps_url-error"', false);
        $response->assertSee('aria-invalid="true"', false);
        // Daftar error panjang di atas halaman diganti ringkasan singkat.
        $response->assertSee('isian yang perlu diperbaiki');
        $response->assertDontSee('Terjadi kesalahan validasi:');
    }

    public function test_halaman_tanpa_error_inline_tetap_memakai_daftar_error_lama(): void
    {
        $this->actingAs($this->owner())
            ->followingRedirects()
            ->from(route('admin.promotions.create'))
            ->post(route('admin.promotions.store'), [])
            ->assertOk()
            ->assertSee('Terjadi kesalahan validasi:');
    }

    public function test_daftar_menu_menampilkan_status_dan_thumbnail(): void
    {
        Menu::factory()->create([
            'name' => 'Es Kopi Nabe',
            'photo' => 'menus/es-kopi.jpg',
            'is_available' => false,
            'is_best_seller' => true,
        ]);

        $this->actingAs($this->owner())
            ->get(route('admin.menus.index'))
            ->assertOk()
            ->assertSee('Es Kopi Nabe')
            ->assertSee('Tidak tersedia')
            ->assertSee('Terlaris')
            ->assertSee('storage/menus/es-kopi.jpg', false);
    }

    public function test_form_ubah_kuota_menampilkan_jam_format_h_i(): void
    {
        $slot = CapacitySlot::factory()->create([
            'start_time' => '09:00:00',
            'end_time' => '10:00:00',
        ]);

        $response = $this->actingAs($this->owner())
            ->get(route('admin.capacity-slots.edit', $slot));

        $response->assertOk();
        $response->assertSee('value="09:00"', false);
        $response->assertDontSee('value="09:00:00"', false);
    }

    public function test_detail_memiliki_area_hapus_dan_perlindungan_klik_ganda(): void
    {
        $branch = Branch::factory()->create(['name' => 'Demangan']);

        $this->actingAs($this->owner())
            ->get(route('admin.branches.show', $branch))
            ->assertOk()
            ->assertSee('Hapus cabang')
            ->assertSee('Penghapusan ditolak bila cabang masih memiliki menu', false)
            ->assertSee('data-submit-guard', false);
    }
}
