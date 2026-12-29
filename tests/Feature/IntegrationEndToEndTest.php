<?php

namespace Tests\Feature;

use App\Enums\NotificationStatus;
use App\Enums\PaymentStatus;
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
use App\Services\Payment\PaymentSettingsService;
use App\Services\QuotaService;
use App\Services\SlotAlternativeService;
use App\Services\Telegram\TelegramBotCommandHandler;
use App\Services\WhatsApp\FakeWhatsAppGateway;
use App\Services\WhatsApp\WhatsAppGateway;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

/**
 * Integrasi akhir seluruh modul (7.4) — alur ujung-ke-ujung final
 * setelah seluruh modul merge: katalog, kuota, alternatif, form
 * reservasi, pre-order, pembayaran manual WhatsApp, status pelanggan
 * dan admin, chatbot/AI, dashboard analitik, Telegram/email, perintah
 * bot, WhatsApp Baileys, pengingat H-1, dan check-in.
 *
 * Test lama pada file ini tetap dipertahankan sebagai regresi; method
 * test_alur_final_* di bagian bawah membuktikan sambungan antar modul
 * yang baru tersedia pada integrasi final, bukan menduplikasi test
 * perilaku masing-masing modul.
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

    private function makeReservation(Branch $branch, CapacitySlot $slot, string $date, int $guests, ReservationStatus $status, string $phone = '081234567890', ?string $email = null): Reservation
    {
        $customer = Customer::factory()->create(array_filter([
            'phone' => $phone,
            'email' => $email,
        ], fn (mixed $v): bool => $v !== null));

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
        Mail::fake();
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

        // 5) Admin mengonfirmasi → e-tiket terkirim lewat email (bot WA tidak mengirim ke pelanggan).
        $this->actingAs($this->owner())
            ->post(route('admin.reservations.accept', $reservation))
            ->assertRedirect();

        $this->assertSame(ReservationStatus::Confirmed, $reservation->fresh()->status);
        $this->assertCount(0, $fake->sent);
        $customerLogs = NotificationLog::query()
            ->where('reservation_id', $reservation->id)
            ->where('channel', 'email')
            ->whereIn('kind', ['moved', 'eticket'])
            ->orderBy('id')
            ->get();
        $this->assertCount(2, $customerLogs);
        $this->assertStringContainsString('kami pindahkan', (string) $customerLogs[0]->message);
        $this->assertStringContainsString($reservation->reservation_code, (string) $customerLogs[1]->message);
        $this->assertDatabaseHas('notification_logs', [
            'reservation_id' => $reservation->id,
            'kind' => 'eticket',
            'channel' => 'email',
            'recipient' => $reservation->contactEmail(),
            'status' => NotificationStatus::Sent->value,
        ]);

        // 6) Daftar reservasi admin hari itu menampilkan reservasi + kode.
        $this->actingAs($this->owner())
            ->get(route('admin.reservations.index', ['date' => $tomorrow]))
            ->assertOk()
            ->assertSee($reservation->reservation_code);

        // 7) Pengingat H-1 terkirim sekali lewat email, tidak ganda walau command jalan dua kali.
        $this->artisan('app:send-h1-reminders')->assertSuccessful();
        $this->artisan('app:send-h1-reminders')->assertSuccessful();
        $this->assertCount(0, $fake->sent);
        $reminderLog = NotificationLog::query()
            ->where('reservation_id', $reservation->id)
            ->where('kind', 'reminder')
            ->where('channel', 'email')
            ->where('status', NotificationStatus::Sent)
            ->sole();
        $this->assertStringContainsString($reservation->reservation_code, (string) $reminderLog->message);

        // 8) Check-in → completed. Alur utama selesai.
        $this->travelTo($reservation->fresh()->reservation_date->setTime(9, 0));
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
            'kind' => 'discount', 'discount_type' => 'percent', 'discount_value' => 10, 'applies_to' => 'coffee',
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
        $this->assertNotContains('Promo', collect($reply['items'])->firstWhere('title', 'Matcha Latte')['badges']);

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

        // Ditolak saat pending → pelanggan dikabari lewat email, tetapi tidak ada e-tiket.
        Mail::fake();
        $canceled = $this->makeReservation($branch, $slot, $tomorrow, 2, ReservationStatus::Pending);
        $this->actingAs($this->owner())
            ->post(route('admin.reservations.reject', $canceled))
            ->assertRedirect();
        $this->assertSame(ReservationStatus::Canceled, $canceled->fresh()->status);
        $this->assertSame(['rejected'], $canceled->notificationLogs()->where('channel', 'email')->where('kind', 'rejected')->pluck('kind')->all());

        // Yang batal tidak dapat pengingat H-1.
        $this->artisan('app:send-h1-reminders')->assertSuccessful();
        $this->assertDatabaseMissing('notification_logs', [
            'reservation_id' => $canceled->id, 'kind' => 'reminder',
        ]);

        // Dikonfirmasi → e-tiket terkirim tepat sekali lewat email.
        $confirmed = $this->makeReservation($branch, $slot, $tomorrow, 2, ReservationStatus::Pending);
        $this->actingAs($this->owner())
            ->post(route('admin.reservations.accept', $confirmed))
            ->assertRedirect();
        $this->assertSame(1, NotificationLog::query()
            ->where('reservation_id', $confirmed->id)
            ->where('kind', 'eticket')
            ->where('channel', 'email')
            ->count());

        // Konfirmasi ulang ditolak state machine; tidak ada e-tiket kedua.
        $this->actingAs($this->owner())
            ->post(route('admin.reservations.accept', $confirmed))
            ->assertRedirect()
            ->assertSessionHasErrors('status');
        $this->assertSame(1, NotificationLog::query()
            ->where('reservation_id', $confirmed->id)
            ->where('kind', 'eticket')
            ->where('channel', 'email')
            ->count());
        // Bot WA tidak mengirim ke pelanggan.
        $this->assertCount(0, $fake->sent);
    }

    public function test_gateway_gagal_status_tetap_berubah_dan_fallback_tercatat(): void
    {
        Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP tidak tersedia.'));
        $tomorrow = Carbon::tomorrow()->format('Y-m-d');
        $branch = Branch::factory()->create();
        $slot = $this->makeSlot($branch, $tomorrow, '09:00:00', '12:00:00');
        $reservation = $this->makeReservation($branch, $slot, $tomorrow, 2, ReservationStatus::Pending);

        // Konfirmasi tetap berhasil walau SMTP gagal.
        $this->actingAs($this->owner())
            ->post(route('admin.reservations.accept', $reservation))
            ->assertRedirect();

        $this->assertSame(ReservationStatus::Confirmed, $reservation->fresh()->status);
        $this->assertDatabaseHas('notification_logs', [
            'reservation_id' => $reservation->id,
            'kind' => 'eticket',
            'channel' => 'email',
            'status' => NotificationStatus::Failed->value,
        ]);
        $log = NotificationLog::query()
            ->where('reservation_id', $reservation->id)
            ->where('kind', 'eticket')
            ->where('channel', 'email')
            ->firstOrFail();
        $this->assertNotNull($log->fallback_url);
        $this->assertStringContainsString('wa.me', $log->fallback_url);
        $this->assertStringContainsString($reservation->reservation_code, $log->fallback_url);
    }

    public function test_pengingat_h1_rombongan_besar_didahulukan(): void
    {
        Mail::fake();
        $fake = $this->useFakeGateway();
        $tomorrow = Carbon::tomorrow()->format('Y-m-d');
        $branch = Branch::factory()->create();
        $slot = $this->makeSlot($branch, $tomorrow, '09:00:00', '12:00:00');

        $this->makeReservation($branch, $slot, $tomorrow, 2, ReservationStatus::Confirmed, '082222222222', 'biasa@example.com');
        $this->makeReservation($branch, $slot, $tomorrow, 12, ReservationStatus::Confirmed, '081111111111', 'rombongan@example.com');

        $this->artisan('app:send-h1-reminders')->assertSuccessful();

        $logs = NotificationLog::query()->where('kind', 'reminder')->where('channel', 'email')->orderBy('id')->get();
        $this->assertCount(2, $logs);
        // Rombongan besar (BR-4) dikirim lebih dulu.
        $this->assertSame('rombongan@example.com', $logs[0]->recipient);
        $this->assertSame('biasa@example.com', $logs[1]->recipient);
        $this->assertCount(0, $fake->sent);
    }

    public function test_alur_final_form_reservasi_preorder_dp_admin_bot_dan_dashboard_lolos(): void
    {
        Mail::fake();
        $fake = $this->useFakeGateway();
        config([
            'services.telegram.enabled' => true,
            'services.telegram.bot_token' => 'test-bot-token',
            'services.telegram.api_url' => 'https://api.telegram.org',
            'services.ai.url' => '',
        ]);
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 77]], 200),
        ]);
        app(PaymentSettingsService::class)->update([
            'dp_required' => true,
            'dp_type' => 'percent',
            'dp_percent' => 30,
            'dp_fixed_amount' => 50000,
        ]);

        $tomorrow = Carbon::tomorrow()->format('Y-m-d');
        $branch = Branch::factory()->create([
            'name' => 'Nabe Coffee Final',
            'admin_whatsapp' => '081234567890',
            'telegram_chat_id' => '-100777',
            'pic_email' => 'final@nabe.test',
        ]);
        $slot = $this->makeSlot($branch, $tomorrow, '09:00:00', '12:00:00', 20, 0);
        $menu = Menu::factory()->create([
            'branch_id' => $branch->id,
            'name' => 'Menu Final Integrasi',
            'price' => 50000,
            'is_available' => true,
            'is_best_seller' => true,
        ]);

        // Form publik 4.2 + pre-order 5.1 + payment record 5.2 dalam satu submit.
        $this->post(route('reservation.store'), [
            'branch_id' => $branch->id,
            'reservation_date' => $tomorrow,
            'reservation_time' => '09:00',
            'guests' => 4,
            'preorder_pathway' => 'preorder',
            'preorder_items' => [$menu->id => 2],
            'customer_name' => 'Pelanggan Final',
            'customer_phone' => '081298765432',
            'customer_email' => 'final@example.com',
            'payment_scheme' => 'dp',
        ])->assertRedirect(route('reservation.create', ['step' => 6]));

        $reservation = Reservation::query()->with(['items', 'payment'])->firstOrFail();
        $this->assertSame(ReservationStatus::Pending, $reservation->status);
        $this->assertCount(1, $reservation->items);
        $this->assertSame(100000, $reservation->preorderTotal());
        $this->assertSame(PaymentStatus::AwaitingConfirmation, $reservation->payment->status);
        $this->assertSame(30000, (int) $reservation->payment->down_payment_amount);
        $this->assertDatabaseHas('notification_logs', [
            'reservation_id' => $reservation->id,
            'kind' => 'new_reservation',
            'channel' => 'telegram',
            'recipient' => '-100777',
            'status' => NotificationStatus::Sent->value,
        ]);

        // Tiket pelanggan memuat URL wa.me cabang dan total yang sama.
        $ticket = session('reservation_ticket');
        $this->assertSame(100000, $ticket['preorder_total']);
        $this->assertSame(30000, $ticket['down_payment_amount']);
        $this->assertStringStartsWith('https://wa.me/6281234567890?text=', (string) $ticket['whatsapp_url']);

        // Status pelanggan menemukan reservasi hanya dengan kode + nomor yang cocok.
        $this->post(route('reservation.status.lookup'), [
            'reservation_code' => $reservation->reservation_code,
            'phone' => '081298765432',
        ])->assertRedirect(route('reservation.status'));
        $this->get(route('reservation.status'))
            ->assertOk()
            ->assertSee($reservation->reservation_code)
            ->assertSee('Menunggu konfirmasi');

        // Admin menandai DP tanpa mengubah status reservasi.
        $owner = $this->owner();
        $this->actingAs($owner)
            ->post(route('admin.reservations.payment', $reservation), [
                'payment_status' => PaymentStatus::DownPaymentReceived->value,
                'payment_notes' => 'Bukti diterima di WhatsApp.',
            ])
            ->assertRedirect(route('admin.reservations.show', $reservation));
        $this->assertSame(ReservationStatus::Pending, $reservation->refresh()->status);
        $this->assertSame(30000, (int) $reservation->payment->refresh()->paid_amount);

        // Perintah bot cabang mengonfirmasi reservasi yang sama dan memicu e-tiket lewat email.
        $botResult = app(TelegramBotCommandHandler::class)
            ->handle('-100777', '/konfirmasi '.$reservation->reservation_code);
        $this->assertStringContainsString('berhasil dikonfirmasi', (string) $botResult['reply']);
        $this->assertSame(ReservationStatus::Confirmed, $reservation->refresh()->status);
        $this->assertCount(0, $fake->sent);
        $this->assertDatabaseHas('notification_logs', [
            'reservation_id' => $reservation->id,
            'kind' => 'eticket',
            'channel' => 'email',
            'recipient' => 'final@example.com',
            'status' => NotificationStatus::Sent->value,
        ]);
        $this->assertDatabaseHas('notification_logs', [
            'reservation_id' => $reservation->id,
            'kind' => 'status_changed',
            'channel' => 'telegram',
            'recipient' => '-100777',
        ]);

        // Dashboard owner membaca reservasi/heatmap/menu final dari data yang sama.
        $this->actingAs($owner)
            ->get(route('admin.analytics', ['branch_id' => $branch->id, 'date' => $tomorrow]))
            ->assertOk()
            ->assertSee('Menu Final Integrasi')
            ->assertSee($branch->name);

        // H-1 sekali saja, lalu check-in menutup alur.
        $this->artisan('app:send-h1-reminders')->assertSuccessful();
        $this->artisan('app:send-h1-reminders')->assertSuccessful();
        $this->assertSame(1, NotificationLog::query()
            ->where('reservation_id', $reservation->id)
            ->where('kind', 'reminder')
            ->where('status', NotificationStatus::Sent)
            ->count());

        $this->travelTo($reservation->fresh()->reservation_date->setTime(9, 0));
        $this->actingAs($owner)
            ->post(route('admin.reservations.check-in', $reservation))
            ->assertRedirect();
        $this->assertSame(ReservationStatus::Completed, $reservation->refresh()->status);

        // Perintah lintas cabang setelah alur selesai tidak dapat membatalkan data final.
        $otherBranch = Branch::factory()->create(['telegram_chat_id' => '-100888', 'pic_email' => null]);
        $cross = app(TelegramBotCommandHandler::class)
            ->handle('-100888', '/batal '.$reservation->reservation_code);
        $this->assertStringContainsString('tidak ditemukan untuk cabang ini', (string) $cross['reply']);
        $this->assertSame(ReservationStatus::Completed, $reservation->refresh()->status);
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
