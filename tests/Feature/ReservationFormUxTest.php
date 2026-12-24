<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Customer;
use App\Models\Menu;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Services\Payment\PaymentSettingsService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReservationFormUxTest extends TestCase
{
    use RefreshDatabase;

    public function test_nomor_hp_berformat_strip_diterima_dan_dinormalisasi_tanpa_duplikasi_customer(): void
    {
        $branch = Branch::factory()->create();
        $date = now()->addDay()->toDateString();
        CapacitySlot::factory()->create([
            'branch_id' => $branch->id,
            'date' => $date,
            'start_time' => '11:00:00',
            'end_time' => '14:00:00',
            'max_quota' => 30,
            'estimated_walk_in' => 0,
        ]);

        CapacitySlot::factory()->create([
            'branch_id' => $branch->id,
            'date' => $date,
            'start_time' => '15:00:00',
            'end_time' => '18:00:00',
            'max_quota' => 30,
            'estimated_walk_in' => 0,
        ]);

        // Reservasi 1 memakai format 0812-3456-7890
        $this->post(route('reservation.store'), [
            'branch_id' => $branch->id,
            'reservation_date' => $date,
            'reservation_time' => '11:00',
            'guests' => 2,
            'preorder_pathway' => 'outlet',
            'customer_name' => 'Ayu Lestari',
            'customer_phone' => '0812-3456-7890',
            'customer_email' => 'ayu@example.com',
            'payment_scheme' => 'outlet',
        ])->assertRedirect(route('reservation.create', ['step' => 6]));

        // Reservasi 2 memakai format +62 812 3456 7890 -> harus memakai baris Customer yang sama.
        $this->post(route('reservation.store'), [
            'branch_id' => $branch->id,
            'reservation_date' => $date,
            'reservation_time' => '15:00',
            'guests' => 2,
            'preorder_pathway' => 'outlet',
            'customer_name' => 'Ayu Lestari',
            'customer_phone' => '+62 812 3456 7890',
            'customer_email' => 'ayu@example.com',
            'payment_scheme' => 'outlet',
        ])->assertRedirect(route('reservation.create', ['step' => 6]));

        $this->assertSame(1, Customer::count());
        $this->assertSame('081234567890', Customer::firstOrFail()->phone);
    }

    public function test_store_menolak_preorder_kosong_jam_lewat_hari_ini_dan_outlet_saat_dp_wajib(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-08 15:00:00'));

        try {
            $branch = Branch::factory()->create();
            $today = today()->toDateString();
            $tomorrow = today()->addDay()->toDateString();

            CapacitySlot::factory()->create([
                'branch_id' => $branch->id,
                'date' => $today,
                'start_time' => '09:00:00',
                'end_time' => '12:00:00',
                'max_quota' => 20,
                'estimated_walk_in' => 0,
            ]);
            CapacitySlot::factory()->create([
                'branch_id' => $branch->id,
                'date' => $tomorrow,
                'start_time' => '11:00:00',
                'end_time' => '14:00:00',
                'max_quota' => 20,
                'estimated_walk_in' => 0,
            ]);
            $menu = Menu::factory()->create([
                'branch_id' => $branch->id,
                'name' => 'Kopi Nabe',
                'price' => 25000,
                'is_available' => true,
            ]);

            // 1. Jam 09:00 hari ini pada pukul 15:00 ditolak.
            $this->post(route('reservation.store'), [
                'branch_id' => $branch->id,
                'reservation_date' => $today,
                'reservation_time' => '09:00',
                'guests' => 2,
                'preorder_pathway' => 'outlet',
                'customer_name' => 'Budi',
                'customer_phone' => '081234567890',
                'customer_email' => 'budi@example.com',
                'payment_scheme' => 'outlet',
            ])->assertSessionHasErrors('reservation_time');

            // 2. Pre-order 0 item saat cabang memiliki menu aktif ditolak.
            $this->post(route('reservation.store'), [
                'branch_id' => $branch->id,
                'reservation_date' => $tomorrow,
                'reservation_time' => '11:00',
                'guests' => 2,
                'preorder_pathway' => 'preorder',
                'preorder_items' => [],
                'customer_name' => 'Budi',
                'customer_phone' => '081234567890',
                'customer_email' => 'budi@example.com',
                'payment_scheme' => 'dp',
            ])->assertSessionHasErrors('preorder_items');

            // 3. DP wajib + pre-order tidak boleh memilih skema bayar di outlet.
            app(PaymentSettingsService::class)->update([
                'dp_required' => true,
                'dp_type' => 'percent',
                'dp_percent' => 30,
                'dp_fixed_amount' => 50000,
            ]);

            $this->post(route('reservation.store'), [
                'branch_id' => $branch->id,
                'reservation_date' => $tomorrow,
                'reservation_time' => '11:00',
                'guests' => 2,
                'preorder_pathway' => 'preorder',
                'preorder_items' => [$menu->id => 2],
                'customer_name' => 'Budi',
                'customer_phone' => '081234567890',
                'customer_email' => 'budi@example.com',
                'payment_scheme' => 'outlet',
            ])->assertSessionHasErrors('payment_scheme');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_halaman_status_menampilkan_rincian_preorder_dan_alternatif_reschedule_hanya_cabang_sama(): void
    {
        $branchA = Branch::factory()->create(['name' => 'Nabe Coffee Kusumanegara']);
        $branchB = Branch::factory()->create(['name' => 'Nabe Coffee Demangan']);
        $tomorrow = today()->addDay()->toDateString();

        $currentSlot = CapacitySlot::factory()->create([
            'branch_id' => $branchA->id,
            'date' => $tomorrow,
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
            'max_quota' => 20,
            'estimated_walk_in' => 0,
        ]);
        $fullSlotA = CapacitySlot::factory()->create([
            'branch_id' => $branchA->id,
            'date' => $tomorrow,
            'start_time' => '13:00:00',
            'end_time' => '16:00:00',
            'max_quota' => 2,
            'estimated_walk_in' => 0,
        ]);
        $freeSlotA = CapacitySlot::factory()->create([
            'branch_id' => $branchA->id,
            'date' => $tomorrow,
            'start_time' => '17:00:00',
            'end_time' => '21:00:00',
            'max_quota' => 20,
            'estimated_walk_in' => 0,
        ]);
        CapacitySlot::factory()->create([
            'branch_id' => $branchB->id,
            'date' => $tomorrow,
            'start_time' => '13:00:00',
            'end_time' => '16:00:00',
            'max_quota' => 20,
            'estimated_walk_in' => 0,
        ]);

        $customer = Customer::factory()->create(['phone' => '6281234567890']);
        $reservation = Reservation::factory()->forStatus(ReservationStatus::Pending)->create([
            'branch_id' => $branchA->id,
            'capacity_slot_id' => $currentSlot->id,
            'customer_id' => $customer->id,
            'reservation_date' => $tomorrow,
            'guest_count' => 4,
        ]);
        $menu = Menu::factory()->create([
            'branch_id' => $branchA->id,
            'name' => 'Matcha Nabe Spesial',
            'price' => 28000,
        ]);
        ReservationItem::create([
            'reservation_id' => $reservation->id,
            'menu_id' => $menu->id,
            'quantity' => 2,
            'unit_price' => 28000,
            'subtotal' => 56000,
        ]);

        // Lookup lalu cek rincian pre-order di halaman status.
        $this->post(route('reservation.status.lookup'), [
            'reservation_code' => $reservation->reservation_code,
            'phone' => '081234567890',
        ])->assertRedirect(route('reservation.status'));

        $this->get(route('reservation.status'))
            ->assertOk()
            ->assertSee('Rincian Menu Pre-Order')
            ->assertSee('Matcha Nabe Spesial')
            ->assertSee('Rp56.000');

        // Coba pindah ke slot penuh di cabang A: alternatif hanya boleh cabang A (bukan Demangan).
        $this->post(route('reservation.status.reschedule'), [
            'capacity_slot_id' => $fullSlotA->id,
        ])->assertRedirect(route('reservation.status'))
            ->assertSessionHas('slot_alternatives');

        $alternatives = session('slot_alternatives');
        $this->assertNotEmpty($alternatives);
        foreach ($alternatives as $alt) {
            $this->assertSame($branchA->id, $alt['branch_id']);
        }
        $this->assertSame($freeSlotA->id, $alternatives[0]['slot_id']);
    }

    public function test_form_reservasi_menyediakan_pencarian_menu_step3_dan_default_pembayaran_selaras_outlet(): void
    {
        $branch = Branch::factory()->create();
        $this->get(route('reservation.create', ['branch' => $branch->id]))
            ->assertOk()
            ->assertSee('id="preorder-menu-search"', false)
            ->assertSee('id="preorder-category-filter"', false)
            ->assertSee("document.getElementById('input-payment-scheme')", false)
            ->assertDontSee('input[name="payment_scheme"]:checked', false);
    }

    public function test_slot_lewat_hari_ini_disaring_dari_daftar_slot_dan_ditolak_saat_reschedule_pelanggan(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-08 15:00:00'));

        try {
            $branch = Branch::factory()->create();
            $today = today()->toDateString();
            $tomorrow = today()->addDay()->toDateString();

            $pastSlot = CapacitySlot::factory()->create([
                'branch_id' => $branch->id,
                'date' => $today,
                'start_time' => '09:00:00',
                'end_time' => '12:00:00',
                'max_quota' => 20,
                'estimated_walk_in' => 0,
            ]);
            $futureTodaySlot = CapacitySlot::factory()->create([
                'branch_id' => $branch->id,
                'date' => $today,
                'start_time' => '17:00:00',
                'end_time' => '21:00:00',
                'max_quota' => 20,
                'estimated_walk_in' => 0,
            ]);
            $tomorrowSlot = CapacitySlot::factory()->create([
                'branch_id' => $branch->id,
                'date' => $tomorrow,
                'start_time' => '09:00:00',
                'end_time' => '12:00:00',
                'max_quota' => 20,
                'estimated_walk_in' => 0,
            ]);

            // GET /reservasi/slots untuk hari ini jam 15:00 tidak lagi menampilkan slot 09:00 yang sudah lewat.
            $response = $this->getJson(route('reservation.slots', [
                'branch_id' => $branch->id,
                'date' => $today,
                'guests' => 2,
            ]))->assertOk();

            $times = collect($response->json('slots'))->pluck('time')->all();
            $this->assertSame(['17:00'], $times);
            $this->assertNotNull($futureTodaySlot->id);

            // Reschedule pelanggan melalui /status tidak boleh pindah ke slot hari ini yang sudah lewat.
            $customer = Customer::factory()->create(['phone' => '081234567890']);
            $reservation = Reservation::factory()->forStatus(ReservationStatus::Pending)->create([
                'branch_id' => $branch->id,
                'capacity_slot_id' => $tomorrowSlot->id,
                'customer_id' => $customer->id,
                'reservation_date' => $tomorrow,
                'guest_count' => 2,
            ]);

            $this->post(route('reservation.status.lookup'), [
                'reservation_code' => $reservation->reservation_code,
                'phone' => '081234567890',
            ])->assertRedirect(route('reservation.status'));

            $this->post(route('reservation.status.reschedule'), [
                'capacity_slot_id' => $pastSlot->id,
            ])->assertSessionHasErrors('capacity_slot_id');

            $this->assertSame($tomorrowSlot->id, $reservation->fresh()->capacity_slot_id);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_kunjungan_malam_hari_di_reservasi_mengarahkan_tanggal_awal_ke_hari_berikutnya_dengan_min_tetap_hari_ini(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-08 20:30:00'));

        try {
            $branch = Branch::factory()->create(['name' => 'Nabe Coffee Kusumanegara']);
            $today = today()->toDateString();
            $tomorrow = today()->addDay()->toDateString();
            $dayAfter = today()->addDays(2)->toDateString();

            foreach (['09:00:00' => '12:00:00', '13:00:00' => '16:00:00', '17:00:00' => '20:00:00'] as $start => $end) {
                CapacitySlot::factory()->create([
                    'branch_id' => $branch->id,
                    'date' => $today,
                    'start_time' => $start,
                    'end_time' => $end,
                    'max_quota' => 30,
                    'estimated_walk_in' => 4,
                ]);
            }

            // Besok: 09:00 penuh, 13:00 masih tersedia.
            $tomorrowFull = CapacitySlot::factory()->create([
                'branch_id' => $branch->id,
                'date' => $tomorrow,
                'start_time' => '09:00:00',
                'end_time' => '12:00:00',
                'max_quota' => 5,
                'estimated_walk_in' => 5,
            ]);
            $tomorrowOpen = CapacitySlot::factory()->create([
                'branch_id' => $branch->id,
                'date' => $tomorrow,
                'start_time' => '13:00:00',
                'end_time' => '16:00:00',
                'max_quota' => 30,
                'estimated_walk_in' => 4,
            ]);
            CapacitySlot::factory()->create([
                'branch_id' => $branch->id,
                'date' => $dayAfter,
                'start_time' => '09:00:00',
                'end_time' => '12:00:00',
                'max_quota' => 30,
                'estimated_walk_in' => 2,
            ]);

            $response = $this->get(route('reservation.create', ['branch' => $branch->id]))
                ->assertOk();

            $response->assertSee('min="'.$today.'"', false);
            $response->assertSee('value="'.$tomorrow.'"', false);
            $response->assertSee('data-slot-time="13:00"', false);
            // Issue #104: jam kunjungan tidak lagi terpilih otomatis meski
            // cabang datang dari deep-link ?branch=; pembeli wajib mengklik
            // salah satu tombol jam secara sadar.
            $response->assertSee('name="reservation_time" id="input-reservation-time" value=""', false);
            $response->assertSee('renderAlternatives(false, upcomingAlternatives, true)', false);

            // Bila besok penuh semua, tanggal awal meloncat ke H+2 yang memiliki slot tersedia.
            $tomorrowOpen->update(['max_quota' => 4, 'estimated_walk_in' => 4]);
            $this->assertNotNull($tomorrowFull->id);

            $this->get(route('reservation.create', ['branch' => $branch->id]))
                ->assertOk()
                ->assertSee('min="'.$today.'"', false)
                ->assertSee('value="'.$dayAfter.'"', false)
                ->assertSee('data-slot-time="09:00"', false);

            // Bila ada old('reservation_date') dari redirect validasi, pilihan user tidak ditimpa,
            // tetapi old('reservation_time') yang sudah lewat tidak dipertahankan sebagai nilai tersembunyi.
            $this->withSession(['_old_input' => ['reservation_date' => $today, 'reservation_time' => '17:00']])
                ->get(route('reservation.create', ['branch' => $branch->id]))
                ->assertOk()
                ->assertSee('value="'.$today.'"', false)
                ->assertSee('name="reservation_time" id="input-reservation-time" value=""', false)
                ->assertSee($dayAfter);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_endpoint_slots_malam_hari_untuk_hari_ini_mengembalikan_alternatif_hari_berikutnya(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-08 20:30:00'));

        try {
            $branch = Branch::factory()->create(['name' => 'Nabe Coffee Kusumanegara']);
            $yesterday = today()->subDay()->toDateString();
            $today = today()->toDateString();
            $tomorrow = today()->addDay()->toDateString();
            $dayAfter = today()->addDays(2)->toDateString();

            CapacitySlot::factory()->create([
                'branch_id' => $branch->id,
                'date' => $yesterday,
                'start_time' => '09:00:00',
                'end_time' => '12:00:00',
                'max_quota' => 30,
                'estimated_walk_in' => 4,
            ]);

            foreach (['09:00:00' => '12:00:00', '13:00:00' => '16:00:00', '17:00:00' => '20:00:00'] as $start => $end) {
                CapacitySlot::factory()->create([
                    'branch_id' => $branch->id,
                    'date' => $today,
                    'start_time' => $start,
                    'end_time' => $end,
                    'max_quota' => 30,
                    'estimated_walk_in' => 4,
                ]);
            }

            CapacitySlot::factory()->create([
                'branch_id' => $branch->id,
                'date' => $tomorrow,
                'start_time' => '09:00:00',
                'end_time' => '12:00:00',
                'max_quota' => 14,
                'estimated_walk_in' => 4,
            ]);
            CapacitySlot::factory()->create([
                'branch_id' => $branch->id,
                'date' => $dayAfter,
                'start_time' => '09:00:00',
                'end_time' => '12:00:00',
                'max_quota' => 30,
                'estimated_walk_in' => 5,
            ]);

            // Query hari ini pukul 20:30 tanpa selected_time: slots kosong, tetapi alternatif hari berikutnya dikembalikan.
            $response = $this->getJson(route('reservation.slots', [
                'branch_id' => $branch->id,
                'date' => $today,
                'guests' => 2,
            ]))->assertOk();

            $response->assertJsonPath('slots', [])
                ->assertJsonPath('is_full', false)
                ->assertJsonPath('alternatives.0.branch_id', $branch->id)
                ->assertJsonPath('alternatives.0.date', $tomorrow)
                ->assertJsonPath('alternatives.0.time', '09:00')
                ->assertJsonPath('alternatives.0.remaining', 10)
                ->assertJsonPath('alternatives.1.date', $dayAfter)
                ->assertJsonPath('alternatives.1.remaining', 25);

            // Format tanggal non-Y-m-d yang valid (mis. timestamp) tetap dinormalisasi dan tidak membocorkan slot hari ini yang lewat.
            $this->getJson(route('reservation.slots', [
                'branch_id' => $branch->id,
                'date' => $today.' 00:00:00',
                'guests' => 2,
            ]))->assertOk()
                ->assertJsonPath('date', $today)
                ->assertJsonPath('slots', [])
                ->assertJsonPath('is_full', false)
                ->assertJsonPath('alternatives.0.date', $tomorrow);

            // Tanggal lampau (kemarin) tidak mengembalikan slot tersedia.
            $this->getJson(route('reservation.slots', [
                'branch_id' => $branch->id,
                'date' => $yesterday,
                'guests' => 2,
            ]))->assertOk()
                ->assertJsonPath('slots', [])
                ->assertJsonPath('is_full', false)
                ->assertJsonPath('alternatives', []);

            // Query dengan selected_time lama (mis. user mengganti tanggal kembali ke hari ini) tetap konsisten.
            $this->getJson(route('reservation.slots', [
                'branch_id' => $branch->id,
                'date' => $today,
                'guests' => 2,
                'selected_time' => '09:00',
            ]))->assertOk()
                ->assertJsonPath('slots', [])
                ->assertJsonPath('is_full', false)
                ->assertJsonPath('alternatives.0.date', $tomorrow);

            // Bila jumlah tamu melebihi sisa kuota besok (10), besok dilewati dan H+2 (25 kursi) ditawarkan.
            $this->getJson(route('reservation.slots', [
                'branch_id' => $branch->id,
                'date' => $today,
                'guests' => 15,
            ]))->assertOk()
                ->assertJsonPath('slots', [])
                ->assertJsonPath('is_full', false)
                ->assertJsonCount(1, 'alternatives')
                ->assertJsonPath('alternatives.0.date', $dayAfter)
                ->assertJsonPath('alternatives.0.remaining', 25);

            // Saat berpindah ke besok tanpa selected_time (mis. dari hari ini yang kosong) dan slot pertama penuh
            // sementara slot berikutnya tersedia, server tidak menandai is_full=true secara keliru.
            $branchMixed = Branch::factory()->create(['name' => 'Nabe Coffee Demangan']);
            CapacitySlot::factory()->create([
                'branch_id' => $branchMixed->id,
                'date' => $today,
                'start_time' => '09:00:00',
                'end_time' => '12:00:00',
                'max_quota' => 20,
                'estimated_walk_in' => 2,
            ]);
            CapacitySlot::factory()->create([
                'branch_id' => $branchMixed->id,
                'date' => $tomorrow,
                'start_time' => '09:00:00',
                'end_time' => '12:00:00',
                'max_quota' => 4,
                'estimated_walk_in' => 4,
            ]);
            CapacitySlot::factory()->create([
                'branch_id' => $branchMixed->id,
                'date' => $tomorrow,
                'start_time' => '13:00:00',
                'end_time' => '16:00:00',
                'max_quota' => 25,
                'estimated_walk_in' => 5,
            ]);
            CapacitySlot::factory()->create([
                'branch_id' => $branchMixed->id,
                'date' => $tomorrow,
                'start_time' => '17:00:00',
                'end_time' => '21:00:00',
                'max_quota' => 25,
                'estimated_walk_in' => 5,
            ]);

            $this->getJson(route('reservation.slots', [
                'branch_id' => $branchMixed->id,
                'date' => $tomorrow,
                'guests' => 2,
                'selected_time' => '',
            ]))->assertOk()
                ->assertJsonPath('is_full', false)
                ->assertJsonPath('alternatives', []);

            // Bila hanya 1 tanggal mendatang yang punya slot tersedia (besok 13:00 & 17:00),
            // alternatif tetap mengisi hingga 3 slot yang tersedia dari tanggal mendatang tersebut.
            $this->getJson(route('reservation.slots', [
                'branch_id' => $branchMixed->id,
                'date' => $today,
                'guests' => 2,
            ]))->assertOk()
                ->assertJsonPath('slots', [])
                ->assertJsonCount(2, 'alternatives')
                ->assertJsonPath('alternatives.0.date', $tomorrow)
                ->assertJsonPath('alternatives.0.time', '13:00')
                ->assertJsonPath('alternatives.1.date', $tomorrow)
                ->assertJsonPath('alternatives.1.time', '17:00');

            // Batas tepat pukul 17:00:00 (saat slot terakhir dimulai): tidak ada celah antara > dan <=.
            Carbon::setTestNow(Carbon::parse('2026-12-08 17:00:00'));
            $this->getJson(route('reservation.slots', [
                'branch_id' => $branch->id,
                'date' => $today,
                'guests' => 2,
            ]))->assertOk()
                ->assertJsonPath('slots', [])
                ->assertJsonPath('is_full', false)
                ->assertJsonPath('alternatives.0.date', $tomorrow);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_form_reservasi_tanpa_branch_tidak_memilih_cabang_jam_dan_jalur_secara_otomatis(): void
    {
        $branchA = Branch::factory()->create(['name' => 'Nabe Coffee Kusumanegara']);
        $branchB = Branch::factory()->create(['name' => 'Nabe Coffee Demangan']);
        $tomorrow = today()->addDay()->toDateString();

        foreach ([$branchA, $branchB] as $branch) {
            CapacitySlot::factory()->create([
                'branch_id' => $branch->id,
                'date' => $tomorrow,
                'start_time' => '11:00:00',
                'end_time' => '14:00:00',
                'max_quota' => 30,
                'estimated_walk_in' => 0,
            ]);
        }

        $response = $this->get(route('reservation.create'))->assertOk();
        $html = (string) $response->getContent();

        // Issue #104: membuka /reservasi langsung tidak memilih cabang pertama,
        // jam slot pertama, atau jalur "Order Langsung di Outlet" secara otomatis;
        // ringkasan kanan menampilkan placeholder netral.
        $response->assertSee('name="branch_id" id="input-branch-id" value=""', false)
            ->assertSee('name="reservation_time" id="input-reservation-time" value=""', false)
            ->assertSee('Cabang belum dipilih')
            ->assertSee('Belum dipilih')
            ->assertDontSee('aria-pressed="true"', false);
        // \schecked membedakan atribut HTML dari teks :checked di script.
        $this->assertSame(0, preg_match_all('/<input[^>]*name="preorder_pathway"[^>]*\schecked\b/s', $html));

        // Progressive stepper locking: Step 2-6 terkunci sejak awal.
        $this->assertSame([2, 3, 4, 5, 6], $this->lockedProgressSteps($html));
    }

    public function test_form_reservasi_dengan_branch_valid_memilih_cabang_tetapi_jam_dan_jalur_tetap_kosong(): void
    {
        Branch::factory()->create(['name' => 'Nabe Coffee Kusumanegara']);
        $branchB = Branch::factory()->create(['name' => 'Nabe Coffee Demangan']);
        $tomorrow = today()->addDay()->toDateString();

        CapacitySlot::factory()->create([
            'branch_id' => $branchB->id,
            'date' => $tomorrow,
            'start_time' => '11:00:00',
            'end_time' => '14:00:00',
            'max_quota' => 30,
            'estimated_walk_in' => 0,
        ]);

        $response = $this->get(route('reservation.create', ['branch' => $branchB->id]))->assertOk();
        $html = (string) $response->getContent();

        // Deep-link ?branch= yang valid tetap mem-preselect cabang dan memuat
        // daftar slotnya, tetapi jam dan jalur menu tetap kosong dan stepper
        // tetap terkunci sampai pembeli melanjutkan bertahap.
        $response->assertSee('name="branch_id" id="input-branch-id" value="'.$branchB->id.'"', false)
            ->assertSee('name="reservation_time" id="input-reservation-time" value=""', false)
            ->assertSee('data-slot-time="11:00"', false)
            ->assertSee('aria-pressed="true"', false)
            ->assertSee('Belum dipilih');
        $this->assertSame(0, preg_match_all('/<input[^>]*name="preorder_pathway"[^>]*\schecked\b/s', $html));
        $this->assertSame([2, 3, 4, 5, 6], $this->lockedProgressSteps($html));

        // ?branch= yang tidak valid tidak jatuh ke cabang pertama.
        $this->get(route('reservation.create', ['branch' => 99999]))
            ->assertOk()
            ->assertSee('name="branch_id" id="input-branch-id" value=""', false)
            ->assertSee('Cabang belum dipilih');
    }

    /**
     * Nomor langkah stepper yang dirender dalam keadaan terkunci (disabled).
     *
     * @return array<int, int>
     */
    private function lockedProgressSteps(string $html): array
    {
        preg_match_all('/data-progress-step="(\d)"([^>]*)>/s', $html, $matches, PREG_SET_ORDER);

        $locked = [];
        foreach ($matches as $match) {
            if (str_contains($match[2], 'disabled')) {
                $locked[] = (int) $match[1];
            }
        }

        return $locked;
    }
}
