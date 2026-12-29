<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Reservation;
use App\Models\User;
use App\Services\QuotaService;
use App\Services\SlotAlternativeService;
use App\Services\WhatsApp\Bot\QuotaBoard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OpeningHoursTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::factory()->create(['name' => 'Nabe Coffee Batikan', 'opens_at' => '09:00:00', 'closes_at' => '20:00:00']);
    }

    private function slot(string $start, string $end, ?Branch $branch = null): CapacitySlot
    {
        return CapacitySlot::factory()->create([
            'branch_id' => ($branch ?? $this->branch)->id,
            'date' => today()->addDay()->toDateString(),
            'start_time' => $start,
            'end_time' => $end,
            'max_quota' => 20,
            'estimated_walk_in' => 0,
        ]);
    }

    private function actingAsOwner(): static
    {
        return $this->actingAs(User::factory()->owner()->create([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]))->withSession(['two_factor.passed' => true]);
    }

    public function test_sesi_di_luar_jam_buka_tidak_bisa_dipesan(): void
    {
        $open = $this->slot('17:00', '20:00');
        $tooEarly = $this->slot('08:00', '10:00');
        $tooLate = $this->slot('19:00', '21:00');

        $quota = (new QuotaService)->checkAvailabilityBatch(collect([$open, $tooEarly, $tooLate]));

        $this->assertSame([false, true, true], array_column($quota, 'is_closed'));
        $this->assertSame([20, 0, 0], array_column($quota, 'remaining_quota'));
        $this->assertSame([null, 'Di luar jam buka', 'Di luar jam buka'], array_column($quota, 'closure_reason'));

        $this->getJson(route('reservation.slots', ['branch_id' => $this->branch->id, 'date' => $open->date->toDateString(), 'guests' => 2]))
            ->assertOk()
            ->assertJsonPath('slots.0.is_closed', true)
            ->assertJsonPath('slots.1.is_closed', false)
            ->assertJsonPath('slots.2.is_available', false);

        $this->post(route('reservation.store'), [
            'branch_id' => $this->branch->id,
            'reservation_date' => $tooLate->date->toDateString(),
            'reservation_time' => '19:00',
            'guests' => 2,
            'preorder_pathway' => 'outlet',
            'customer_name' => 'Sari',
            'customer_phone' => '081234567890',
            'customer_email' => 'sari@example.com',
            'payment_scheme' => 'outlet',
        ])->assertSessionHasErrors(['reservation_time' => 'Cabang tutup pada jadwal itu. Silakan pilih jadwal atau cabang lain.']);
        $this->assertDatabaseCount('reservations', 0);

        $alternatives = app(SlotAlternativeService::class)->alternativesForFullSlot($tooLate, 2)['alternatives'];
        $this->assertSame([$open->id], array_column($alternatives, 'slot_id'));
    }

    public function test_tutup_tengah_malam_tetap_menerima_sesi_malam(): void
    {
        foreach (['23:59:59', '23:59:00', '00:00:00'] as $closesAt) {
            $branch = Branch::factory()->create(['opens_at' => '07:00:00', 'closes_at' => $closesAt]);

            $this->assertFalse($this->slot('21:00', '23:59', $branch)->isOutsideOpeningHours(), $closesAt);
            $this->assertTrue($this->slot('06:30', '08:00', $branch)->isOutsideOpeningHours(), $closesAt);
        }
    }

    public function test_bot_menandai_hanya_sesi_yang_di_luar_jam_buka(): void
    {
        $this->slot('08:00', '10:00');
        $this->slot('17:00', '20:00');

        $board = app(QuotaBoard::class)->show(today()->addDay(), $this->branch, now());

        $this->assertStringContainsString('08.00–10.00 · tutup', $board);
        $this->assertStringContainsString('17.00–20.00 · sisa *20*', $board);
    }

    public function test_kuota_baru_di_luar_jam_buka_ditolak(): void
    {
        $data = [
            'branch_id' => $this->branch->id,
            'date' => today()->addDay()->toDateString(),
            'start_time' => '19:00',
            'end_time' => '21:00',
            'max_quota' => 20,
        ];

        $this->actingAsOwner()->post(route('admin.capacity-slots.store'), $data)
            ->assertSessionHasErrors(['start_time' => 'Sesi harus di dalam jam buka cabang (09.00–20.00).']);
        $this->assertDatabaseCount('capacity_slots', 0);

        $this->post(route('admin.capacity-slots.store'), ['end_time' => '20:00'] + $data)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('capacity_slots', 1);
    }

    public function test_kapasitas_sesi_lama_di_luar_jam_buka_tetap_bisa_diubah(): void
    {
        $slot = $this->slot('19:00', '21:00');
        $data = [
            'branch_id' => $this->branch->id,
            'date' => $slot->date->toDateString(),
            'start_time' => '19:00',
            'end_time' => '21:00',
            'max_quota' => 12,
        ];

        $this->actingAsOwner()->put(route('admin.capacity-slots.update', $slot), $data)->assertSessionHasNoErrors();
        $this->assertSame(12, $slot->fresh()->max_quota);

        $this->put(route('admin.capacity-slots.update', $slot), ['end_time' => '22:00'] + $data)->assertSessionHasErrors('start_time');
    }

    public function test_mengubah_jam_buka_memberi_tahu_sesi_dan_reservasi_terdampak(): void
    {
        $this->slot('09:00', '12:00');
        $evening = $this->slot('17:00', '20:00');
        $reservation = Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create([
            'branch_id' => $this->branch->id,
            'capacity_slot_id' => $evening->id,
            'reservation_date' => $evening->date->toDateString(),
        ]);
        $data = ['name' => $this->branch->name, 'opens_at' => '09:00'];

        $this->actingAsOwner()->put(route('admin.branches.update', $this->branch), $data + ['closes_at' => '21:00'])
            ->assertSessionMissing('affected_reservations');

        $this->followingRedirects()->put(route('admin.branches.update', $this->branch), $data + ['closes_at' => '18:00'])
            ->assertOk()
            ->assertSee('1 sesi kuota di luar jam buka baru dan tidak bisa dipesan lagi. Ada 1 reservasi di sesi itu.')
            ->assertSee(route('admin.reservations.show', $reservation), false);
        $this->assertSame(ReservationStatus::Confirmed, $reservation->fresh()->status);
    }
}
