<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Customer;
use App\Models\Inquiry;
use App\Models\Reservation;
use App\Models\User;
use App\Services\QuotaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Proposal acara yang disetujui memesan tempat dan memotong kuota (8.5). */
class EventBookingTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private CapacitySlot $morning;

    private CapacitySlot $noon;

    private Inquiry $inquiry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-24 12:00:00');
        $this->branch = Branch::factory()->create(['name' => 'Nabe Coffee Demangan']);
        $this->morning = $this->slot('2027-01-23', '09:00:00', '12:00:00', 30);
        $this->noon = $this->slot('2027-01-23', '13:00:00', '16:00:00', 60);
        $this->inquiry = Inquiry::factory()->proposal()->create([
            'branch_id' => $this->branch->id, 'event_date' => '2027-01-23', 'guests' => 40, 'status' => 'approved',
            'name' => 'Sinta Ayu', 'whatsapp' => '6281234567890', 'event_name' => 'Festival Kopi',
        ]);
    }

    private function slot(string $date, string $start, string $end, int $quota, ?Branch $branch = null): CapacitySlot
    {
        return CapacitySlot::factory()->create([
            'branch_id' => ($branch ?? $this->branch)->id, 'date' => $date, 'start_time' => $start, 'end_time' => $end, 'max_quota' => $quota, 'estimated_walk_in' => 0,
        ]);
    }

    private function signIn(?Branch $branch = null): static
    {
        return $this->actingAs(User::factory()->branchAdmin()->create([
            'branch_id' => ($branch ?? $this->branch)->id, 'two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now(),
        ]))->withSession(['two_factor.passed' => true]);
    }

    /** @param  list<int>  $slots */
    private function book(array $slots): TestResponse
    {
        return $this->post(route('admin.inquiries.book', $this->inquiry), ['slots' => $slots]);
    }

    private function remaining(CapacitySlot $slot): int
    {
        return app(QuotaService::class)->checkAvailability($slot)['remaining_quota'];
    }

    public function test_memesan_beberapa_sesi_memotong_kuota(): void
    {
        $customer = Customer::factory()->create(['phone' => '081234567890', 'name' => 'Nama Lama']);

        $this->signIn()->get(route('admin.inquiries.show', $this->inquiry))
            ->assertSee('Memakai semua 30 kursi yang tersisa')->assertSee('40 dari 60 kursi yang tersisa');
        $this->book([$this->morning->id, $this->noon->id])->assertSessionHasNoErrors();

        $this->assertSame([0, 20], [$this->remaining($this->morning), $this->remaining($this->noon)]);
        $reservation = Reservation::query()->oldest('id')->first();
        $this->assertSame(ReservationStatus::Confirmed, $reservation->status);
        $this->assertSame([$customer->id, 'Sinta Ayu', 'Festival Kopi', true], [$reservation->customer_id, $reservation->contactName(), $reservation->event_purpose, $reservation->is_large_group]);
        $this->assertStringContainsString('Acara 40 orang', $reservation->notes);
        $this->assertSame(PaymentStatus::NotRequired, $reservation->payment->status);

        $this->get(route('admin.inquiries.show', $this->inquiry))->assertSee('Pukul 09.00–12.00, 30 kursi')->assertDontSee('Pesan tempatnya');
        $this->get(route('admin.reservations.show', $reservation))->assertSee($this->inquiry->code);
        $this->assertStringContainsString('Sabtu, 23 Januari 2027, pukul 09.00–12.00, 13.00–16.00', $this->inquiry->refresh()->whatsappMessage());

        $this->withSession(['verified_submission' => ['id' => $this->inquiry->id, 'code' => $this->inquiry->code]])
            ->get(route('reservation.status'))->assertSee('09.00–12.00, 13.00–16.00');
    }

    public function test_sesi_ganda_penuh_atau_milik_tanggal_dan_cabang_lain_ditolak(): void
    {
        $this->signIn()->book([])->assertSessionHasErrors('slots');
        $this->book([$this->slot('2027-01-24', '09:00:00', '12:00:00', 30)->id])->assertSessionHasErrors('slots');
        $this->book([$this->slot('2027-01-23', '09:00:00', '12:00:00', 30, Branch::factory()->create())->id])->assertSessionHasErrors('slots');

        $this->book([$this->morning->id])->assertSessionHasNoErrors();
        $this->book([$this->morning->id])->assertSessionHasErrors('slots');

        Reservation::factory()->create(['branch_id' => $this->branch->id, 'capacity_slot_id' => $this->noon->id, 'guest_count' => 60, 'status' => 'pending', 'reservation_date' => '2027-01-23']);
        $this->book([$this->noon->id])->assertSessionHasErrors('slots');
        $this->assertSame(1, $this->inquiry->reservations()->count());
    }

    public function test_satu_sesi_penuh_membatalkan_seluruh_pemesanan(): void
    {
        Reservation::factory()->create(['branch_id' => $this->branch->id, 'capacity_slot_id' => $this->noon->id, 'guest_count' => 60, 'status' => 'pending', 'reservation_date' => '2027-01-23']);
        $this->signIn()->book([$this->morning->id, $this->noon->id])->assertSessionHasErrors('slots');
        $this->assertSame(0, $this->inquiry->reservations()->count());
    }

    public function test_hanya_proposal_yang_disetujui_dan_belum_lewat(): void
    {
        $this->signIn();
        $this->inquiry->update(['status' => 'discussing']);
        $this->get(route('admin.inquiries.show', $this->inquiry))->assertDontSee('Tempat untuk acara');
        $this->book([$this->morning->id])->assertSessionHasErrors('slots');

        $this->inquiry->update(['status' => 'approved']);
        $this->travelTo('2027-01-24 08:00:00');
        $this->signIn()->book([$this->morning->id])->assertSessionHasErrors('slots');
        $this->assertSame(0, Reservation::count());
    }

    public function test_admin_cabang_lain_ditolak(): void
    {
        $this->signIn(Branch::factory()->create())->book([$this->morning->id])->assertForbidden();
    }

    public function test_reservasi_tetap_ada_saat_proposal_ditolak_atau_dihapus(): void
    {
        $this->signIn()->book([$this->morning->id]);
        $this->inquiry->update(['status' => 'rejected']);
        $this->get(route('admin.inquiries.show', $this->inquiry))->assertSee('tempatnya masih dipesan');

        $this->inquiry->delete();
        $this->assertNull(Reservation::query()->sole()->inquiry_id);
    }

    public function test_sesi_yang_dibatalkan_bisa_dipesan_lagi_dan_tanpa_kuota_diberi_tahu(): void
    {
        $this->signIn()->book([$this->morning->id]);
        Reservation::query()->sole()->update(['status' => ReservationStatus::Canceled]);
        $this->book([$this->morning->id])->assertSessionHasNoErrors();

        $this->inquiry->update(['event_date' => '2027-03-01']);
        $this->inquiry->reservations()->update(['status' => 'canceled']);
        $this->get(route('admin.inquiries.show', $this->inquiry))->assertSee('Belum ada kuota di tanggal acara ini');
    }
}
