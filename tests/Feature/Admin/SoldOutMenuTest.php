<?php

namespace Tests\Feature\Admin;

use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Menu;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SoldOutMenuTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Menu $menu;

    protected function setUp(): void
    {
        parent::setUp();
        $this->branch = Branch::factory()->create();
        $this->menu = Menu::factory()->for($this->branch)->create(['name' => 'Latte Cabang Sendiri']);
    }

    private function signIn(string $role = 'branchAdmin', ?array $attributes = null): User
    {
        $user = User::factory()->{$role}()->create(($attributes ?? ($role === 'owner' ? [] : ['branch_id' => $this->branch->id])) + [
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->withSession(['two_factor.passed' => true])->actingAs($user);

        return $user;
    }

    private function preorder(string $code, string $status = 'confirmed', int $days = 1, ?Menu $menu = null): Reservation
    {
        $menu ??= $this->menu;
        $slot = CapacitySlot::factory()->create([
            'branch_id' => $menu->branch_id,
            'date' => today()->addDays($days)->toDateString(),
            'start_time' => '09:00:00',
            'end_time' => sprintf('%02d:00:00', 10 + CapacitySlot::count()),
        ]);
        $reservation = Reservation::factory()->create([
            'reservation_code' => $code,
            'branch_id' => $menu->branch_id,
            'capacity_slot_id' => $slot->id,
            'reservation_date' => $slot->date,
            'status' => $status,
        ]);
        ReservationItem::create(['reservation_id' => $reservation->id, 'menu_id' => $menu->id, 'quantity' => 1, 'unit_price' => 1000, 'subtotal' => 1000]);

        return $reservation;
    }

    public function test_admin_cabang_hanya_melihat_menu_cabangnya_tanpa_aksi_owner(): void
    {
        $other = Menu::factory()->create(['name' => 'Menu Cabang Lain']);
        $this->signIn();

        $this->get(route('admin.menus.index', ['branch_id' => $other->branch_id]))
            ->assertOk()
            ->assertSee('Latte Cabang Sendiri')
            ->assertDontSee('Menu Cabang Lain')
            ->assertSee('action="'.route('admin.menus.toggle-availability', $this->menu).'"', false)
            ->assertSee('href="'.route('admin.menus.index').'"', false)
            ->assertDontSee('name="branch_id"', false)
            ->assertDontSee(route('admin.menus.create'), false)
            ->assertDontSee(route('admin.menus.edit', $this->menu), false)
            ->assertDontSee('href="'.route('admin.menus.show', $this->menu).'"', false)
            ->assertDontSee('Hapus menu');
    }

    public function test_admin_cabang_mengubah_ketersediaan_cabang_sendiri_saja(): void
    {
        $other = Menu::factory()->create();
        $this->signIn();

        $this->patch(route('admin.menus.toggle-availability', $this->menu))->assertRedirect();
        $this->assertFalse($this->menu->refresh()->is_available);

        $this->patch(route('admin.menus.toggle-availability', $other))->assertForbidden();
        $this->assertTrue($other->refresh()->is_available);
    }

    public function test_rute_menu_lain_tetap_hanya_untuk_owner(): void
    {
        $this->signIn();

        $this->get(route('admin.menus.create'))->assertForbidden();
        $this->post(route('admin.menus.store'), [])->assertForbidden();
        $this->get(route('admin.menus.show', $this->menu))->assertForbidden();
        $this->get(route('admin.menus.edit', $this->menu))->assertForbidden();
        $this->put(route('admin.menus.update', $this->menu), [])->assertForbidden();
        $this->delete(route('admin.menus.destroy', $this->menu))->assertForbidden();
    }

    public function test_admin_tanpa_cabang_ditolak(): void
    {
        $this->signIn(attributes: ['branch_id' => null]);

        $this->get(route('admin.menus.index'))->assertForbidden();
        $this->patch(route('admin.menus.toggle-availability', $this->menu))->assertForbidden();
    }

    public function test_peringatan_menyebut_reservasi_aktif_mendatang_maksimal_lima(): void
    {
        foreach (range(1, 7) as $i) {
            $this->preorder("AKTIF-{$i}", ['pending', 'confirmed', 'rescheduled'][$i % 3], $i);
        }
        $this->preorder('BATAL-1', 'canceled');
        $this->preorder('SELESAI-1', 'completed');
        $this->preorder('LEWAT-1', 'confirmed', -1);
        $this->preorder('LAIN-1', menu: Menu::factory()->for($this->branch)->create());
        $this->signIn();

        $this->from(route('admin.menus.index'))
            ->followingRedirects()
            ->patch(route('admin.menus.toggle-availability', $this->menu))
            ->assertOk()
            ->assertSee('7 reservasi mendatang sudah memesan Latte Cabang Sendiri.')
            ->assertSee(route('admin.reservations.show', Reservation::firstWhere('reservation_code', 'AKTIF-1')), false)
            ->assertSeeInOrder(['AKTIF-1', 'AKTIF-5', 'dan 2 lainnya'])
            ->assertDontSee('AKTIF-6')
            ->assertDontSee('BATAL-1')
            ->assertDontSee('SELESAI-1')
            ->assertDontSee('LEWAT-1')
            ->assertDontSee('LAIN-1');
        $this->assertFalse($this->menu->refresh()->is_available);
    }

    public function test_tidak_ada_peringatan_saat_tidak_dipesan_atau_diaktifkan_lagi(): void
    {
        $toggle = route('admin.menus.toggle-availability', $this->menu);
        $this->signIn();

        $this->patch($toggle)->assertSessionMissing('affected_reservations');
        $this->preorder('AKTIF-1');
        $this->patch($toggle)->assertSessionMissing('affected_reservations');
        $this->assertTrue($this->menu->refresh()->is_available);
    }

    public function test_owner_yang_mematikan_menu_lewat_form_ubah_juga_diperingatkan(): void
    {
        $this->preorder('AKTIF-1');
        $this->signIn('owner');

        $this->put(route('admin.menus.update', $this->menu), [
            'branch_id' => $this->branch->id,
            'name' => $this->menu->name,
            'category' => $this->menu->category,
            'price' => 20000,
            'is_available' => 0,
        ])->assertSessionHas('affected_reservations');
    }
}
