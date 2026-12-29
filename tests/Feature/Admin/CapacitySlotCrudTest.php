<?php

namespace Tests\Feature\Admin;

use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CapacitySlotCrudTest extends TestCase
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

    /** @return array<string, mixed> */
    private function validData(int $branchId): array
    {
        return [
            'branch_id' => $branchId,
            'date' => now()->addDay()->format('Y-m-d'),
            'start_time' => '09:00',
            'end_time' => '12:00',
            'max_quota' => 30,
            'estimated_walk_in' => 5,
        ];
    }

    public function test_owner_dapat_membuat_kuota(): void
    {
        $branch = Branch::factory()->create();

        $response = $this->actingAs($this->owner())
            ->post(route('admin.capacity-slots.store'), $this->validData($branch->id));

        $response->assertRedirect();
        $this->assertDatabaseHas('capacity_slots', [
            'branch_id' => $branch->id,
            'max_quota' => 30,
        ]);
    }

    public function test_owner_dapat_melihat_daftar_dan_detail_kuota(): void
    {
        $slot = CapacitySlot::factory()->create();

        $this->actingAs($this->owner())->get(route('admin.capacity-slots.index'))
            ->assertOk()->assertSee($slot->branch->name);

        $this->actingAs($this->owner())->get(route('admin.capacity-slots.show', $slot))
            ->assertOk()->assertSee((string) $slot->max_quota);
    }

    public function test_daftar_kuota_punya_wadah_scroll_horizontal(): void
    {
        CapacitySlot::factory()->create();

        // Tabel yang lebar harus menggulir di dalam wadahnya, bukan
        // membuat seluruh halaman melebar di layar sempit.
        $this->actingAs($this->owner())->get(route('admin.capacity-slots.index'))
            ->assertOk()
            ->assertSee('overflow-x-auto', false);
    }

    public function test_owner_dapat_mengubah_kuota(): void
    {
        $slot = CapacitySlot::factory()->create();

        $response = $this->actingAs($this->owner())
            ->put(route('admin.capacity-slots.update', $slot), array_merge($this->validData($slot->branch_id), [
                'max_quota' => 50,
            ]));

        $response->assertRedirect();
        $this->assertDatabaseHas('capacity_slots', ['id' => $slot->id, 'max_quota' => 50]);
    }

    public function test_owner_dapat_menghapus_kuota(): void
    {
        $slot = CapacitySlot::factory()->create();

        $response = $this->actingAs($this->owner())
            ->delete(route('admin.capacity-slots.destroy', $slot));

        $response->assertRedirect(route('admin.capacity-slots.index'));
        $this->assertDatabaseMissing('capacity_slots', ['id' => $slot->id]);
    }

    public function test_admin_cabang_ditolak_dengan_403(): void
    {
        $branch = Branch::factory()->create();

        $this->actingAs($this->branchAdmin())
            ->get(route('admin.capacity-slots.index'))
            ->assertForbidden();

        $this->actingAs($this->branchAdmin())
            ->post(route('admin.capacity-slots.store'), $this->validData($branch->id))
            ->assertForbidden();
    }

    public function test_guest_ditolak_dengan_403(): void
    {
        $branch = Branch::factory()->create();

        $this->get(route('admin.capacity-slots.index'))->assertForbidden();
        $this->post(route('admin.capacity-slots.store'), $this->validData($branch->id))->assertForbidden();
    }

    public function test_validasi_jam_menolak_jam_selesai_sebelum_jam_mulai(): void
    {
        $branch = Branch::factory()->create();

        $response = $this->actingAs($this->owner())
            ->post(route('admin.capacity-slots.store'), array_merge($this->validData($branch->id), [
                'start_time' => '12:00',
                'end_time' => '09:00',
                'max_quota' => 0,
            ]));

        $response->assertSessionHasErrors(['start_time', 'end_time', 'max_quota']);

        $errors = session('errors')->getBag('default');
        $this->assertStringContainsString('harus setelah jam mulai', $errors->first('end_time'));
        $this->assertStringContainsString('minimal 1', $errors->first('max_quota'));
    }

    public function test_kuota_duplikat_ditolak(): void
    {
        $branch = Branch::factory()->create();
        $data = $this->validData($branch->id);

        $this->actingAs($this->owner())
            ->post(route('admin.capacity-slots.store'), $data)
            ->assertRedirect();

        $response = $this->actingAs($this->owner())
            ->post(route('admin.capacity-slots.store'), $data);

        $response->assertSessionHasErrors(['branch_id']);
        $this->assertStringContainsString(
            'sudah ada',
            session('errors')->getBag('default')->first('branch_id')
        );
    }

    public function test_validasi_menolak_estimasi_walk_in_melebihi_kapasitas_maksimal(): void
    {
        $branch = Branch::factory()->create();

        $createResponse = $this->actingAs($this->owner())
            ->post(route('admin.capacity-slots.store'), array_merge($this->validData($branch->id), [
                'max_quota' => 20,
                'estimated_walk_in' => 25,
            ]));

        $createResponse->assertSessionHasErrors('estimated_walk_in');
        $this->assertSame(
            'Estimasi walk-in tidak boleh melebihi kapasitas maksimal.',
            session('errors')->getBag('default')->first('estimated_walk_in')
        );
        $this->assertDatabaseCount('capacity_slots', 0);

        $slot = CapacitySlot::factory()->create([
            'branch_id' => $branch->id,
            'max_quota' => 20,
            'estimated_walk_in' => 5,
        ]);

        $updateResponse = $this->actingAs($this->owner())
            ->put(route('admin.capacity-slots.update', $slot), array_merge($this->validData($branch->id), [
                'date' => $slot->date->format('Y-m-d'),
                'start_time' => substr((string) $slot->start_time, 0, 5),
                'end_time' => substr((string) $slot->end_time, 0, 5),
                'max_quota' => 20,
                'estimated_walk_in' => 30,
            ]));

        $updateResponse->assertSessionHasErrors('estimated_walk_in');
        $this->assertSame(5, $slot->refresh()->estimated_walk_in);
    }

    public function test_kuota_yang_bertabrakan_atau_sudah_lewat_ditolak(): void
    {
        $slot = CapacitySlot::factory()->create($this->validData(Branch::factory()->create()->id));
        $data = $this->validData($slot->branch_id);
        $this->actingAs($this->owner());
        $store = fn (array $changes) => $this->post(route('admin.capacity-slots.store'), $changes + $data);

        $store(['start_time' => '11:00', 'end_time' => '14:00'])->assertSessionHasErrors('start_time');
        $store(['start_time' => '14:00', 'end_time' => '16:00', 'date' => today()->subDay()->toDateString()])->assertSessionHasErrors('date');
        $store(['start_time' => '12:00', 'end_time' => '14:00'])->assertSessionHasNoErrors();

        // Tanggal yang bertabrakan dilewati saat kuota dibuat berulang.
        $store(['start_time' => '10:00', 'end_time' => '11:00', 'repeat_until' => today()->addDays(2)->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame([2, 1], [
            CapacitySlot::query()->whereDate('date', today()->addDay())->count(),
            CapacitySlot::query()->whereDate('date', today()->addDays(2))->count(),
        ]);

        // Kapasitas sesi lama tetap bisa diubah walau tanggalnya sudah lewat.
        $slot->update(['date' => today()->subDay()->toDateString()]);
        $this->put(route('admin.capacity-slots.update', $slot), ['date' => today()->subDay()->toDateString(), 'max_quota' => 40] + $data)->assertSessionHasNoErrors();
    }
}
