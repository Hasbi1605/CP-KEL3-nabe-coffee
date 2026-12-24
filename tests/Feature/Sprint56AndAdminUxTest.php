<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Menu;
use App\Models\NotificationLog;
use App\Models\Payment;
use App\Models\Promotion;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Ai\MenuForecastService;
use App\Services\Ai\NoShowScoreService;
use App\Services\Payment\PaymentService;
use App\Services\Payment\PaymentSettingsService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Sprint56AndAdminUxTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private CapacitySlot $slot;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['services.ai.url' => '']);
        $this->travelTo(today()->setTime(12, 0));
        $this->branch = Branch::factory()->create(['name' => 'Nabe Coffee Soragan']);
        $this->slot = $this->makeSlot('13:00', '16:00');
    }

    private function makeSlot(string $start, string $end, int $capacity = 40): CapacitySlot
    {
        return CapacitySlot::factory()->for($this->branch)->create([
            'date' => today()->toDateString(),
            'start_time' => $start,
            'end_time' => $end,
            'max_quota' => $capacity,
            'estimated_walk_in' => 0,
        ]);
    }

    private function booking(?CapacitySlot $slot = null, ?Menu $menu = null): Reservation
    {
        $slot ??= $this->slot;
        $reservation = Reservation::factory()->forStatus(ReservationStatus::Pending)->create([
            'branch_id' => $slot->branch_id,
            'capacity_slot_id' => $slot->id,
            'reservation_date' => $slot->date,
            'guest_count' => 4,
        ]);
        if ($menu) {
            $reservation->items()->create([
                'menu_id' => $menu->id, 'quantity' => 2, 'unit_price' => 25000, 'subtotal' => 50000,
            ]);
        }

        return $reservation;
    }

    private function owner(): User
    {
        $owner = User::factory()->owner()->create([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);

        $this->actingAs($owner)->withSession(['two_factor.passed' => true]);

        return $owner;
    }

    public function test_promo_memiliki_konfirmasi_banner_dan_satu_pesan_status(): void
    {
        $this->owner();
        $promo = Promotion::factory()->for($this->branch)->create(['title' => 'Kopi "Pagi" & Roti']);
        $response = $this->withSession(['status' => 'Promo tersimpan'])->get(route('admin.promotions.index'))
            ->assertOk()
            ->assertSee('action="'.route('admin.promotions.destroy', $promo).'"', false)
            ->assertSee('data-submit-guard data-confirm="Hapus promo '.e($promo->title).'? Banner promo', false)
            ->assertSee('aria-label="Hapus promo '.e($promo->title), false)
            ->assertSee('value="DELETE"', false);
        $this->assertSame(1, substr_count($response->getContent(), 'Promo tersimpan'));
        foreach (['show', 'edit'] as $page) {
            $this->get(route('admin.promotions.'.$page, $promo))->assertOk()
                ->assertSee('id="delete-zone-title"', false)->assertSee('Banner promo');
        }
    }

    public function test_aksi_menu_dan_kuota_berdasarkan_histori_tanpa_query_per_baris(): void
    {
        $this->owner();
        $free = Menu::factory()->for($this->branch)->create(['name' => 'Espresso']);
        $used = Menu::factory()->for($this->branch)->create(['name' => 'Latte']);
        $this->booking(menu: $used);
        $empty = $this->makeSlot('17:00', '20:00');
        $toggle = route('admin.menus.toggle-availability', $used);
        DB::enableQueryLog();
        $this->get(route('admin.menus.index'))->assertOk()
            ->assertSee('data-confirm="Hapus menu Espresso dari cabang Nabe Coffee Soragan? Foto menu', false)
            ->assertSee('action="'.route('admin.menus.destroy', $free).'"', false)
            ->assertDontSee('action="'.route('admin.menus.destroy', $used).'"', false)
            ->assertSee('action="'.$toggle.'"', false)->assertSee('role="switch" aria-checked="true"', false);
        $this->get(route('admin.capacity-slots.index'))->assertOk()
            ->assertSee('action="'.route('admin.capacity-slots.destroy', $empty).'"', false)
            ->assertDontSee('action="'.route('admin.capacity-slots.destroy', $this->slot).'"', false)
            ->assertSee('capacity_slot_id='.$this->slot->id, false)->assertSee('1 reservasi')
            ->assertSee('Hapus kuota Nabe Coffee Soragan tanggal '.today()->format('d-m-Y').' pukul 17:00–20:00');
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();
        foreach (['Mocha', 'V60', 'Cappuccino', 'Americano'] as $name) {
            Menu::factory()->for($this->branch)->create(['name' => $name]);
        }
        $this->makeSlot('07:00', '08:00');
        $this->makeSlot('09:00', '10:00');
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('admin.menus.index'))->assertOk();
        $this->get(route('admin.capacity-slots.index'))->assertOk();
        $this->assertLessThanOrEqual($queries, count(DB::getQueryLog()));
    }

    public function test_ketersediaan_diubah_tanpa_menghapus_histori_dan_ditolak_untuk_cabang_lain(): void
    {
        $menu = Menu::factory()->for($this->branch)->create();
        $booking = $this->booking(menu: $menu);
        $toggle = route('admin.menus.toggle-availability', $menu);
        $otherAdmin = User::factory()->create(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()]);
        $this->withSession(['two_factor.passed' => true])->actingAs($otherAdmin)->patch($toggle)->assertForbidden();
        $this->owner();
        $this->patch($toggle)->assertRedirect();
        $this->assertFalse($menu->refresh()->is_available);
        $this->get(route('admin.menus.index'))->assertSee('role="switch" aria-checked="false"', false);
        $this->patch($toggle)->assertRedirect();
        $this->assertTrue($menu->refresh()->is_available);
        $this->assertSame($menu->id, $booking->items()->sole()->menu_id);
    }

    public function test_slot_terpakai_hanya_bisa_diubah_kapasitas_dan_walk_in(): void
    {
        $this->owner();
        $this->booking();
        $url = route('admin.capacity-slots.update', $this->slot);
        $this->put($url, [
            'branch_id' => Branch::factory()->create()->id,
            'date' => today()->addDay()->toDateString(), 'start_time' => '14:00', 'end_time' => '17:00',
            'max_quota' => 30,
        ])->assertSessionHasErrors(['branch_id', 'date', 'start_time', 'end_time']);
        $this->put($url, [
            'branch_id' => $this->branch->id, 'date' => today()->toDateString(),
            'start_time' => '13:00', 'end_time' => '16:00', 'max_quota' => 32, 'estimated_walk_in' => 3,
        ])->assertSessionHasNoErrors();
        $this->assertSame(32, $this->slot->refresh()->max_quota);
    }

    public function test_tautan_slot_dan_total_cabang_memfilter_reservasi_dengan_tepat(): void
    {
        $this->owner();
        $booking = $this->booking(menu: Menu::factory()->for($this->branch)->create());
        $other = $this->booking($this->makeSlot('17:00', '20:00'));
        app(PaymentService::class)->createForReservation($booking, 'dp', 50000)
            ->update(['status' => PaymentStatus::DownPaymentReceived, 'paid_amount' => 10000]);
        $filters = ['date' => today()->toDateString(), 'branch_id' => $this->branch->id];
        $url = route('admin.reservations.index', $filters + ['capacity_slot_id' => $this->slot->id]);
        $this->get(route('admin.capacity-slots.show', $this->slot))->assertSee($url)->assertSee('Terkunci · 1 reservasi')->assertDontSee('Hapus Kuota');
        $this->get(route('admin.analytics'))->assertSee($url)->assertSee('Layanan AI Offline');
        $this->get(route('admin.branches.show', $this->branch))
            ->assertSee(route('admin.reservations.index', ['branch_id' => $this->branch->id, 'date' => '']));
        $this->get($url)->assertOk()->assertSee($booking->reservation_code)->assertDontSee($other->reservation_code)
            ->assertSee('DP diterima')->assertSee('Pre-order · 1 menu')->assertSee('Tampilkan semua slot')
            ->assertSee(route('admin.reservations.index', $filters));
        $admin = User::factory()->create(['two_factor_confirmed_at' => now(), 'two_factor_secret' => 'JBSWY3DPEHPK3PXP']);
        $this->actingAs($admin)->get($url)->assertOk()->assertViewHas('selectedSlot', null)
            ->assertDontSee('Tampilkan semua slot')->assertDontSee($booking->reservation_code);
    }

    public function test_jadwal_ulang_menyaring_slot_sama_lewat_dan_kurang_kuota(): void
    {
        $this->owner();
        $booking = $this->booking();
        $this->makeSlot('09:00', '11:00');
        $this->makeSlot('16:00', '17:00', 2);
        $valid = $this->makeSlot('17:00', '20:00');
        $this->get(route('admin.reservations.show', $booking))->assertOk()
            ->assertViewHas('upcomingSlots', fn ($slots) => $slots->modelKeys() === [$valid->id]);
        foreach (['09:00', '13:00', '16:00'] as $time) {
            $this->post(route('admin.reservations.reschedule', $booking), [
                'reservation_date' => today()->toDateString(), 'reservation_time' => $time,
            ])->assertSessionHasErrors('reservation_time');
        }
        $this->assertSame($this->slot->id, $booking->refresh()->capacity_slot_id);
    }

    public function test_koreksi_nominal_dp_dan_lunas_tetap_divalidasi(): void
    {
        $this->owner();
        $booking = $this->booking();
        $payment = app(PaymentService::class)->createForReservation($booking, 'dp', 100000);
        $url = route('admin.reservations.payment', $booking);
        $dp = ['payment_status' => 'down_payment_received'];
        foreach ([30000, 40000] as $amount) {
            $this->post($url, $dp + ['paid_amount' => $amount])->assertSessionHasNoErrors();
            $this->assertSame($amount, $payment->refresh()->paid_amount);
        }
        $this->get(route('admin.reservations.show', $booking))->assertOk()
            ->assertSee('Sisa tagihan Rp60.000')->assertSee('data-total="100000"', false);
        foreach ([0, 100001] as $amount) {
            $this->post($url, $dp + ['paid_amount' => $amount])->assertSessionHasErrors('paid_amount');
            $this->assertSame(40000, $payment->refresh()->paid_amount);
        }
        $full = ['payment_status' => 'paid_in_full'];
        $this->post($url, $full + ['paid_amount' => 100000])->assertSessionHasNoErrors();
        $this->post($url, $full + ['paid_amount' => 90000])->assertSessionHasErrors('paid_amount');
        $this->assertSame(100000, $payment->refresh()->paid_amount);
    }

    public function test_dp_wajib_menolak_nol_dan_mengatur_pilihan_preorder(): void
    {
        $this->owner();
        foreach (['percent' => 'dp_percent', 'fixed' => 'dp_fixed_amount'] as $type => $field) {
            $this->put(route('admin.payment-settings.update'), [
                'dp_required' => 1, 'dp_type' => $type, $field => 0,
            ])->assertSessionHasErrors($field);
        }
        app(PaymentSettingsService::class)->update(['dp_required' => true]);
        $this->get(route('reservation.create'))->assertOk()->assertSee('data-dp-required="1"', false)
            ->assertSee('Reset pencarian')->assertSee('harga dasar')->assertSee('Coba lagi');
    }

    public function test_outlet_menormalkan_tiket_dan_pesan_whatsapp(): void
    {
        Queue::fake();
        $this->post(route('reservation.store'), [
            'branch_id' => $this->branch->id, 'reservation_date' => today()->toDateString(),
            'reservation_time' => '13:00', 'guests' => 2, 'preorder_pathway' => 'outlet',
            'customer_name' => 'Rani', 'customer_phone' => '081298765432',
            'customer_email' => 'rani@example.test', 'payment_scheme' => 'full',
        ])->assertSessionHasNoErrors()->assertSessionHas('reservation_ticket.payment_scheme', 'outlet');
        $this->assertSame(PaymentStatus::NotRequired, Payment::sole()->status);
        $message = app(PaymentService::class)->whatsappMessage(Reservation::sole());
        $this->assertStringContainsString('Bayar di outlet', $message);
        $this->assertStringNotContainsString('bukti transfer', $message);
        $this->get(route('reservation.create', ['step' => 6]))->assertSee('Silakan bayar di kasir');
    }

    public function test_pemberitahuan_batal_dan_admin_tanpa_cabang(): void
    {
        $this->owner();
        User::factory()->create(['branch_id' => null]);
        $this->get(route('admin.users.index'))->assertOk()->assertSee('Belum ditugaskan');
        $booking = $this->booking();
        $booking->update(['status' => ReservationStatus::Canceled]);
        NotificationLog::factory()->failed()->for($booking)->create();
        $this->get(route('admin.notifications.index'))->assertOk()->assertSee($booking->reservation_code)
            ->assertDontSee('Coba kirim ulang');
        $this->get(route('admin.reservations.show', $booking))->assertOk()->assertDontSee('Coba kirim ulang');
    }

    public function test_histori_forecast_berakhir_hari_ini_dan_dijadwalkan_setiap_pagi(): void
    {
        $menu = Menu::factory()->for($this->branch)->create();
        $this->booking(menu: $menu);
        $future = CapacitySlot::factory()->for($this->branch)->create(['date' => today()->addDay()]);
        $this->booking($future, $menu);
        $this->assertSame([['menu_id' => $menu->id, 'date' => today()->toDateString(), 'quantity' => 2]],
            app(MenuForecastService::class)->historyForBranch($this->branch));
        $this->assertTrue(collect(app(Schedule::class)->events())->contains(
            fn ($event) => str_contains($event->command, 'ai:forecast --horizon=7') && $event->expression === '30 6 * * *'
        ));
    }

    public function test_analitik_membedakan_cold_start_dan_jumlah_risiko_sebelum_batas_tabel(): void
    {
        $this->owner();
        config(['services.ai.url' => 'http://ai.test']);
        $score = ['model' => 'logistic_regression', 'trained_rows' => 50, 'score' => 0.85, 'risk_label' => 'tinggi'];
        Http::fake([
            '*/forecast' => Http::response(['ranking' => [], 'cold_start' => true]),
            '*/no-show-score/batch' => Http::response(['results' => array_fill(0, 9, $score)]),
        ]);
        for ($i = 0; $i < 9; $i++) {
            $this->booking();
        }
        $this->get(route('admin.analytics'))->assertOk()->assertSee('Cold Start · Histori Terbatas')
            ->assertSee('Logistic Regression · 50 data latih')->assertSee('Sampel 9 reservasi')
            ->assertViewHas('summary', fn ($summary) => $summary['high_risk'] === 9)
            ->assertViewHas('noShow', fn ($data) => count($data['items']) === 8);
    }

    public function test_skor_prior_memakai_cache_berbeda_setelah_perubahan_status_dan_nominal_dp(): void
    {
        $this->owner();
        config(['services.ai.url' => 'http://ai.test']);
        Http::fake([
            '*/no-show-score' => Http::response(['model' => 'prior', 'score' => 0.2, 'risk_label' => 'rendah']),
            '*/forecast' => Http::response([], 503),
        ]);
        $booking = $this->booking();
        $payment = app(PaymentService::class)->createForReservation($booking, 'dp', 100000);
        $this->get(route('admin.analytics'))->assertOk()->assertSee('Heuristik Prior');
        $cache = Cache::store()->getStore();
        $keys = fn () => collect($cache->all())->keys()->filter(fn ($key) => str_starts_with($key, 'ai:no_show:'));
        $this->assertCount(1, $keys());
        $payment->update(['status' => PaymentStatus::DownPaymentReceived, 'paid_amount' => 30000]);
        app(NoShowScoreService::class)->scoreForReservation($booking->fresh());
        $this->assertCount(2, $keys());
        $this->travel(2)->seconds();
        $payment->update(['paid_amount' => 40000]);
        app(NoShowScoreService::class)->scoreForReservation($booking->fresh());
        $this->assertCount(3, $keys());
    }

    public function test_chatbot_meneruskan_entitas_ke_form_dan_menghitung_rekomendasi(): void
    {
        config(['services.ai.url' => 'http://ai.test']);
        $date = today()->addDay()->toDateString();
        $this->slot->update(['date' => $date]);
        Http::fake(['*/infer' => Http::response([
            'intent' => 'reservasi_baru', 'confidence' => 0.95, 'is_fallback' => false,
            'entities' => ['cabang' => 'soragan', 'tanggal' => $date, 'jam' => '13:00', 'jumlah_orang' => 4],
        ])]);
        $url = route('reservation.create', ['branch' => $this->branch->id, 'date' => $date, 'time' => '13:00', 'guests' => 4]);
        $this->postJson(route('chatbot.message'), ['message' => 'Reservasi di Soragan jam 13 untuk 4 orang'])
            ->assertOk()->assertJsonPath('actions.0.url', $url);
        $this->get($url)->assertOk()->assertViewHas('initialDate', $date)->assertViewHas('initialGuests', 4)
            ->assertSee('id="input-reservation-time" value="13:00"', false);
        $this->get(str_replace('13%3A00', '12%3A00', $url))->assertViewHas('initialTime', '');
        $this->get(str_replace('guests=4', 'guests=60', $url))->assertViewHas('initialGuests', 60)
            ->assertViewHas('initialTime', '');
        config(['services.ai.url' => '']);
        Menu::factory()->for($this->branch)->create(['is_best_seller' => true]);
        $this->postJson(route('chatbot.message'), ['message' => 'Rekomendasi menu', 'branch_id' => $this->branch->id])
            ->assertOk()->assertJsonCount(1, 'items')->assertSee('Berikut 1 pilihan menu');
    }
}
