<?php

namespace Tests\Feature\Admin;

use App\Models\Branch;
use App\Models\BranchClosure;
use App\Models\CapacitySlot;
use App\Models\Customer;
use App\Models\Reservation;
use App\Models\User;
use App\Services\QuotaService;
use App\Services\Reservation\Contracts\ReservationCreatorInterface;
use App\Services\Reservation\Contracts\SlotAlternativeServiceInterface;
use App\Services\Reservation\Contracts\SlotAvailabilityServiceInterface;
use App\Services\Reservation\ReservationStatusService;
use App\Services\SlotAlternativeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BranchClosureTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Branch $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->branch = Branch::factory()->create(['name' => 'Nabe Coffee Soragan']);
        $this->other = Branch::factory()->create(['name' => 'Nabe Coffee Batikan']);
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

    private function slot(int $days = 3, ?Branch $branch = null, string $start = '13:00', int $quota = 20): CapacitySlot
    {
        return CapacitySlot::factory()->create([
            'branch_id' => ($branch ?? $this->branch)->id,
            'date' => today()->addDays($days)->toDateString(),
            'start_time' => $start,
            'end_time' => substr($start, 0, 2) + 2 .':00',
            'max_quota' => $quota,
            'estimated_walk_in' => 0,
        ]);
    }

    private function close(int $from = 3, ?int $to = null, ?Branch $branch = null, ?string $reason = null): BranchClosure
    {
        return BranchClosure::create([
            'branch_id' => ($branch ?? $this->branch)->id,
            'date_from' => today()->addDays($from)->toDateString(),
            'date_to' => today()->addDays($to ?? $from)->toDateString(),
            'reason' => $reason,
        ]);
    }

    private function reservation(CapacitySlot $slot, string $status = 'confirmed', ?string $code = null): Reservation
    {
        return Reservation::factory()->create([
            'customer_id' => Customer::factory()->create(['phone' => '081234567890'])->id,
            'branch_id' => $slot->branch_id,
            'capacity_slot_id' => $slot->id,
            'reservation_date' => $slot->date,
            'guest_count' => 2,
            'status' => $status,
        ] + ($code ? ['reservation_code' => $code] : []));
    }

    private function formData(array $overrides = []): array
    {
        return $overrides + [
            'date_from' => today()->addDays(3)->toDateString(),
            'date_to' => today()->addDays(4)->toDateString(),
            'reason' => 'Acara keluarga',
        ];
    }

    private function bookingData(CapacitySlot $slot): array
    {
        return [
            'branch_id' => $slot->branch_id,
            'reservation_date' => $slot->date->toDateString(),
            'reservation_time' => substr($slot->start_time, 0, 5),
            'guests' => 2,
            'preorder_pathway' => 'outlet',
            'customer_name' => 'Sari',
            'customer_phone' => '081234567890',
            'customer_email' => 'sari@example.com',
            'payment_scheme' => 'outlet',
        ];
    }

    public function test_slot_di_tanggal_tutup_tidak_punya_sisa_dan_batch_sama_dengan_satuan(): void
    {
        $slots = collect([$this->slot(2), $this->slot(3), $this->slot(4), $this->slot(5), $this->slot(3, $this->other)]);
        $this->reservation($slots[1]);
        $this->close(3, 4, reason: 'Libur');
        $service = new QuotaService;

        DB::enableQueryLog();
        $batch = $service->checkAvailabilityBatch($slots);
        $this->assertCount(2, DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame([false, true, true, false, false], $slots->map(fn ($slot) => $batch[$slot->id]['is_closed'])->all());
        $this->assertSame([20, 0, 0, 20, 20], $slots->map(fn ($slot) => $batch[$slot->id]['remaining_quota'])->all());
        $this->assertFalse($batch[$slots[1]->id]['is_available']);
        $this->assertSame('Libur', $batch[$slots[1]->id]['closure_reason']);
        $this->assertSame(2, $batch[$slots[1]->id]['booked_guests']);
        foreach ($slots as $slot) {
            $this->assertSame($batch[$slot->id], $service->checkAvailability($slot));
        }
    }

    public function test_reservasi_baru_ditolak_pada_tanggal_tutup(): void
    {
        $slot = $this->slot();
        $this->close();

        $this->post(route('reservation.store'), $this->bookingData($slot))
            ->assertSessionHasErrors(['reservation_time' => 'Cabang tutup pada tanggal itu. Silakan pilih tanggal atau cabang lain.']);
        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_pembuat_reservasi_menolak_slot_tutup_walau_validasi_form_dilewati(): void
    {
        $slot = $this->slot();
        $this->close();

        $this->expectExceptionMessage('Cabang tutup pada tanggal itu.');
        app(ReservationCreatorInterface::class)->createPending($this->bookingData($slot));
    }

    public function test_form_publik_dan_daftar_slot_menandai_tutup(): void
    {
        $slot = $this->slot();
        $this->slot(3, $this->other);
        $this->close(reason: 'Alasan internal');

        $response = $this->getJson(route('reservation.slots', ['branch_id' => $this->branch->id, 'date' => $slot->date->toDateString(), 'selected_time' => '13:00']))
            ->assertJsonPath('slots.0.is_closed', true)
            ->assertJsonPath('slots.0.is_available', false)
            ->assertJsonPath('slots.0.density', 'Tutup')
            ->assertJsonPath('is_full', true)
            ->assertJsonPath('alternatives.0.branch_id', $this->other->id);
        $this->assertStringNotContainsString('Alasan internal', $response->getContent());

        $this->get(route('reservation.create', ['branch' => $this->branch->id, 'date' => $slot->date->toDateString()]))
            ->assertOk()
            ->assertSee('data-slot-closed="1"', false)
            ->assertDontSee('tersisa 0 kursi')
            ->assertDontSee('Alasan internal');
    }

    public function test_slot_tutup_tidak_disarankan_sebagai_alternatif(): void
    {
        $requested = $this->slot(3, $this->other, quota: 1);
        $closed = $this->slot(3);
        $closedNextDay = $this->slot(4);
        $open = $this->slot(5);
        $this->close(3, 4);

        $direct = app(SlotAlternativeService::class)->alternativesForFullSlot($requested, 2);
        $this->assertSame([], $direct['alternatives']);

        $this->assertSame([], collect(app(SlotAlternativeServiceInterface::class)->getAlternatives($this->other->id, $requested->date->toDateString(), '13:00', 2))->all());

        // Pencarian hari lain (adapter) melewati tanggal tutup dan memilih tanggal buka.
        $nextDays = app(SlotAlternativeServiceInterface::class)->getAlternatives($this->branch->id, $closed->date->toDateString(), '', 2);
        $this->assertSame([$open->date->toDateString()], array_column($nextDays, 'date'));
        $this->assertNotContains($closedNextDay->date->toDateString(), array_column($nextDays, 'date'));
        $this->assertFalse(app(SlotAvailabilityServiceInterface::class)->checkSlotAvailability($this->branch->id, $closed->date->toDateString(), '13:00', 1)['is_available']);
    }

    public function test_pelanggan_tidak_bisa_pindah_jadwal_ke_tanggal_tutup(): void
    {
        $reservation = $this->reservation($this->slot(1));
        $target = $this->slot(3);
        $this->close();

        $outcome = app(ReservationStatusService::class)->reschedule($reservation, $target);
        $this->assertFalse($outcome['ok']);
        $this->assertSame('Cabang tutup pada tanggal itu. Silakan pilih tanggal lain.', $outcome['message']);
        $this->assertSame([], $outcome['alternatives']);
        $this->assertNotSame($target->id, $reservation->refresh()->capacity_slot_id);

        $option = app(ReservationStatusService::class)->upcomingBranchSlots($reservation)->firstWhere('id', $target->id);
        $this->assertTrue($option['closed']);
        $this->assertFalse($option['enough']);
        $this->assertStringEndsWith('(Tutup)', $option['label']);

        $this->withSession(['verified_reservation_id' => $reservation->id, 'verified_reservation_code' => $reservation->reservation_code])
            ->get(route('reservation.status'))
            ->assertSee('data-closed="1"', false);
    }

    public function test_penutupan_panjang_tidak_menghabiskan_daftar_jadwal_baru(): void
    {
        $reservation = $this->reservation($this->slot(1));
        foreach (range(2, 50) as $day) {
            $this->slot($day);
        }
        $this->close(2, 46);

        $options = app(ReservationStatusService::class)->upcomingBranchSlots($reservation);
        $this->assertSame(4, $options->where('closed', false)->where('is_current', false)->count());
    }

    public function test_admin_tidak_bisa_menjadwal_ulang_ke_tanggal_tutup(): void
    {
        $reservation = $this->reservation($this->slot(1));
        $target = $this->slot(3);
        $this->close();
        $this->signIn();

        $this->get(route('admin.reservations.show', $reservation))
            ->assertOk()
            ->assertDontSee('value="'.$target->date->toDateString().'|13:00"', false);
        $this->post(route('admin.reservations.reschedule', $reservation), [
            'reservation_date' => $target->date->toDateString(),
            'reservation_time' => '13:00',
        ])->assertSessionHasErrors(['reservation_date' => 'Cabang tutup pada tanggal itu. Pilih tanggal lain.']);
        $this->assertNotSame($target->id, $reservation->refresh()->capacity_slot_id);
    }

    public function test_admin_menutup_cabang_sendiri_dan_melihat_reservasi_yang_terdampak(): void
    {
        $affected = [
            $this->reservation($this->slot(3), 'pending', 'KENA-1'),
            $this->reservation($this->slot(4, start: '09:00'), 'rescheduled', 'KENA-2'),
        ];
        $this->reservation($this->slot(3, start: '17:00'), 'canceled', 'BATAL-1');
        $this->reservation($this->slot(6), code: 'LUAR-1');
        $this->reservation($this->slot(3, $this->other), code: 'CABANG-LAIN');
        $admin = $this->signIn();

        $this->from(route('admin.closures.index'))->followingRedirects()
            ->post(route('admin.closures.store'), $this->formData())
            ->assertOk()
            ->assertSee('Ada 2 reservasi aktif pada tanggal tutup.')
            ->assertSee(route('admin.reservations.show', $affected[0]), false)
            ->assertSee('KENA-2')
            ->assertSee('2 reservasi')
            ->assertSee('Acara keluarga')
            ->assertDontSee('BATAL-1')
            ->assertDontSee('LUAR-1')
            ->assertDontSee('CABANG-LAIN');

        $this->assertDatabaseHas('branch_closures', ['branch_id' => $this->branch->id, 'created_by' => $admin->id]);
        $this->assertSame('pending', $affected[0]->refresh()->status->value);
        $this->get(route('admin.closures.index'))->assertSee('2 reservasi')->assertSee('KENA-1');
    }

    public function test_isolasi_cabang_pada_halaman_tutup(): void
    {
        $foreign = $this->close(branch: $this->other, reason: 'Rahasia cabang lain');
        $this->signIn();

        $this->get(route('admin.closures.index'))->assertOk()->assertDontSee('Rahasia cabang lain')->assertDontSee('name="branch_id"', false);
        $this->post(route('admin.closures.store'), $this->formData(['branch_id' => $this->other->id]))->assertForbidden();
        $this->delete(route('admin.closures.destroy', $foreign))->assertForbidden();
        $this->assertDatabaseCount('branch_closures', 1);
    }

    public function test_tamu_dan_admin_tanpa_cabang_ditolak(): void
    {
        $this->get(route('admin.closures.index'))->assertRedirect(route('login'));
        $this->signIn(attributes: ['branch_id' => null]);
        $this->get(route('admin.closures.index'))->assertForbidden();
        $this->post(route('admin.closures.store'), $this->formData())->assertForbidden();
    }

    public function test_owner_menutup_cabang_mana_pun_lalu_membukanya_lagi(): void
    {
        $slot = $this->slot(3, $this->other);
        $this->signIn('owner');

        $this->post(route('admin.closures.store'), $this->formData(['branch_id' => $this->other->id, 'reason' => '']))
            ->assertRedirect(route('admin.closures.index'))
            ->assertSessionMissing('affected_reservations');
        $closure = BranchClosure::sole();
        $this->assertFalse((new QuotaService)->checkAvailability($slot)['is_available']);
        $this->get(route('admin.closures.index'))->assertSee('data-confirm="Buka lagi Nabe Coffee Batikan', false);

        $this->delete(route('admin.closures.destroy', $closure))->assertRedirect(route('admin.closures.index'));
        $this->assertDatabaseCount('branch_closures', 0);
        $this->assertTrue((new QuotaService)->checkAvailability($slot)['is_available']);
    }

    public function test_validasi_tanggal_tutup(): void
    {
        $this->signIn('owner');
        $day = fn (int $n) => today()->addDays($n)->toDateString();
        $post = fn (array $data) => $this->post(route('admin.closures.store'), $this->formData($data + ['branch_id' => $this->branch->id]));

        $post(['date_from' => $day(-1)])->assertSessionHasErrors('date_from');
        $post(['date_from' => $day(5), 'date_to' => $day(4)])->assertSessionHasErrors('date_to');
        $post(['date_from' => $day(1), 'date_to' => $day(61)])->assertSessionHasErrors(['date_to' => 'Sekali tutup paling lama 60 hari.']);
        $post(['date_from' => 'besok'])->assertSessionHasErrors('date_from');
        $post(['reason' => str_repeat('a', 151)])->assertSessionHasErrors('reason');
        $this->post(route('admin.closures.store'), $this->formData())->assertSessionHasErrors('branch_id');
        $this->assertDatabaseCount('branch_closures', 0);

        $post(['date_from' => $day(0), 'date_to' => $day(59)])->assertSessionHasNoErrors();
    }

    public function test_daftar_hanya_penutupan_berjalan_dan_mendatang(): void
    {
        $this->close(-5, -1, reason: 'Sudah lewat');
        $this->close(-1, 1, reason: 'Sedang berjalan');
        $this->signIn();

        $this->get(route('admin.closures.index'))->assertSee('Sedang berjalan')->assertDontSee('Sudah lewat');
    }

    public function test_halaman_kuota_dan_menu_samping_menuju_tutup_cabang(): void
    {
        $slot = $this->slot();
        $this->close();
        $this->signIn('owner');

        $this->get(route('admin.capacity-slots.index'))->assertSee(route('admin.closures.index'), false)->assertSee('Tutup');
        $this->get(route('admin.capacity-slots.show', $slot))->assertSee('Tutup');
        $this->signIn();
        $this->get(route('admin.dashboard'))->assertSee(route('admin.closures.index'), false)->assertSee(route('admin.menus.index'), false);
    }

    public function test_footer_shows_closed_branch_as_closed_today(): void
    {
        $this->travelTo(today()->setTime(10, 0));
        Branch::query()->update(['opens_at' => '07:00', 'closes_at' => '23:59']);

        $this->get('/')->assertSee('Semua cabang buka.')->assertDontSee('data-footer-closed', false);

        BranchClosure::create(['branch_id' => $this->branch->id, 'date_from' => today(), 'date_to' => today()]);
        $this->get('/')->assertSee('1 cabang buka.')->assertSee('data-footer-closed', false);

        $this->travel(1)->days();
        $this->get('/')->assertSee('Semua cabang buka.');
    }
}
