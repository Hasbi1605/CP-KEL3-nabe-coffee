<?php

namespace Tests\Feature\Admin;

use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Menu;
use App\Models\Promotion;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DeleteParentGuardTest extends TestCase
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

    private function branchAdmin(): User
    {
        return User::factory()->branchAdmin()->create();
    }

    private function reservationFor(Branch $branch, CapacitySlot $slot): Reservation
    {
        return Reservation::factory()->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
        ]);
    }

    public function test_cabang_dengan_menu_ditolak_dan_data_tetap_ada(): void
    {
        $branch = Branch::factory()->create();
        Menu::factory()->count(2)->create(['branch_id' => $branch->id]);

        $response = $this->actingAs($this->owner())
            ->from(route('admin.branches.show', $branch))
            ->delete(route('admin.branches.destroy', $branch));

        $response->assertRedirect(route('admin.branches.show', $branch));
        $response->assertSessionHas('error',
            'Cabang tidak dapat dihapus karena masih memiliki 2 menu. Hapus atau pindahkan data tersebut terlebih dahulu.');
        $this->assertDatabaseHas('branches', ['id' => $branch->id]);
        $this->assertSame(2, Menu::query()->where('branch_id', $branch->id)->count());
    }

    public function test_cabang_dengan_slot_dan_reservasi_ditolak_dan_data_tetap_ada(): void
    {
        $branch = Branch::factory()->create();
        $slot = CapacitySlot::factory()->create(['branch_id' => $branch->id]);
        $reservation = $this->reservationFor($branch, $slot);

        $response = $this->actingAs($this->owner())
            ->from(route('admin.branches.show', $branch))
            ->delete(route('admin.branches.destroy', $branch));

        $response->assertRedirect(route('admin.branches.show', $branch));
        $response->assertSessionHas('error',
            'Cabang tidak dapat dihapus karena masih memiliki 1 slot kuota dan 1 reservasi. Hapus atau pindahkan data tersebut terlebih dahulu.');
        $this->assertDatabaseHas('branches', ['id' => $branch->id]);
        $this->assertDatabaseHas('capacity_slots', ['id' => $slot->id]);
        $this->assertDatabaseHas('reservations', ['id' => $reservation->id]);
    }

    public function test_cabang_dengan_promo_dan_akun_pengguna_ditolak(): void
    {
        $branch = Branch::factory()->create();
        $promotion = Promotion::factory()->create(['branch_id' => $branch->id]);
        $admin = User::factory()->branchAdmin()->create(['branch_id' => $branch->id]);

        $response = $this->actingAs($this->owner())
            ->from(route('admin.branches.show', $branch))
            ->delete(route('admin.branches.destroy', $branch));

        $response->assertRedirect(route('admin.branches.show', $branch));
        $response->assertSessionHas('error',
            'Cabang tidak dapat dihapus karena masih memiliki 1 promo dan 1 akun pengguna. Hapus atau pindahkan data tersebut terlebih dahulu.');
        $this->assertDatabaseHas('branches', ['id' => $branch->id]);
        $this->assertDatabaseHas('promotions', ['id' => $promotion->id]);
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_slot_dengan_reservasi_ditolak_dan_data_tetap_ada(): void
    {
        $branch = Branch::factory()->create();
        $slot = CapacitySlot::factory()->create(['branch_id' => $branch->id]);
        $reservation = $this->reservationFor($branch, $slot);

        $response = $this->actingAs($this->owner())
            ->from(route('admin.capacity-slots.show', $slot))
            ->delete(route('admin.capacity-slots.destroy', $slot));

        $response->assertRedirect(route('admin.capacity-slots.show', $slot));
        $response->assertSessionHas('error',
            'Kuota tidak dapat dihapus karena masih tercatat pada 1 reservasi (termasuk riwayat). Buat slot baru atau sesuaikan kapasitasnya bila diperlukan.');
        $this->assertDatabaseHas('capacity_slots', ['id' => $slot->id]);
        $this->assertDatabaseHas('reservations', ['id' => $reservation->id]);
    }

    public function test_menu_yang_dipakai_item_reservasi_ditolak_dan_foto_tetap_ada(): void
    {
        Storage::fake('public');
        $branch = Branch::factory()->create();
        $slot = CapacitySlot::factory()->create(['branch_id' => $branch->id]);
        $menu = Menu::factory()->create([
            'branch_id' => $branch->id,
            'photo' => UploadedFile::fake()->image('es-kopi.jpg')->store('menus', 'public'),
        ]);
        $photo = $menu->photo;
        $reservation = $this->reservationFor($branch, $slot);
        ReservationItem::create([
            'reservation_id' => $reservation->id,
            'menu_id' => $menu->id,
            'quantity' => 2,
            'unit_price' => 15000,
            'subtotal' => 30000,
        ]);

        $response = $this->actingAs($this->owner())
            ->from(route('admin.menus.show', $menu))
            ->delete(route('admin.menus.destroy', $menu));

        $response->assertRedirect(route('admin.menus.show', $menu));
        $response->assertSessionHas('error',
            'Menu tidak dapat dihapus karena masih dipakai pada 1 item reservasi. Nonaktifkan menu melalui kolom Tersedia bila menu tidak lagi dijual.');
        $this->assertDatabaseHas('menus', ['id' => $menu->id]);
        $this->assertDatabaseHas('reservation_items', ['menu_id' => $menu->id]);
        Storage::disk('public')->assertExists($photo);
    }

    public function test_parent_tanpa_child_tetap_dapat_dihapus(): void
    {
        $branch = Branch::factory()->create();
        $menu = Menu::factory()->create();
        $slot = CapacitySlot::factory()->create();

        $this->actingAs($this->owner())
            ->delete(route('admin.branches.destroy', $branch))
            ->assertRedirect(route('admin.branches.index'));
        $this->assertDatabaseMissing('branches', ['id' => $branch->id]);

        $this->actingAs($this->owner())
            ->delete(route('admin.menus.destroy', $menu))
            ->assertRedirect(route('admin.menus.index'));
        $this->assertDatabaseMissing('menus', ['id' => $menu->id]);

        $this->actingAs($this->owner())
            ->delete(route('admin.capacity-slots.destroy', $slot))
            ->assertRedirect(route('admin.capacity-slots.index'));
        $this->assertDatabaseMissing('capacity_slots', ['id' => $slot->id]);
    }

    public function test_admin_cabang_tetap_ditolak_403_saat_menghapus_data_pusat(): void
    {
        $branch = Branch::factory()->create();
        $menu = Menu::factory()->create(['branch_id' => $branch->id]);
        $slot = CapacitySlot::factory()->create(['branch_id' => $branch->id]);

        $this->actingAs($this->branchAdmin())
            ->delete(route('admin.branches.destroy', $branch))
            ->assertForbidden();
        $this->actingAs($this->branchAdmin())
            ->delete(route('admin.menus.destroy', $menu))
            ->assertForbidden();
        $this->actingAs($this->branchAdmin())
            ->delete(route('admin.capacity-slots.destroy', $slot))
            ->assertForbidden();

        $this->assertDatabaseHas('branches', ['id' => $branch->id]);
        $this->assertDatabaseHas('menus', ['id' => $menu->id]);
        $this->assertDatabaseHas('capacity_slots', ['id' => $slot->id]);
    }

    public function test_pesan_error_penolakan_tampil_di_halaman_admin(): void
    {
        $this->actingAs($this->owner())
            ->withSession(['error' => 'Cabang tidak dapat dihapus karena masih memiliki 2 menu.'])
            ->get(route('admin.branches.index'))
            ->assertOk()
            ->assertSee('Cabang tidak dapat dihapus karena masih memiliki 2 menu.');
    }
}
