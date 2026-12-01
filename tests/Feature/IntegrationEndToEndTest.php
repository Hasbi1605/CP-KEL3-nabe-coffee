<?php

namespace Tests\Feature;

use App\Enums\NotificationStatus;
use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Customer;
use App\Models\Menu;
use App\Models\NotificationLog;
use App\Models\Promotion;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Chatbot\ChatbotReplyService;
use App\Services\Menu\MenuCatalogService;
use App\Services\QuotaService;
use App\Services\SlotAlternativeService;
use App\Services\WhatsApp\FakeWhatsAppGateway;
use App\Services\WhatsApp\WhatsAppGateway;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Integrasi akhir seluruh modul (7.4) — HANYA untuk slice yang sudah
 * merge ke main: katalog (3.3/3.4), kuota (4.1), alternatif (4.3),
 * status admin (5.3), chatbot (6.1/6.2), WhatsApp (7.3).
 *
 * Yang BELUM teruji di sini karena modulnya belum merge (dicatat di PR):
 * form reservasi pelanggan (4.2), UI status pelanggan (4.4),
 * pre-order (5.1), DP/pembayaran (5.2), dashboard analitik (6.4),
 * forecasting (6.3, PR #49 masih terbuka), dispatcher Telegram/email
 * (7.1) dan perintah bot (7.2).
 *
 * Karena form reservasi (4.2) belum ada, reservasi pada tes ini dibuat
 * lewat factory/model — seam yang nantinya dipakai form 4.2 (cek kuota
 * via QuotaService lalu simpan reservasi pada slot yang tersedia).
 */
class IntegrationEndToEndTest extends TestCase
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

    /** Pasang gateway palsu yang aktif supaya tidak ada pesan sungguhan. */
    private function useFakeGateway(bool $fail = false): FakeWhatsAppGateway
    {
        $fake = new FakeWhatsAppGateway($fail);
        $this->app->instance(WhatsAppGateway::class, $fake);
        config(['services.whatsapp.enabled' => true]);

        return $fake;
    }

    /** Matikan service AI agar chatbot memakai fallback kata kunci Laravel. */
    private function disableAiService(): void
    {
        config(['services.ai.url' => '']);
    }

    private function makeSlot(Branch $branch, string $date, string $start, string $end, int $quota = 10, int $walkIn = 0): CapacitySlot
    {
        return CapacitySlot::factory()->create([
            'branch_id' => $branch->id,
            'date' => $date,
            'start_time' => $start,
            'end_time' => $end,
            'max_quota' => $quota,
            'estimated_walk_in' => $walkIn,
        ]);
    }

    private function makeReservation(Branch $branch, CapacitySlot $slot, string $date, int $guests, ReservationStatus $status, string $phone = '081234567890'): Reservation
    {
        $customer = Customer::factory()->create(['phone' => $phone]);

        return Reservation::factory()->forStatus($status)->create([
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'reservation_date' => $date,
            'guest_count' => $guests,
        ]);
    }

    public function test_alur_utama_katalog_sampai_checkin_lolos(): void
    {
        $fake = $this->useFakeGateway();
        $tomorrow = Carbon::tomorrow()->format('Y-m-d');

        $branch = Branch::factory()->create(['name' => 'Nabe Coffee Kusumanegara']);
        $slotPagi = $this->makeSlot($branch, $tomorrow, '09:00:00', '12:00:00');
        $slotSiang = $this->makeSlot($branch, $tomorrow, '13:00:00', '16:00:00');
        Menu::factory()->create([
            'branch_id' => $branch->id, 'name' => 'Eskopsu Lait',
            'category' => 'coffee', 'price' => 13000,
            'is_available' => true, 'is_best_seller' => true,
        ]);

        // 1) Katalog publik menampilkan menu yang sama dengan data chatbot.
        $this->get(route('menu.index', ['branch_id' => $branch->id]))
            ->assertOk()
            ->assertSee('Eskopsu Lait');

        // 2) Cek kuota sebelum reservasi (seam yang dipakai form 4.2).
        $quota = (new QuotaService)->checkBySlot($branch->id, $tomorrow, '09:00:00');
        $this->assertNotNull($quota);
        $this->assertTrue($quota['is_available']);
        $this->assertSame(10, $quota['remaining_quota']);

        // 3) Reservasi dibuat (pending) pada slot yang tersedia.
        $reservation = $this->makeReservation($branch, $slotPagi, $tomorrow, 4, ReservationStatus::Pending);
        $codeBeforeReschedule = $reservation->reservation_code;
        $this->assertSame(ReservationStatus::Pending, $reservation->fresh()->status);

        // 4) Admin menjadwal ulang ke slot siang yang nyata.
        $this->actingAs($this->owner())
            ->post(route('admin.reservations.reschedule', $reservation), [
                'reservation_date' => $tomorrow,
                'reservation_time' => '13:00',
            ])
            ->assertRedirect();

        $reservation->refresh();
        $this->assertSame(ReservationStatus::Rescheduled, $reservation->status);
        $this->assertSame($slotSiang->id, $reservation->capacity_slot_id);
        // Kode reservasi tidak berubah saat reschedule.
        $this->assertSame($codeBeforeReschedule, $reservation->reservation_code);

        // 5) Admin mengonfirmasi → e-tiket WhatsApp terkirim, tercatat.
        $this->actingAs($this->owner())
            ->post(route('admin.reservations.accept', $reservation))
            ->assertRedirect();

        $this->assertSame(ReservationStatus::Confirmed, $reservation->fresh()->status);
        $this->assertCount(1, $fake->sent);
        $this->assertStringContainsString($reservation->reservation_code, $fake->sent[0]['message']);
        $this->assertDatabaseHas('notification_logs', [
            'reservation_id' => $reservation->id,
            'kind' => 'eticket',
            'recipient' => '6281234567890',
            'status' => NotificationStatus::Sent->value,
        ]);

        // 6) Daftar reservasi admin hari itu menampilkan reservasi + kode.
        $this->actingAs($this->owner())
            ->get(route('admin.reservations.index', ['date' => $tomorrow]))
            ->assertOk()
            ->assertSee($reservation->reservation_code);

        // 7) Pengingat H-1 terkirim sekali, tidak ganda walau command jalan dua kali.
        $this->artisan('app:send-h1-reminders')->assertSuccessful();
        $this->artisan('app:send-h1-reminders')->assertSuccessful();
        $this->assertCount(2, $fake->sent); // e-tiket + satu pengingat
        $this->assertStringContainsString($reservation->reservation_code, $fake->sent[1]['message']);
        $this->assertSame(1, NotificationLog::query()
            ->where('reservation_id', $reservation->id)
            ->where('kind', 'reminder')
            ->where('status', NotificationStatus::Sent)
            ->count());

        // 8) Check-in → completed. Alur utama selesai.
        $this->actingAs($this->owner())
            ->post(route('admin.reservations.check-in', $reservation))
            ->assertRedirect();

        $this->assertSame(ReservationStatus::Completed, $reservation->fresh()->status);
        $this->assertSame(1, NotificationLog::query()
            ->where('reservation_id', $reservation->id)
            ->where('kind', 'eticket')
            ->where('status', NotificationStatus::Sent)
            ->count());
    }

    public function test_slot_penuh_memberi_alternatif_dan_tidak_error(): void
    {
        $tomorrow = Carbon::tomorrow()->format('Y-m-d');
        $branch = Branch::factory()->create();
        $slotPenuh = $this->makeSlot($branch, $tomorrow, '09:00:00', '12:00:00', 10, 0);
        $slotSiang = $this->makeSlot($branch, $tomorrow, '13:00:00', '16:00:00', 10, 0);

        // Slot pagi diisi penuh oleh reservasi confirmed.
        $this->makeReservation($branch, $slotPenuh, $tomorrow, 10, ReservationStatus::Confirmed);

        $quota = (new QuotaService)->checkAvailability($slotPenuh);
        $this->assertFalse($quota['is_available']);
        $this->assertSame(0, $quota['remaining_quota']);

        $result = (new SlotAlternativeService(new QuotaService))
            ->alternativesForFullSlot($slotPenuh, 4);

        $this->assertNotEmpty($result['alternatives']);
        $this->assertNull($result['message']);
        $this->assertSame('nearest_same_branch', $result['alternatives'][0]['type']);
        $this->assertSame($slotSiang->id, $result['alternatives'][0]['slot_id']);
        $this->assertGreaterThanOrEqual(4, $result['alternatives'][0]['remaining_quota']);
    }

    public function test_slot_penuh_tanpa_alternatif_mengembalikan_pesan(): void
    {
        $tomorrow = Carbon::tomorrow()->format('Y-m-d');
        $branch = Branch::factory()->create();
        $slotPenuh = $this->makeSlot($branch, $tomorrow, '09:00:00', '12:00:00', 10, 0);

        $this->makeReservation($branch, $slotPenuh, $tomorrow, 10, ReservationStatus::Confirmed);

        $result = (new SlotAlternativeService(new QuotaService))
            ->alternativesForFullSlot($slotPenuh, 4);

        $this->assertSame([], $result['alternatives']);
        $this->assertNotNull($result['message']);
        $this->assertStringContainsString('Kuota penuh', $result['message']);
    }

    public function test_chatbot_membaca_data_yang_sama_dengan_katalog(): void
    {
        $this->disableAiService();

        $branch = Branch::factory()->create(['name' => 'Nabe Coffee Kusumanegara']);
        $bestSeller = Menu::factory()->create([
            'branch_id' => $branch->id, 'name' => 'Eskopsu Lait',
            'category' => 'coffee', 'price' => 13000,
            'is_available' => true, 'is_best_seller' => true,
        ]);
        Menu::factory()->create([
            'branch_id' => $branch->id, 'name' => 'Matcha Latte',
            'category' => 'non_coffee', 'price' => 25000, 'is_available' => true,
        ]);
        Menu::factory()->create([
            'branch_id' => $branch->id, 'name' => 'Menu Rahasia',
            'category' => 'coffee', 'price' => 99999, 'is_available' => false,
        ]);
        $promo = Promotion::factory()->create([
            'title' => 'Promo Akhir Tahun', 'branch_id' => null,
            'starts_at' => now()->subDay(), 'ends_at' => now()->addDay(),
        ]);

        $service = app(ChatbotReplyService::class);

        // Rekomendasi chatbot = menu best seller yang sama dengan katalog.
        $reply = $service->reply('rekomendasi menu terlaris', $branch->id);
        $this->assertSame('rekomendasi_menu', $reply['intent']);
        $this->assertFalse($reply['empty']);
        $titles = collect($reply['items'])->pluck('title')->all();
        $this->assertContains('Eskopsu Lait', $titles);
        $this->assertNotContains('Menu Rahasia', $titles);
        $bestSellerItem = collect($reply['items'])->firstWhere('title', 'Eskopsu Lait');
        $this->assertContains('Terlaris', $bestSellerItem['badges']);
        $this->assertContains('Promo', $bestSellerItem['badges']);

        $catalog = app(MenuCatalogService::class)->catalog(['branch_id' => $branch->id]);
        $catalogNames = $catalog->pluck('name')->all();
        $this->assertContains('Eskopsu Lait', $catalogNames);
        $this->assertContains('Matcha Latte', $catalogNames);
        $this->assertNotContains('Menu Rahasia', $catalogNames);

        // Promo chatbot = promo aktif yang sama dengan database.
        $promoReply = $service->reply('promo apa saja yang aktif', $branch->id);
        $this->assertSame('tanya_promo', $promoReply['intent']);
        $this->assertContains('Promo Akhir Tahun', collect($promoReply['items'])->pluck('title')->all());
        $this->assertSame('Promo Akhir Tahun', Promotion::query()->activeNow()->first()->title);
        $this->assertSame($promo->id, Promotion::query()->activeNow()->first()->id);

        // Menu yang dinonaktifkan hilang dari chatbot DAN katalog sekaligus.
        $bestSeller->update(['is_available' => false]);
        $replyAfter = $service->reply('rekomendasi menu terlaris', $branch->id);
        $this->assertNotContains('Eskopsu Lait', collect($replyAfter['items'])->pluck('title')->all());
        $catalogAfter = app(MenuCatalogService::class)->catalog(['branch_id' => $branch->id]);
        $this->assertNotContains('Eskopsu Lait', $catalogAfter->pluck('name')->all());
    }

    public function test_chatbot_tetap_menjawab_saat_service_ai_mati(): void
    {
        $branch = Branch::factory()->create();
        Menu::factory()->create([
            'branch_id' => $branch->id, 'name' => 'Eskopsu Lait',
            'category' => 'coffee', 'price' => 13000,
            'is_available' => true, 'is_best_seller' => true,
        ]);

        // Service AI tidak terjangkau: fallback kata kunci Laravel tetap jalan.
        config(['services.ai.url' => 'http://127.0.0.1:9']);

        $reply = app(ChatbotReplyService::class)->reply('rekomendasi menu terlaris', $branch->id);
        $this->assertSame('rekomendasi_menu', $reply['intent']);
        $this->assertFalse($reply['ai_ready']);
        $this->assertSame('laravel_fallback', $reply['source']);
        $this->assertFalse($reply['empty']);

        $this->postJson(route('chatbot.message'), ['message' => 'rekomendasi menu terlaris'])
            ->assertOk()
            ->assertJsonPath('intent', 'rekomendasi_menu')
            ->assertJsonPath('ai_ready', false);
    }

    public function test_chatbot_memakai_service_ai_bila_tersedia(): void
    {
        config(['services.ai.url' => 'http://127.0.0.1:5000']);
        Http::fake([
            '*' => Http::response([
                'intent' => 'tanya_promo', 'entities' => [], 'is_fallback' => false,
            ], 200),
        ]);

        $reply = app(ChatbotReplyService::class)->reply('ada promo apa', null);
        $this->assertSame('tanya_promo', $reply['intent']);
        $this->assertTrue($reply['ai_ready']);
        $this->assertSame('ai_service', $reply['source']);
    }

    public function test_chatbot_memakai_fallback_bila_service_ai_mengembalikan_fallback(): void
    {
        config(['services.ai.url' => 'http://127.0.0.1:5000']);
        Http::fake([
            '*' => Http::response([
                'intent' => 'tanya_promo', 'entities' => [], 'is_fallback' => true,
            ], 200),
        ]);

        $reply = app(ChatbotReplyService::class)->reply('ada promo apa', null);
        $this->assertSame('fallback', $reply['intent']);
        $this->assertTrue($reply['ai_ready']);
        $this->assertSame('ai_service', $reply['source']);
    }

    public function test_whatsapp_hanya_pada_event_yang_benar(): void
    {
        $fake = $this->useFakeGateway();
        $tomorrow = Carbon::tomorrow()->format('Y-m-d');
        $branch = Branch::factory()->create();
        $slot = $this->makeSlot($branch, $tomorrow, '09:00:00', '12:00:00');

        // Ditolak saat pending → tidak ada e-tiket sama sekali.
        $canceled = $this->makeReservation($branch, $slot, $tomorrow, 2, ReservationStatus::Pending);
        $this->actingAs($this->owner())
            ->post(route('admin.reservations.reject', $canceled))
            ->assertRedirect();
        $this->assertSame(ReservationStatus::Canceled, $canceled->fresh()->status);
        $this->assertDatabaseMissing('notification_logs', [
            'reservation_id' => $canceled->id,
            'channel' => 'whatsapp',
        ]);

        // Yang batal tidak dapat pengingat H-1.
        $this->artisan('app:send-h1-reminders')->assertSuccessful();
        $this->assertDatabaseMissing('notification_logs', [
            'reservation_id' => $canceled->id, 'kind' => 'reminder',
        ]);

        // Dikonfirmasi → e-tiket terkirim tepat sekali.
        $confirmed = $this->makeReservation($branch, $slot, $tomorrow, 2, ReservationStatus::Pending);
        $this->actingAs($this->owner())
            ->post(route('admin.reservations.accept', $confirmed))
            ->assertRedirect();
        $this->assertSame(1, NotificationLog::query()
            ->where('reservation_id', $confirmed->id)
            ->where('kind', 'eticket')
            ->count());

        // Konfirmasi ulang ditolak state machine; tidak ada e-tiket kedua.
        $this->actingAs($this->owner())
            ->post(route('admin.reservations.accept', $confirmed))
            ->assertRedirect()
            ->assertSessionHasErrors('status');
        $this->assertSame(1, NotificationLog::query()
            ->where('reservation_id', $confirmed->id)
            ->where('kind', 'eticket')
            ->count());
        $this->assertCount(1, $fake->sent);
    }

    public function test_gateway_gagal_status_tetap_berubah_dan_fallback_tercatat(): void
    {
        $this->useFakeGateway(true); // gateway selalu gagal
        $tomorrow = Carbon::tomorrow()->format('Y-m-d');
        $branch = Branch::factory()->create();
        $slot = $this->makeSlot($branch, $tomorrow, '09:00:00', '12:00:00');
        $reservation = $this->makeReservation($branch, $slot, $tomorrow, 2, ReservationStatus::Pending);

        // Konfirmasi tetap berhasil walau Baileys mati/gagal.
        $this->actingAs($this->owner())
            ->post(route('admin.reservations.accept', $reservation))
            ->assertRedirect();

        $this->assertSame(ReservationStatus::Confirmed, $reservation->fresh()->status);
        $this->assertDatabaseHas('notification_logs', [
            'reservation_id' => $reservation->id,
            'kind' => 'eticket',
            'status' => NotificationStatus::Failed->value,
        ]);
        $log = NotificationLog::query()
            ->where('reservation_id', $reservation->id)
            ->where('kind', 'eticket')
            ->firstOrFail();
        $this->assertNotNull($log->fallback_url);
        $this->assertStringContainsString('wa.me', $log->fallback_url);
        $this->assertStringContainsString($reservation->reservation_code, $log->fallback_url);
    }

    public function test_pengingat_h1_rombongan_besar_didahulukan(): void
    {
        $fake = $this->useFakeGateway();
        $tomorrow = Carbon::tomorrow()->format('Y-m-d');
        $branch = Branch::factory()->create();
        $slot = $this->makeSlot($branch, $tomorrow, '09:00:00', '12:00:00');

        $this->makeReservation($branch, $slot, $tomorrow, 2, ReservationStatus::Confirmed, '082222222222');
        $this->makeReservation($branch, $slot, $tomorrow, 12, ReservationStatus::Confirmed, '081111111111');

        $this->artisan('app:send-h1-reminders')->assertSuccessful();

        $this->assertCount(2, $fake->sent);
        // Rombongan besar (BR-4) dikirim lebih dulu.
        $this->assertSame('6281111111111', $fake->sent[0]['to']);
        $this->assertSame('6282222222222', $fake->sent[1]['to']);
    }

    public function test_data_kosong_tidak_error(): void
    {
        // Database segar tanpa menu, promo, cabang, maupun reservasi.
        $this->get(route('menu.index'))->assertOk();

        $service = app(ChatbotReplyService::class);
        $menuReply = $service->reply('rekomendasi menu terlaris');
        $this->assertSame('rekomendasi_menu', $menuReply['intent']);
        $this->assertTrue($menuReply['empty']);

        $promoReply = $service->reply('promo apa saja yang aktif');
        $this->assertSame('tanya_promo', $promoReply['intent']);
        $this->assertTrue($promoReply['empty']);

        // Cek status reservasi: route 4.4 sudah aktif di halaman status pelanggan.
        $statusReply = $service->reply('cek status reservasi saya');
        $this->assertSame('cek_reservasi', $statusReply['intent']);
        $this->assertStringNotContainsString('belum aktif', $statusReply['reply']);
        $this->assertStringContainsString('Cek Status', $statusReply['reply']);

        $this->assertNull((new QuotaService)->checkBySlot(999, Carbon::tomorrow()->format('Y-m-d'), '09:00:00'));

        $this->artisan('app:send-h1-reminders')
            ->assertSuccessful()
            ->expectsOutputToContain('0 reservasi');
    }
}
