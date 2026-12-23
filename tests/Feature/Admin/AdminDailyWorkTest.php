<?php

namespace Tests\Feature\Admin;

use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Customer;
use App\Models\Menu;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Alur kerja harian admin: antrean konfirmasi, kuota berulang, dan menu habis (7.5). */
class AdminDailyWorkTest extends TestCase
{
    use RefreshDatabase;

    private function signIn(User $user): void
    {
        $user->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()])->save();
        $this->actingAs($user)->withSession(['two_factor.passed' => true]);
    }

    private function reserve(Branch $branch, string $name, int $days, ReservationStatus $status = ReservationStatus::Pending): Reservation
    {
        $date = today()->addDays($days)->toDateString();
        $slot = CapacitySlot::factory()->create(['branch_id' => $branch->id, 'date' => $date, 'max_quota' => 40]);

        return Reservation::factory()->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'customer_id' => Customer::factory()->create(['name' => $name])->id,
            'reservation_date' => $date,
            'status' => $status,
        ]);
    }

    public function test_antrean_berisi_reservasi_mendatang_yang_menunggu_dari_semua_tanggal(): void
    {
        $branch = Branch::factory()->create();
        $this->reserve($branch, 'Tamu Pekan Depan', 7);
        $this->reserve($branch, 'Tamu Pindah Jadwal', 2, ReservationStatus::Rescheduled);
        $this->reserve($branch, 'Tamu Sudah Lewat', -3);
        $this->reserve($branch, 'Tamu Sudah Beres', 1, ReservationStatus::Confirmed);
        $this->signIn(User::factory()->owner()->create());

        foreach ([route('admin.reservations.index', ['tab' => 'todo']), route('admin.dashboard')] as $url) {
            $this->get($url)->assertOk()
                ->assertSeeInOrder(['Tamu Pindah Jadwal', 'Tamu Pekan Depan'])
                ->assertDontSee('Tamu Sudah Lewat')
                ->assertDontSee('Tamu Sudah Beres')
                ->assertSee('2<span class="sr-only"> menunggu</span>', false);
        }
    }

    public function test_admin_cabang_hanya_melihat_antrean_cabangnya(): void
    {
        [$own, $other] = [Branch::factory()->create(), Branch::factory()->create()];
        $this->reserve($own, 'Tamu Cabang Sendiri', 1);
        $this->reserve($other, 'Tamu Cabang Lain', 1);
        $this->reserve($other, 'Tamu Hari Ini Cabang Lain', 0, ReservationStatus::Confirmed);
        $this->signIn(User::factory()->branchAdmin()->create(['branch_id' => $own->id]));

        foreach ([route('admin.reservations.index', ['tab' => 'todo', 'branch_id' => $other->id]), route('admin.dashboard')] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('Tamu Cabang Sendiri')
                ->assertDontSee('Tamu Cabang Lain')
                ->assertDontSee('Tamu Hari Ini Cabang Lain')
                ->assertSee('1<span class="sr-only"> menunggu</span>', false);
        }
    }

    public function test_kuota_berulang_melewati_tanggal_yang_sudah_ada(): void
    {
        $branch = Branch::factory()->create();
        $start = today()->addDay();
        $existing = CapacitySlot::factory()->create([
            'branch_id' => $branch->id, 'date' => $start->copy()->addDays(2)->toDateString(),
            'start_time' => '09:00:00', 'end_time' => '12:00:00', 'max_quota' => 7,
        ]);
        $this->signIn(User::factory()->owner()->create());
        $input = [
            'branch_id' => $branch->id, 'date' => $start->toDateString(), 'start_time' => '09:00', 'end_time' => '12:00',
            'max_quota' => 30, 'estimated_walk_in' => 4, 'repeat_until' => $start->copy()->addDays(6)->toDateString(),
        ];

        $this->post(route('admin.capacity-slots.store'), $input)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', '6 sesi kuota berhasil dibuat. 1 tanggal dilewati karena sudah ada.');
        $this->assertSame(7, CapacitySlot::query()->count());
        $this->assertSame(7, $existing->refresh()->max_quota);

        // Dikirim ulang: tidak ada yang dobel.
        $this->post(route('admin.capacity-slots.store'), $input)->assertSessionHas('error');
        $this->assertSame(7, CapacitySlot::query()->count());
    }

    public function test_rentang_kuota_berulang_dibatasi(): void
    {
        $slot = CapacitySlot::factory()->create();
        $this->signIn(User::factory()->owner()->create());
        $input = [
            'branch_id' => $slot->branch_id, 'date' => today()->addMonth()->toDateString(),
            'start_time' => '21:00', 'end_time' => '22:00', 'max_quota' => 10,
        ];

        foreach ([today()->toDateString(), today()->addYear()->toDateString(), 'besok'] as $until) {
            $this->post(route('admin.capacity-slots.store'), $input + ['repeat_until' => $until])->assertSessionHasErrors('repeat_until');
        }
        $this->put(route('admin.capacity-slots.update', $slot), $input + ['repeat_until' => $input['date']])->assertSessionHasErrors('repeat_until');
        $this->assertSame(1, CapacitySlot::query()->count());
    }

    public function test_daftar_kuota_mulai_dari_hari_ini_dan_riwayat_tetap_bisa_dibuka(): void
    {
        $past = CapacitySlot::factory()->create(['date' => today()->subDays(4)->toDateString()])->date->format('d-m-Y');
        $next = CapacitySlot::factory()->create(['date' => today()->toDateString()])->date->format('d-m-Y');
        $this->signIn(User::factory()->owner()->create());

        $this->get(route('admin.capacity-slots.index'))->assertOk()->assertSee($next)->assertDontSee($past);
        $this->get(route('admin.capacity-slots.index', ['past' => 1]))->assertOk()->assertSee($next)->assertSee($past);
    }

    public function test_setiap_menu_punya_sakelar_ketersediaan(): void
    {
        $menu = Menu::factory()->create(['is_available' => true]);
        $this->signIn(User::factory()->owner()->create());

        $this->get(route('admin.menus.index'))->assertOk()->assertSee('role="switch" aria-checked="true"', false);
        $this->patch(route('admin.menus.toggle-availability', $menu))->assertRedirect();
        $this->get(route('admin.menus.index'))->assertSee('role="switch" aria-checked="false"', false);
    }
}
