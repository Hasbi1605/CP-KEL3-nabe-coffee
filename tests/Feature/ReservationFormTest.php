<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CapacitySlot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReservationFormTest extends TestCase
{
    use RefreshDatabase;

    private function createSampleBranches(): array
    {
        $first = Branch::create([
            'name' => 'Nabe Coffee Kusumanegara',
            'address' => 'Jl. Kusumanegara No.11, Yogyakarta',
            'opens_at' => '07:00:00',
            'closes_at' => '23:59:59',
            'admin_whatsapp' => '081234567890',
        ]);

        $second = Branch::create([
            'name' => 'Nabe Coffee Demangan',
            'address' => 'Jl. Demangan Baru, Sleman',
            'opens_at' => '07:00:00',
            'closes_at' => '23:59:59',
        ]);

        return [$first, $second];
    }

    public function test_reservation_page_renders_multi_step_form_and_summary(): void
    {
        [$first, $second] = $this->createSampleBranches();

        $response = $this->get(route('reservation.create'));

        $response->assertStatus(200);
        $response->assertSee('SECURE YOUR SPOT AT NABE');
        $response->assertSee('A PLACE FOR YOUR PLANS.');
        $response->assertSee('YOUR LITTLE PLAN');
        $response->assertSee('Cabang');
        $response->assertSee('Waktu');
        $response->assertSee('Pre-order');
        $response->assertSee('Fasilitas');
        $response->assertSee('Data diri');
        $response->assertSee('Tiket');
        $response->assertSee($first->name);
        $response->assertSee($second->name);
        $response->assertSee('Rombongan besar — kami siapkan tempat &amp; fasilitas khusus.', false);
        $response->assertDontSee('type="file"', false);
    }

    public function test_reservation_page_preselects_branch_from_query_param(): void
    {
        [, $second] = $this->createSampleBranches();

        $response = $this->get(route('reservation.create', ['branch' => $second->id]));

        $response->assertStatus(200);
        $response->assertSee('value="'.$second->id.'"', false);
        $response->assertSee($second->name);
    }

    public function test_slots_endpoint_returns_availability_density_and_remaining_quota(): void
    {
        [$first] = $this->createSampleBranches();
        $date = now()->addDay()->toDateString();

        CapacitySlot::create([
            'branch_id' => $first->id,
            'date' => $date,
            'start_time' => '09:00:00',
            'end_time' => '11:00:00',
            'max_quota' => 20,
            'estimated_walk_in' => 4,
        ]);

        CapacitySlot::create([
            'branch_id' => $first->id,
            'date' => $date,
            'start_time' => '14:00:00',
            'end_time' => '16:00:00',
            'max_quota' => 10,
            'estimated_walk_in' => 8,
        ]);

        $response = $this->getJson(route('reservation.slots', [
            'branch_id' => $first->id,
            'date' => $date,
            'guests' => 4,
            'selected_time' => '09:00',
        ]));

        $response->assertOk()
            ->assertJson([
                'branch_id' => $first->id,
                'date' => $date,
                'guests' => 4,
                'is_full' => false,
                'alternatives' => [],
            ])
            ->assertJsonFragment([
                'time' => '09:00',
                'remaining' => 16,
                'density' => 'Sepi',
                'is_available' => true,
            ])
            ->assertJsonFragment([
                'time' => '14:00',
                'remaining' => 2,
                'density' => 'Ramai',
                'is_available' => false,
            ]);
    }

    public function test_slots_endpoint_reports_full_state_when_quota_is_exhausted(): void
    {
        [$first] = $this->createSampleBranches();
        $date = now()->addDay()->toDateString();

        CapacitySlot::create([
            'branch_id' => $first->id,
            'date' => $date,
            'start_time' => '19:00:00',
            'end_time' => '21:00:00',
            'max_quota' => 10,
            'estimated_walk_in' => 10,
        ]);

        $response = $this->getJson(route('reservation.slots', [
            'branch_id' => $first->id,
            'date' => $date,
            'guests' => 2,
            'selected_time' => '19:00',
        ]));

        $response->assertOk()
            ->assertJson([
                'is_full' => true,
                'alternatives' => [],
            ])
            ->assertJsonFragment([
                'time' => '19:00',
                'remaining' => 0,
                'density' => 'Penuh',
                'is_available' => false,
            ]);
    }

    public function test_slots_endpoint_returns_empty_slots_when_no_capacity_slot_exists(): void
    {
        [$first] = $this->createSampleBranches();
        $date = now()->addDays(3)->toDateString();

        $response = $this->getJson(route('reservation.slots', [
            'branch_id' => $first->id,
            'date' => $date,
            'guests' => 2,
        ]));

        $response->assertOk()
            ->assertExactJson([
                'branch_id' => $first->id,
                'date' => $date,
                'guests' => 2,
                'slots' => [],
                'is_full' => false,
                'alternatives' => [],
            ]);
    }

    public function test_reservation_page_shows_empty_slot_message_when_no_slots_exist(): void
    {
        $this->createSampleBranches();

        $response = $this->get(route('reservation.create'));

        $response->assertOk();
        $response->assertSee('Belum ada slot tersedia untuk tanggal ini. Silakan pilih tanggal atau cabang lain.');
        $response->assertDontSee('tersisa 20 kursi');
    }

    public function test_store_validates_with_indonesian_error_messages(): void
    {
        $response = $this->from(route('reservation.create'))
            ->post(route('reservation.store'), []);

        $response->assertRedirect(route('reservation.create'));
        $response->assertSessionHasErrors([
            'branch_id' => 'Silakan pilih cabang tujuan terlebih dahulu.',
            'reservation_date' => 'Tanggal kunjungan wajib diisi.',
            'reservation_time' => 'Silakan pilih jam kunjungan.',
            'guests' => 'Jumlah tamu wajib diisi.',
            'preorder_pathway' => 'Silakan pilih opsi pre-order menu atau pesan di outlet.',
            'customer_name' => 'Nama lengkap wajib diisi.',
            'customer_phone' => 'Nomor WhatsApp wajib diisi.',
            'customer_email' => 'Alamat email wajib diisi.',
            'payment_scheme' => 'Silakan pilih skema pembayaran.',
        ]);
    }

    public function test_store_rejects_full_slot_with_indonesian_error_message(): void
    {
        [$first] = $this->createSampleBranches();
        $date = now()->addDay()->toDateString();

        CapacitySlot::create([
            'branch_id' => $first->id,
            'date' => $date,
            'start_time' => '19:00:00',
            'end_time' => '21:00:00',
            'max_quota' => 4,
            'estimated_walk_in' => 3,
        ]);

        $response = $this->from(route('reservation.create'))
            ->post(route('reservation.store'), [
                'branch_id' => $first->id,
                'reservation_date' => $date,
                'reservation_time' => '19:00',
                'guests' => 5,
                'preorder_pathway' => 'outlet',
                'customer_name' => 'Ariq Fairuza',
                'customer_phone' => '081234567890',
                'customer_email' => 'ariq@example.com',
                'payment_scheme' => 'dp',
            ]);

        $response->assertRedirect(route('reservation.create'));
        $response->assertSessionHasErrors([
            'reservation_time' => 'Slot jam yang dipilih sudah penuh atau sisa kuota tidak mencukupi untuk jumlah tamu. Silakan pilih jam atau cabang lain.',
        ]);
    }

    public function test_store_creates_pending_reservation_and_renders_step_six(): void
    {
        [$first] = $this->createSampleBranches();
        $date = now()->addDay()->toDateString();

        CapacitySlot::create([
            'branch_id' => $first->id,
            'date' => $date,
            'start_time' => '11:00:00',
            'end_time' => '13:00:00',
            'max_quota' => 25,
            'estimated_walk_in' => 2,
        ]);

        $response = $this->post(route('reservation.store'), [
            'branch_id' => $first->id,
            'reservation_date' => $date,
            'reservation_time' => '11:00',
            'guests' => 12,
            'preorder_pathway' => 'preorder',
            'event_purpose' => 'Meeting komunitas',
            'facilities' => ['Terminal charger', 'Meeting room'],
            'notes' => 'Mohon dekat colokan.',
            'customer_name' => 'Ariq Fairuza',
            'customer_phone' => '081234567890',
            'customer_email' => 'ariq@example.com',
            'payment_scheme' => 'dp',
        ]);

        $response->assertRedirect(route('reservation.create', ['step' => 6]));
        $response->assertSessionHas('reservation_ticket');

        $ticket = session('reservation_ticket');
        $this->assertSame('pending', $ticket['status']);
        $this->assertStringStartsWith('NABE-', $ticket['code']);

        $ticketPage = $this->get(route('reservation.create', ['step' => 6]));
        $ticketPage->assertOk();
        $ticketPage->assertSee("YOU'RE ON THE LIST!");
        $ticketPage->assertSee('Pending');
        $ticketPage->assertSee($ticket['code']);
        $ticketPage->assertSee('Ariq Fairuza');
        $ticketPage->assertSee('Pre-Order Menu');
        $ticketPage->assertDontSee('(5.1)');
        $ticketPage->assertSee('Terminal charger, Meeting room');
        $ticketPage->assertSee('DP / Uang Muka');
    }
}
