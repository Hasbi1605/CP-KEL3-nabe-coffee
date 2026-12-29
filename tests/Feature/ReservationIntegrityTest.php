<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Customer;
use App\Models\Reservation;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ReservationIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private function verifiedOwner(): User
    {
        $this->withSession(['two_factor.passed' => true]);

        return User::factory()->owner()->create([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);
    }

    public function test_reservasi_menyimpan_event_purpose_facilities_dan_notes_serta_menandai_prioritas_tinggi(): void
    {
        $branch = Branch::factory()->create();
        $date = now()->addDay()->format('Y-m-d');
        CapacitySlot::factory()->create([
            'branch_id' => $branch->id,
            'date' => $date,
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
            'max_quota' => 20,
            'estimated_walk_in' => 0,
        ]);

        $this->post(route('reservation.store'), [
            'branch_id' => $branch->id,
            'reservation_date' => $date,
            'reservation_time' => '09:00',
            'guests' => 4,
            'preorder_pathway' => 'outlet',
            'event_purpose' => 'Rapat Proyek',
            'facilities' => ['Meeting room', 'Terminal charger'],
            'notes' => 'Mohon disiapkan papan tulis.',
            'customer_name' => 'Sinta Dewi',
            'customer_phone' => '081234567890',
            'customer_email' => 'sinta@example.com',
            'payment_scheme' => 'outlet',
        ])->assertRedirect(route('reservation.create', ['step' => 6]));

        $reservation = Reservation::query()->firstOrFail();

        $this->assertSame('Rapat Proyek', $reservation->event_purpose);
        $this->assertSame(['Meeting room', 'Terminal charger'], $reservation->facilities);
        $this->assertSame('Mohon disiapkan papan tulis.', $reservation->notes);
        $this->assertTrue($reservation->is_large_group);
    }

    public function test_creating_hook_tidak_menimpa_flag_prioritas_tinggi_yang_sudah_true(): void
    {
        $branch = Branch::factory()->create();
        $slot = CapacitySlot::factory()->create(['branch_id' => $branch->id]);

        $reservation = Reservation::create([
            'customer_id' => Customer::factory()->create()->id,
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'reservation_date' => $slot->date->format('Y-m-d'),
            'guest_count' => 3,
            'status' => ReservationStatus::Pending,
            'is_large_group' => true,
        ]);

        $this->assertTrue($reservation->fresh()->is_large_group);
    }

    public function test_reschedule_admin_ditolak_bila_sisa_kuota_slot_tujuan_tidak_mencukupi(): void
    {
        $branch = Branch::factory()->create();
        $today = today()->format('Y-m-d');
        $tomorrow = today()->addDay()->format('Y-m-d');

        $sourceSlot = CapacitySlot::factory()->create([
            'branch_id' => $branch->id,
            'date' => $today,
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
            'max_quota' => 20,
            'estimated_walk_in' => 0,
        ]);

        $fullTargetSlot = CapacitySlot::factory()->create([
            'branch_id' => $branch->id,
            'date' => $tomorrow,
            'start_time' => '13:00:00',
            'end_time' => '16:00:00',
            'max_quota' => 5,
            'estimated_walk_in' => 0,
        ]);

        // Isi slot tujuan dengan 3 tamu sehingga sisa hanya 2.
        Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $fullTargetSlot->id,
            'reservation_date' => $tomorrow,
            'guest_count' => 3,
        ]);

        // Reservasi 4 tamu tidak boleh pindah ke slot bersisa 2.
        $reservation = Reservation::factory()->forStatus(ReservationStatus::Pending)->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $sourceSlot->id,
            'reservation_date' => $today,
            'guest_count' => 4,
        ]);

        $this->actingAs($this->verifiedOwner())
            ->post(route('admin.reservations.reschedule', $reservation), [
                'reservation_date' => $tomorrow,
                'reservation_time' => '13:00',
            ])
            ->assertSessionHasErrors('reservation_time');

        $this->assertSame($sourceSlot->id, $reservation->fresh()->capacity_slot_id);
    }

    public function test_owner_tidak_dapat_menurunkan_max_quota_di_bawah_tamu_terbooked(): void
    {
        $branch = Branch::factory()->create();
        $date = today()->addDay()->format('Y-m-d');
        $slot = CapacitySlot::factory()->create([
            'branch_id' => $branch->id,
            'date' => $date,
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
            'max_quota' => 20,
            'estimated_walk_in' => 2,
        ]);

        Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'reservation_date' => $date,
            'guest_count' => 12,
        ]);

        $this->actingAs($this->verifiedOwner())
            ->put(route('admin.capacity-slots.update', $slot), [
                'branch_id' => $branch->id,
                'date' => $date,
                'start_time' => '09:00',
                'end_time' => '12:00',
                'max_quota' => 10,
                'estimated_walk_in' => 2,
            ])
            ->assertSessionHasErrors('max_quota');

        $this->assertSame(20, $slot->fresh()->max_quota);
    }

    public function test_generate_code_tidak_tabrakan_setelah_penghapusan_reservasi_sebelumnya(): void
    {
        $branch = Branch::factory()->create();
        $date = today()->addDay()->format('Y-m-d');
        $slot = CapacitySlot::factory()->create(['branch_id' => $branch->id, 'date' => $date]);

        $first = Reservation::factory()->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'reservation_date' => $date,
            'reservation_code' => null,
        ]);
        $second = Reservation::factory()->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'reservation_date' => $date,
            'reservation_code' => null,
        ]);

        // Hapus reservasi pertama: kode baru harus lanjut di atas nomor tertinggi, bukan menabrak $second.
        $first->delete();

        $third = Reservation::factory()->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'reservation_date' => $date,
            'reservation_code' => null,
        ]);

        $prefix = 'NABE-'.Carbon::parse($date)->format('Ymd').'-';
        $pattern = '/^'.preg_quote($prefix, '/').'[A-HJ-NP-Z2-9]{6}$/';

        $this->assertMatchesRegularExpression($pattern, $second->reservation_code);
        $this->assertMatchesRegularExpression($pattern, $third->reservation_code);
        $this->assertNotSame($second->reservation_code, $third->reservation_code);

        // Kode kustom yang sudah ada pada tanggal yang sama tidak menghalangi pembuatan kode acak baru.
        Reservation::factory()->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'reservation_date' => $date,
            'reservation_code' => $prefix.'Z9K4PQ',
        ]);

        $fourth = Reservation::factory()->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'reservation_date' => $date,
            'reservation_code' => null,
        ]);

        $this->assertMatchesRegularExpression($pattern, $fourth->reservation_code);
        $this->assertNotSame($prefix.'Z9K4PQ', $fourth->reservation_code);
    }

    public function test_timezone_default_asia_jakarta_dan_route_reservasi_diproteksi_throttle(): void
    {
        $this->assertSame('Asia/Jakarta', config('app.timezone'));

        $storeMiddleware = Route::getRoutes()->getByName('reservation.store')?->gatherMiddleware() ?? [];
        $slotsMiddleware = Route::getRoutes()->getByName('reservation.slots')?->gatherMiddleware() ?? [];

        $this->assertTrue(collect($storeMiddleware)->contains(fn (string $m) => str_starts_with($m, 'throttle:')));
        $this->assertTrue(collect($slotsMiddleware)->contains(fn (string $m) => str_starts_with($m, 'throttle:')));
    }
}
