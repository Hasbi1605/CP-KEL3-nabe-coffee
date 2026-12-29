<?php

namespace Tests\Feature\Admin;

use App\Enums\ReservationStatus;
use App\Mail\ReservationNotificationMail;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Customer;
use App\Models\Reservation;
use App\Models\User;
use App\Services\QuotaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ReservationStatusTest extends TestCase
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

    private function branchAdmin(?Branch $branch = null): User
    {
        $this->withSession(['two_factor.passed' => true]);

        return User::factory()->branchAdmin()->create([
            'branch_id' => $branch?->id ?? Branch::factory(),
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);
    }

    private function slotFor(Branch $branch, string $date, string $startTime = '09:00:00', int $maxQuota = 20, int $walkIn = 0): CapacitySlot
    {
        return CapacitySlot::factory()->create([
            'branch_id' => $branch->id,
            'date' => $date,
            'start_time' => $startTime,
            'end_time' => '12:00:00',
            'max_quota' => $maxQuota,
            'estimated_walk_in' => $walkIn,
        ]);
    }

    private function customerNamed(string $name): Customer
    {
        return Customer::factory()->create(['name' => $name]);
    }

    public function test_owner_dapat_melihat_daftar_reservasi_hari_ini(): void
    {
        $today = Reservation::factory()->create([
            'customer_id' => $this->customerNamed('Tamu Hari Ini')->id,
            'reservation_date' => today()->format('Y-m-d'),
        ]);
        Reservation::factory()->create([
            'customer_id' => $this->customerNamed('Tamu Besok')->id,
            'reservation_date' => today()->addDay()->format('Y-m-d'),
        ]);

        $this->actingAs($this->owner())->get(route('admin.reservations.index'))
            ->assertOk()
            ->assertSee('Tamu Hari Ini')
            ->assertDontSee('Tamu Besok')
            ->assertSee($today->branch->name);
    }

    public function test_owner_dapat_memfilter_semua_tanggal_reservasi(): void
    {
        Reservation::factory()->create([
            'customer_id' => $this->customerNamed('Tamu Kemarin')->id,
            'reservation_date' => today()->subDay()->format('Y-m-d'),
        ]);
        Reservation::factory()->create([
            'customer_id' => $this->customerNamed('Tamu Hari Ini')->id,
            'reservation_date' => today()->format('Y-m-d'),
        ]);
        Reservation::factory()->create([
            'customer_id' => $this->customerNamed('Tamu Besok')->id,
            'reservation_date' => today()->addDay()->format('Y-m-d'),
        ]);

        $this->actingAs($this->owner());

        foreach (['all', ''] as $dateParam) {
            $response = $this->get(route('admin.reservations.index', ['date' => $dateParam]));
            $response->assertOk()
                ->assertSee('Semua Tanggal Reservasi')
                ->assertSee('Tamu Kemarin')
                ->assertSee('Tamu Hari Ini')
                ->assertSee('Tamu Besok')
                ->assertSee('Hari ini')
                ->assertSee(today()->translatedFormat('d M Y').', ');

            $dates = $response->viewData('reservations')
                ->getCollection()
                ->map(fn (Reservation $r) => $r->reservation_date->format('Y-m-d'))
                ->all();

            $this->assertSame([
                today()->addDay()->format('Y-m-d'),
                today()->format('Y-m-d'),
                today()->subDay()->format('Y-m-d'),
            ], $dates);
        }
    }

    public function test_daftar_reservasi_punya_wadah_scroll_horizontal(): void
    {
        Reservation::factory()->create(['reservation_date' => today()->format('Y-m-d')]);

        // Tabel yang lebar harus menggulir di dalam wadahnya, bukan
        // membuat seluruh halaman melebar di layar sempit.
        $this->actingAs($this->owner())->get(route('admin.reservations.index'))
            ->assertOk()
            ->assertSee('overflow-x-auto', false);
    }

    public function test_admin_cabang_hanya_melihat_reservasi_cabangnya(): void
    {
        $ownBranch = Branch::factory()->create();
        $otherBranch = Branch::factory()->create();
        $admin = $this->branchAdmin($ownBranch);

        $ownSlot = $this->slotFor($ownBranch, today()->format('Y-m-d'));
        $otherSlot = $this->slotFor($otherBranch, today()->format('Y-m-d'));

        Reservation::factory()->create([
            'customer_id' => $this->customerNamed('Tamu Cabang Sendiri')->id,
            'branch_id' => $ownBranch->id,
            'capacity_slot_id' => $ownSlot->id,
            'reservation_date' => today()->format('Y-m-d'),
        ]);
        Reservation::factory()->create([
            'customer_id' => $this->customerNamed('Tamu Cabang Lain')->id,
            'branch_id' => $otherBranch->id,
            'capacity_slot_id' => $otherSlot->id,
            'reservation_date' => today()->format('Y-m-d'),
        ]);

        $this->actingAs($admin)->get(route('admin.reservations.index'))
            ->assertOk()
            ->assertSee('Tamu Cabang Sendiri')
            ->assertDontSee('Tamu Cabang Lain');
    }

    public function test_owner_dapat_menerima_reservasi(): void
    {
        $reservation = Reservation::factory()->forStatus(ReservationStatus::Pending)->create();

        $response = $this->actingAs($this->owner())
            ->post(route('admin.reservations.accept', $reservation));

        $response->assertRedirect();
        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id,
            'status' => ReservationStatus::Confirmed->value,
        ]);
    }

    public function test_owner_dapat_menolak_reservasi(): void
    {
        $reservation = Reservation::factory()->forStatus(ReservationStatus::Pending)->create();

        $response = $this->actingAs($this->owner())
            ->post(route('admin.reservations.reject', $reservation));

        $response->assertRedirect();
        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id,
            'status' => ReservationStatus::Canceled->value,
        ]);
    }

    public function test_reservasi_terkonfirmasi_yang_dibatalkan_memakai_label_alasan_pembatalan(): void
    {
        $reservation = Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create();

        $this->actingAs($this->owner())->post(route('admin.reservations.reject', $reservation), ['reason' => 'Listrik padam'])->assertSessionHasNoErrors();
        $this->get(route('admin.reservations.show', $reservation))->assertOk()
            ->assertSee('Alasan pembatalan')->assertSee('Listrik padam')->assertDontSee('Alasan ditolak');
    }

    public function test_check_in_sebelum_hari_kunjungan_ditolak(): void
    {
        $slot = $this->slotFor(Branch::factory()->create(), today()->addDay()->toDateString(), '09:00:00');
        $reservation = Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create([
            'branch_id' => $slot->branch_id,
            'capacity_slot_id' => $slot->id,
            'reservation_date' => today()->addDay()->toDateString(),
        ]);
        $checkIn = route('admin.reservations.check-in', $reservation);

        $this->actingAs($this->owner())->get(route('admin.reservations.show', $reservation))->assertOk()->assertDontSee($checkIn, false);
        $this->post($checkIn)->assertSessionHasErrors('status');
        $this->assertSame(ReservationStatus::Confirmed, $reservation->fresh()->status);

        $this->travelTo(today()->addDay()->setTime(8, 0));
        $this->get(route('admin.reservations.show', $reservation))->assertOk()->assertSee($checkIn, false);
        $this->post($checkIn)->assertSessionHasNoErrors();
        $this->assertSame(ReservationStatus::Completed, $reservation->fresh()->status);
    }

    public function test_owner_dapat_check_in_reservasi_yang_dikonfirmasi(): void
    {
        $reservation = Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create(['reservation_date' => today()]);

        $response = $this->actingAs($this->owner())
            ->post(route('admin.reservations.check-in', $reservation));

        $response->assertRedirect();
        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id,
            'status' => ReservationStatus::Completed->value,
        ]);
    }

    public function test_owner_dapat_menjadwal_ulang_reservasi(): void
    {
        $branch = Branch::factory()->create();
        $oldSlot = $this->slotFor($branch, today()->format('Y-m-d'), '09:00:00');
        $newDate = today()->addDays(2)->format('Y-m-d');
        $newSlot = $this->slotFor($branch, $newDate, '14:00:00');

        $reservation = Reservation::factory()->forStatus(ReservationStatus::Pending)->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $oldSlot->id,
            'reservation_date' => today()->format('Y-m-d'),
        ]);
        $code = $reservation->reservation_code;

        $response = $this->actingAs($this->owner())
            ->post(route('admin.reservations.reschedule', $reservation), [
                'reservation_date' => $newDate,
                'reservation_time' => '14:00',
            ]);

        $response->assertRedirect(route('admin.reservations.show', $reservation));

        // Kolom date tersimpan sebagai datetime di SQLite, jadi tanggal
        // dicek lewat model, bukan assertDatabaseHas.
        $reservation->refresh();
        $this->assertSame($newDate, $reservation->reservation_date->format('Y-m-d'));
        $this->assertSame($newSlot->id, $reservation->capacity_slot_id);
        $this->assertSame(ReservationStatus::Rescheduled, $reservation->status);
        $this->assertSame($code, $reservation->reservation_code);
    }

    public function test_admin_dapat_mengubah_jadwal_lagi_sebelum_dikonfirmasi_dan_pelanggan_dikabari_tiap_kali(): void
    {
        Mail::fake();
        $branch = Branch::factory()->create();
        $first = $this->slotFor($branch, today()->addDay()->toDateString());
        $wrong = $this->slotFor($branch, today()->addDays(2)->toDateString());
        $right = $this->slotFor($branch, today()->addDays(3)->toDateString());
        $reservation = Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $first->id,
            'reservation_date' => $first->date->toDateString(),
        ]);
        $move = fn (CapacitySlot $slot) => $this->post(route('admin.reservations.reschedule', $reservation), [
            'reservation_date' => $slot->date->toDateString(),
            'reservation_time' => '09:00',
        ]);

        $this->actingAs($this->owner());
        $move($wrong)->assertSessionHasNoErrors();
        $this->get(route('admin.reservations.show', $reservation))->assertOk()->assertSee('Ubah jadwal');
        $move($right)->assertSessionHasNoErrors();

        $reservation->refresh();
        $this->assertSame($right->id, $reservation->capacity_slot_id);
        $this->assertSame(ReservationStatus::Rescheduled, $reservation->status);
        $this->assertSame(0, (new QuotaService)->bookedGuests($wrong));
        Mail::assertSent(ReservationNotificationMail::class, 2);

        // Reservasi yang sudah selesai atau batal tetap tidak bisa dipindah.
        foreach ([ReservationStatus::Completed, ReservationStatus::Canceled] as $final) {
            $reservation->update(['status' => $final]);
            $move($wrong)->assertSessionHasErrors('status');
        }
    }

    public function test_pesan_tolak_dan_batalkan_dibedakan(): void
    {
        $this->actingAs($this->owner());

        foreach ([[ReservationStatus::Pending, 'ditolak'], [ReservationStatus::Rescheduled, 'ditolak'], [ReservationStatus::Confirmed, 'dibatalkan']] as [$status, $word]) {
            $this->post(route('admin.reservations.reject', Reservation::factory()->forStatus($status)->create()), ['reason' => 'Tempat sudah penuh'])
                ->assertSessionHas('success', "Reservasi berhasil {$word}.");
        }
    }

    public function test_jadwal_ulang_tanpa_slot_kuota_ditolak(): void
    {
        $branch = Branch::factory()->create();
        $slot = $this->slotFor($branch, today()->format('Y-m-d'), '09:00:00');

        $reservation = Reservation::factory()->forStatus(ReservationStatus::Pending)->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'reservation_date' => today()->format('Y-m-d'),
        ]);

        // Tidak ada slot untuk tanggal + jam baru ini.
        $this->actingAs($this->owner())
            ->post(route('admin.reservations.reschedule', $reservation), [
                'reservation_date' => today()->addDays(2)->format('Y-m-d'),
                'reservation_time' => '14:00',
            ])
            ->assertSessionHasErrors('reservation_time');

        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id,
            'status' => ReservationStatus::Pending->value,
        ]);
    }

    public function test_transisi_tidak_valid_ditolak_dengan_error_validasi(): void
    {
        $completed = Reservation::factory()->forStatus(ReservationStatus::Completed)->create();

        // Reservasi yang sudah selesai tidak bisa diterima lagi.
        $this->actingAs($this->owner())
            ->post(route('admin.reservations.accept', $completed))
            ->assertSessionHasErrors('status');

        $this->assertDatabaseHas('reservations', [
            'id' => $completed->id,
            'status' => ReservationStatus::Completed->value,
        ]);

        // Reservasi yang masih menunggu tidak bisa langsung check-in.
        $pending = Reservation::factory()->forStatus(ReservationStatus::Pending)->create();

        $this->actingAs($this->owner())
            ->post(route('admin.reservations.check-in', $pending))
            ->assertSessionHasErrors('status');
    }

    public function test_jadwal_ulang_dengan_tanggal_lewat_ditolak(): void
    {
        $reservation = Reservation::factory()->forStatus(ReservationStatus::Pending)->create();

        $this->actingAs($this->owner())
            ->post(route('admin.reservations.reschedule', $reservation), [
                'reservation_date' => today()->subDay()->format('Y-m-d'),
                'reservation_time' => '14:00',
            ])
            ->assertSessionHasErrors('reservation_date');

        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id,
            'status' => ReservationStatus::Pending->value,
        ]);
    }

    public function test_jadwal_ulang_dengan_format_jam_salah_ditolak(): void
    {
        $reservation = Reservation::factory()->forStatus(ReservationStatus::Pending)->create();

        $this->actingAs($this->owner())
            ->post(route('admin.reservations.reschedule', $reservation), [
                'reservation_date' => today()->addDay()->format('Y-m-d'),
                'reservation_time' => '25:99',
            ])
            ->assertSessionHasErrors('reservation_time');
    }

    public function test_admin_cabang_ditolak_mengubah_reservasi_cabang_lain(): void
    {
        $ownBranch = Branch::factory()->create();
        $otherBranch = Branch::factory()->create();
        $admin = $this->branchAdmin($ownBranch);

        $otherSlot = $this->slotFor($otherBranch, today()->format('Y-m-d'));

        $foreign = Reservation::factory()->forStatus(ReservationStatus::Pending)->create([
            'branch_id' => $otherBranch->id,
            'capacity_slot_id' => $otherSlot->id,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.reservations.accept', $foreign))
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('admin.reservations.show', $foreign))
            ->assertForbidden();

        $this->assertDatabaseHas('reservations', [
            'id' => $foreign->id,
            'status' => ReservationStatus::Pending->value,
        ]);
    }

    public function test_admin_cabang_bisa_mengelola_reservasi_cabangnya(): void
    {
        $branch = Branch::factory()->create();
        $admin = $this->branchAdmin($branch);
        $slot = $this->slotFor($branch, today()->format('Y-m-d'));

        $reservation = Reservation::factory()->forStatus(ReservationStatus::Pending)->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.reservations.accept', $reservation))
            ->assertRedirect();

        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id,
            'status' => ReservationStatus::Confirmed->value,
        ]);
    }

    public function test_guest_diarahkan_ke_login(): void
    {
        $reservation = Reservation::factory()->create();

        $this->get(route('admin.reservations.index'))->assertRedirect(route('login'));
        $this->get(route('admin.reservations.show', $reservation))->assertRedirect(route('login'));
        $this->post(route('admin.reservations.accept', $reservation))->assertRedirect(route('login'));
    }

    public function test_penanda_rombongan_besar_ditampilkan(): void
    {
        Reservation::factory()->largeGroup()->create([
            'reservation_date' => today()->format('Y-m-d'),
            'guest_count' => 12,
        ]);

        $this->actingAs($this->owner())->get(route('admin.reservations.index'))
            ->assertOk()
            ->assertSee('Prioritas tinggi');
    }

    public function test_penanda_kuota_penuh_memakai_sisa_kuota_per_slot(): void
    {
        $branch = Branch::factory()->create();
        $today = today()->format('Y-m-d');
        $tomorrow = today()->addDay()->format('Y-m-d');

        // Slot hari ini penuh: kuota 2, sudah terbooking 2 tamu.
        $fullSlot = $this->slotFor($branch, $today, '09:00:00', 2, 0);
        Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $fullSlot->id,
            'reservation_date' => $today,
            'guest_count' => 2,
        ]);

        // Slot besok masih tersedia: kuota 10, belum ada booking.
        $freeSlot = $this->slotFor($branch, $tomorrow, '09:00:00', 10, 0);
        Reservation::factory()->forStatus(ReservationStatus::Pending)->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $freeSlot->id,
            'reservation_date' => $tomorrow,
            'guest_count' => 1,
        ]);

        $this->actingAs($this->owner())
            ->get(route('admin.reservations.index', ['date' => $today]))
            ->assertOk()
            ->assertSee('Kuota penuh');

        $this->actingAs($this->owner())
            ->get(route('admin.reservations.index', ['date' => $tomorrow]))
            ->assertOk()
            ->assertDontSee('Kuota penuh');
    }

    public function test_owner_dapat_memfilter_daftar_per_cabang(): void
    {
        $branchA = Branch::factory()->create();
        $branchB = Branch::factory()->create();
        $slotA = $this->slotFor($branchA, today()->format('Y-m-d'));
        $slotB = $this->slotFor($branchB, today()->format('Y-m-d'));

        Reservation::factory()->create([
            'customer_id' => $this->customerNamed('Tamu Cabang A')->id,
            'branch_id' => $branchA->id,
            'capacity_slot_id' => $slotA->id,
            'reservation_date' => today()->format('Y-m-d'),
        ]);
        Reservation::factory()->create([
            'customer_id' => $this->customerNamed('Tamu Cabang B')->id,
            'branch_id' => $branchB->id,
            'capacity_slot_id' => $slotB->id,
            'reservation_date' => today()->format('Y-m-d'),
        ]);

        $this->actingAs($this->owner())
            ->get(route('admin.reservations.index', ['branch_id' => $branchA->id]))
            ->assertOk()
            ->assertSee('Tamu Cabang A')
            ->assertDontSee('Tamu Cabang B');
    }

    public function test_filter_tanggal_tidak_valid_kembali_ke_hari_ini(): void
    {
        Reservation::factory()->create([
            'customer_id' => $this->customerNamed('Tamu Hari Ini')->id,
            'reservation_date' => today()->format('Y-m-d'),
        ]);

        $this->actingAs($this->owner())
            ->get(route('admin.reservations.index', ['date' => 'bukan-tanggal']))
            ->assertOk()
            ->assertSee('Tamu Hari Ini');
    }

    public function test_admin_cabang_lain_selalu_mendapat_403_bukan_422_saat_menembak_aksi_reservasi(): void
    {
        $branchA = Branch::factory()->create();
        $branchB = Branch::factory()->create();
        $slotB = $this->slotFor($branchB, today()->format('Y-m-d'));

        // Reservasi sudah Completed: sebelumnya FormRequest mengembalikan 422
        // yang membocorkan status reservasi cabang lain sebelum Policy dijalankan.
        $reservationB = Reservation::factory()->forStatus(ReservationStatus::Completed)->create([
            'branch_id' => $branchB->id,
            'capacity_slot_id' => $slotB->id,
            'reservation_date' => today()->format('Y-m-d'),
        ]);

        $adminA = $this->branchAdmin($branchA);

        $this->actingAs($adminA)
            ->post(route('admin.reservations.accept', $reservationB))
            ->assertForbidden();

        $this->actingAs($adminA)
            ->post(route('admin.reservations.reschedule', $reservationB), [
                'reservation_date' => today()->format('Y-m-d'),
                'reservation_time' => '09:00',
            ])
            ->assertForbidden();

        $this->actingAs($adminA)
            ->post(route('admin.reservations.payment', $reservationB), [
                'payment_status' => 'paid_in_full',
            ])
            ->assertForbidden();
    }

    public function test_branch_admin_tanpa_branch_id_ditolak_403(): void
    {
        $branch = Branch::factory()->create();
        Reservation::factory()->create([
            'branch_id' => $branch->id,
            'reservation_date' => today()->format('Y-m-d'),
        ]);

        $orphanAdmin = User::factory()->branchAdmin()->create([
            'branch_id' => null,
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);

        $this->actingAs($orphanAdmin)
            ->withSession(['two_factor.passed' => true])
            ->get(route('admin.reservations.index'))
            ->assertForbidden();
    }
}
