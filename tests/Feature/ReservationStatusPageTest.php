<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Customer;
use App\Models\Reservation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReservationStatusPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_status_page_renders_public_lookup_form_without_login(): void
    {
        $response = $this->get('/status');

        $response->assertStatus(200)
            ->assertSee('<title>Cek Status Reservasi — Nabe Coffee</title>', false)
            ->assertSee('YOUR PLANS, AT A GLANCE.')
            ->assertSee("LET'S FIND YOUR TICKET.", false)
            ->assertSee('Kode reservasi')
            ->assertSee('Nomor WhatsApp')
            ->assertSee('Cek status');
    }

    public function test_lookup_validates_required_fields_in_indonesian(): void
    {
        $response = $this->from('/status')->post('/status/cek', [
            'reservation_code' => '',
            'phone' => '',
        ]);

        $response->assertRedirect('/status')
            ->assertSessionHasErrors(['reservation_code', 'phone']);
    }

    public function test_lookup_rejects_mismatched_phone_and_does_not_leak_reservation_data(): void
    {
        $branch = Branch::factory()->create(['name' => 'Nabe Coffee Kusumanegara']);
        $slot = CapacitySlot::factory()->create([
            'branch_id' => $branch->id,
            'date' => now()->addDay()->format('Y-m-d'),
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
        ]);
        $customer = Customer::factory()->create([
            'name' => 'Rahasia Pelanggan',
            'phone' => '081234567899',
        ]);
        $reservation = Reservation::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'reservation_date' => $slot->date,
            'reservation_code' => 'NABE-20261202-0001',
            'status' => ReservationStatus::Confirmed,
        ]);

        $response = $this->followingRedirects()->post('/status/cek', [
            'reservation_code' => $reservation->reservation_code,
            'phone' => '089999999999',
        ]);

        $response->assertStatus(200)
            ->assertSee('Data reservasi tidak ditemukan.')
            ->assertDontSee('Rahasia Pelanggan')
            ->assertDontSee('Tanggal Kunjungan')
            ->assertDontSee('Status Pembayaran');

        $this->assertNull(session('verified_reservation_id'));
    }

    public function test_lookup_matches_code_case_insensitively_and_normalized_phone_showing_badges(): void
    {
        $branch = Branch::factory()->create(['name' => 'Nabe Coffee Demangan']);
        $slot = CapacitySlot::factory()->create([
            'branch_id' => $branch->id,
            'date' => now()->addDay()->format('Y-m-d'),
            'start_time' => '13:00:00',
            'end_time' => '15:00:00',
            'max_quota' => 25,
        ]);

        foreach (ReservationStatus::cases() as $index => $status) {
            $customer = Customer::factory()->create([
                'name' => 'Tamu '.$status->value,
                'phone' => '08123450000'.$index,
            ]);
            $code = 'NABE-20261202-001'.$index;
            Reservation::factory()->create([
                'customer_id' => $customer->id,
                'branch_id' => $branch->id,
                'capacity_slot_id' => $slot->id,
                'reservation_date' => $slot->date,
                'reservation_code' => $code,
                'guest_count' => $index === 0 ? 12 : 3,
                'status' => $status,
            ]);

            $response = $this->followingRedirects()->post('/status/cek', [
                'reservation_code' => strtolower($code),
                'phone' => '+62 812-3450-000'.$index,
            ]);

            $response->assertStatus(200)
                ->assertSee('Hai, Tamu '.$status->value.'.')
                ->assertSee('id="reservation-result" tabindex="-1"', false)
                ->assertSee('Salin kode')
                ->assertSee('data-timeline="'.$status->value.'"', false)
                ->assertSee($status->label())
                ->assertSee('Nabe Coffee Demangan')
                ->assertSee('13:00–15:00 WIB');

            $this->assertMatchesRegularExpression(
                '/aria-current="step"\s*>\s*<span[^>]*><\/span>\s*<small>'.preg_quote($status->label(), '/').'<\/small>\s*<\/li>/',
                $response->getContent()
            );

            if ($index === 0) {
                $response->assertSee('Prioritas tinggi');
            }

            // Hitungan hari hanya untuk kunjungan yang masih akan terjadi.
            $upcoming = ! in_array($status, [ReservationStatus::Canceled, ReservationStatus::Completed], true);
            $this->assertSame($upcoming, str_contains($response->getContent(), 'class="ticket-soon"'));
        }
    }

    public function test_status_menampilkan_acara_fasilitas_catatan_dan_alasan_pembatalan(): void
    {
        $customer = Customer::factory()->create(['phone' => '081234500001']);
        $slot = CapacitySlot::factory()->create();
        $reservation = Reservation::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $slot->branch_id,
            'capacity_slot_id' => $slot->id,
            'reservation_date' => $slot->date,
            'status' => ReservationStatus::Confirmed,
            'event_purpose' => 'Meeting',
            'facilities' => ['Meeting room', 'Proyektor'],
            'notes' => 'Dekat colokan',
        ]);
        $lookup = fn () => $this->followingRedirects()->post('/status/cek', [
            'reservation_code' => $reservation->reservation_code,
            'phone' => '081234500001',
        ])->assertOk();

        $lookup()->assertSee('Meeting &middot; Meeting room, Proyektor', false)->assertSee('Dekat colokan');

        // Alasan dari admin berlaku juga untuk reservasi yang sudah pernah dikonfirmasi.
        $reservation->update(['status' => ReservationStatus::Canceled, 'cancel_reason' => 'Listrik padam', 'event_purpose' => null, 'facilities' => null, 'notes' => null]);
        $lookup()->assertSee('reservasi ini kami batalkan. Alasannya: Listrik padam')
            ->assertSee('Kunjungan biasa &middot; Tidak ada permintaan', false)
            ->assertDontSee('<dt>Catatan</dt>', false);
    }

    public function test_verified_customer_can_reschedule_to_available_slot(): void
    {
        $branch = Branch::factory()->create(['name' => 'Nabe Coffee Soragan']);
        $oldSlot = CapacitySlot::factory()->create([
            'branch_id' => $branch->id,
            'date' => now()->addDay()->format('Y-m-d'),
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
            'max_quota' => 20,
            'estimated_walk_in' => 0,
        ]);
        $newSlot = CapacitySlot::factory()->create([
            'branch_id' => $branch->id,
            'date' => now()->addDays(2)->format('Y-m-d'),
            'start_time' => '14:00:00',
            'end_time' => '17:00:00',
            'max_quota' => 20,
            'estimated_walk_in' => 0,
        ]);

        $customer = Customer::factory()->create(['phone' => '081222333444']);
        $reservation = Reservation::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'capacity_slot_id' => $oldSlot->id,
            'reservation_date' => $oldSlot->date,
            'guest_count' => 4,
            'status' => ReservationStatus::Pending,
        ]);

        $this->post('/status/cek', [
            'reservation_code' => $reservation->reservation_code,
            'phone' => '081222333444',
        ])->assertRedirect('/status');

        $response = $this->followingRedirects()->post('/status/ubah-jadwal', [
            'capacity_slot_id' => $newSlot->id,
        ]);

        $response->assertStatus(200)
            ->assertSee('Jadwal reservasi berhasil diperbarui dan langsung terkonfirmasi.')
            ->assertSee('Dikonfirmasi')
            ->assertSee('14:00–17:00 WIB');

        $reservation->refresh();
        $this->assertSame($newSlot->id, $reservation->capacity_slot_id);
        $this->assertSame(ReservationStatus::Confirmed, $reservation->status);
    }

    public function test_customer_reschedule_rejects_full_slot_and_shows_alternatives(): void
    {
        $branch = Branch::factory()->create(['name' => 'Nabe Coffee Batikan (THE PADEL)']);
        $targetDate = now()->addDays(2)->format('Y-m-d');

        $currentSlot = CapacitySlot::factory()->create([
            'branch_id' => $branch->id,
            'date' => now()->addDay()->format('Y-m-d'),
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
            'max_quota' => 20,
            'estimated_walk_in' => 0,
        ]);
        $fullSlot = CapacitySlot::factory()->create([
            'branch_id' => $branch->id,
            'date' => $targetDate,
            'start_time' => '13:00:00',
            'end_time' => '15:00:00',
            'max_quota' => 5,
            'estimated_walk_in' => 4,
        ]);
        CapacitySlot::factory()->create([
            'branch_id' => $branch->id,
            'date' => $targetDate,
            'start_time' => '16:00:00',
            'end_time' => '18:00:00',
            'max_quota' => 20,
            'estimated_walk_in' => 0,
        ]);

        $customer = Customer::factory()->create(['phone' => '081555666777']);
        $reservation = Reservation::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'capacity_slot_id' => $currentSlot->id,
            'reservation_date' => $currentSlot->date,
            'guest_count' => 4,
            'status' => ReservationStatus::Confirmed,
        ]);

        $this->post('/status/cek', [
            'reservation_code' => $reservation->reservation_code,
            'phone' => '081555666777',
        ]);

        $response = $this->followingRedirects()->post('/status/ubah-jadwal', [
            'capacity_slot_id' => $fullSlot->id,
        ]);

        $response->assertStatus(200)
            ->assertSee('Alternatif Slot Tersedia')
            ->assertSee('16.00');

        $reservation->refresh();
        $this->assertSame($currentSlot->id, $reservation->capacity_slot_id);
        $this->assertSame(ReservationStatus::Confirmed, $reservation->status);
    }

    public function test_verified_customer_can_cancel_reservation_and_terminal_status_cannot_be_modified(): void
    {
        $branch = Branch::factory()->create(['name' => 'Nabe Coffee Kusumanegara']);
        $slot = CapacitySlot::factory()->create([
            'branch_id' => $branch->id,
            'date' => now()->addDay()->format('Y-m-d'),
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
        ]);
        $customer = Customer::factory()->create(['phone' => '081333444555']);
        $reservation = Reservation::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'reservation_date' => $slot->date,
            'status' => ReservationStatus::Pending,
        ]);

        $this->post('/status/cek', [
            'reservation_code' => $reservation->reservation_code,
            'phone' => '081333444555',
        ]);

        $this->followingRedirects()->post('/status/batalkan')
            ->assertStatus(200)
            ->assertSee('Reservasi berhasil dibatalkan.')
            ->assertSee('Dibatalkan');

        $reservation->refresh();
        $this->assertSame(ReservationStatus::Canceled, $reservation->status);

        // Setelah dibatalkan (status terminal), batal ulang ditolak
        $this->followingRedirects()->post('/status/batalkan')
            ->assertStatus(200)
            ->assertSee('tidak dapat dibatalkan.');
    }

    public function test_chatbot_status_guide_links_to_live_status_page(): void
    {
        config(['services.ai.url' => null]);

        $this->postJson('/chatbot/message', ['message' => 'Cek status'])
            ->assertStatus(200)
            ->assertJsonPath('intent', 'cek_reservasi')
            ->assertJsonPath('actions.0.url', route('reservation.status'));
    }
}
