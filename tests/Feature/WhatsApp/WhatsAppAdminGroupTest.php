<?php

namespace Tests\Feature\WhatsApp;

use App\Enums\NotificationStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Mail\ReservationNotificationMail;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Customer;
use App\Models\JobApplication;
use App\Models\JobOpening;
use App\Models\Menu;
use App\Models\NotificationLog;
use App\Models\Reservation;
use App\Models\User;
use App\Notifications\BranchNotificationDispatcher;
use App\Notifications\ReservationNotificationKind;
use App\Notifications\ReservationNotificationMessage;
use App\Services\Reservation\DatabaseReservationCreator;
use App\Services\Reservation\ReservationStatusService;
use App\Services\WhatsApp\FakeWhatsAppGateway;
use App\Services\WhatsApp\WhatsAppGateway;
use App\Services\WhatsApp\WhatsAppGroupCommandHandler;
use App\Services\WhatsApp\WhatsAppNotificationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WhatsAppAdminGroupTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN_GROUP = '120363012345678901@g.us';

    private const WEBHOOK_SECRET = 'test-wa-webhook-secret';

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Storage::fake('local');

        config([
            'services.whatsapp.enabled' => true,
            'services.whatsapp.admin_group_jid' => self::ADMIN_GROUP,
            'services.whatsapp.secret' => self::WEBHOOK_SECRET,
            'services.whatsapp.webhook_secret' => self::WEBHOOK_SECRET,
        ]);
    }

    private function fakeGateway(bool $fail = false): FakeWhatsAppGateway
    {
        $fake = new FakeWhatsAppGateway($fail);
        $this->app->instance(WhatsAppGateway::class, $fake);

        return $fake;
    }

    private function owner(): User
    {
        $this->withSession(['two_factor.passed' => true]);

        return User::factory()->owner()->create([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);
    }

    private function postWebhook(array $payload, ?string $secret = self::WEBHOOK_SECRET)
    {
        $headers = $secret !== null ? ['X-WhatsApp-Secret' => $secret] : [];

        return $this->postJson(route('whatsapp.webhook'), $payload, $headers);
    }

    public function test_tautan_dari_perintah_grup_memakai_alamat_web_bukan_alamat_gateway(): void
    {
        config(['app.url' => 'https://nabe.test']);
        $this->fakeGateway();
        $branch = Branch::factory()->create();
        $reservation = Reservation::factory()->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => CapacitySlot::factory()->create(['branch_id' => $branch->id])->id,
            'customer_id' => Customer::factory()->create(['email' => 'tamu@example.com'])->id,
            'reservation_date' => now()->addDay()->toDateString(),
            'status' => ReservationStatus::Pending,
        ]);
        $application = JobApplication::factory()->create();

        $send = fn (string $message) => $this->postJson('http://127.0.0.1:8000/whatsapp/webhook', [
            'group_jid' => self::ADMIN_GROUP,
            'message' => $message,
        ], ['X-WhatsApp-Secret' => self::WEBHOOK_SECRET])->assertOk()->json('reply');

        $this->assertStringContainsString('https://nabe.test/admin/applications/'.$application->id, $send('/detail '.$application->code));

        $send('/konfirmasi '.$reservation->reservation_code);
        $this->assertSame(ReservationStatus::Confirmed, $reservation->fresh()->status);

        $eticket = NotificationLog::query()->where('kind', 'eticket')->where('channel', 'email')->sole();
        $this->assertStringContainsString('https://nabe.test/status', $eticket->message);
        $this->assertSame(0, NotificationLog::query()->where('message', 'like', '%127.0.0.1%')->count());
    }

    public function test_reservasi_baru_prioritas_dan_reguler_mengirim_tepat_satu_pesan_ke_grup_admin_tanpa_nomor_hp(): void
    {
        $fake = $this->fakeGateway();
        $branch = Branch::factory()->create(['name' => 'Nabe Coffee Soragan', 'pic_email' => 'pic@nabe.test']);
        $slot = CapacitySlot::factory()->create([
            'branch_id' => $branch->id,
            'date' => now()->addDay()->toDateString(),
            'start_time' => '13:00:00',
            'end_time' => '15:00:00',
            'max_quota' => 50,
            'estimated_walk_in' => 0,
        ]);

        // 1. Reservasi prioritas tinggi (rombongan >= 10 orang): tepat 1 pesan + tanda prioritas, tanpa HP/email.
        app(DatabaseReservationCreator::class)->createPending([
            'branch_id' => $branch->id,
            'reservation_date' => $slot->date->toDateString(),
            'reservation_time' => '13:00',
            'guests' => 12,
            'preorder_pathway' => 'outlet',
            'customer_name' => 'Rina Kartika',
            'customer_phone' => '081234560001',
            'customer_email' => 'rina-privasi@example.com',
            'payment_scheme' => 'outlet',
        ]);

        $this->assertCount(1, $fake->sent);
        $prioMsg = $fake->sent[0]['message'];
        $this->assertSame(self::ADMIN_GROUP, $fake->sent[0]['to']);
        $this->assertStringContainsString('Reservasi baru · Soragan', $prioMsg);
        $this->assertStringContainsString('PRIORITAS TINGGI', $prioMsg);
        $this->assertStringContainsString('Balas pesan ini: *konfirmasi*', $prioMsg);
        $this->assertStringNotContainsString('081234560001', $prioMsg);
        $this->assertStringNotContainsString('rina-privasi@example.com', $prioMsg);

        // 2. Reservasi reguler (auto-confirm): tepat 1 pesan dengan info terkonfirmasi otomatis, tanpa HP/email.
        app(DatabaseReservationCreator::class)->createPending([
            'branch_id' => $branch->id,
            'reservation_date' => $slot->date->toDateString(),
            'reservation_time' => '13:00',
            'guests' => 2,
            'preorder_pathway' => 'outlet',
            'customer_name' => 'Budi Santoso',
            'customer_phone' => '081234560002',
            'customer_email' => 'budi-privasi@example.com',
            'payment_scheme' => 'outlet',
        ]);

        $this->assertCount(2, $fake->sent);
        $regMsg = $fake->sent[1]['message'];
        $this->assertStringContainsString('Soragan', $regMsg);
        $this->assertStringContainsString('Terkonfirmasi otomatis', $regMsg);
        $this->assertStringNotContainsString('PRIORITAS', $regMsg);
        $this->assertStringNotContainsString('081234560002', $regMsg);
        $this->assertStringNotContainsString('budi-privasi@example.com', $regMsg);
    }

    public function test_eskalasi_batal_reschedule_mandiri_lamaran_dan_inquiry_terkirim_tanpa_data_sensitif(): void
    {
        $fake = $this->fakeGateway();
        $branch = Branch::factory()->create(['name' => 'Nabe Coffee Demangan', 'pic_email' => 'pic@nabe.test']);
        $slot1 = CapacitySlot::factory()->create([
            'branch_id' => $branch->id,
            'date' => now()->addDays(2)->toDateString(),
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
            'max_quota' => 40,
            'estimated_walk_in' => 0,
        ]);
        $slot2 = CapacitySlot::factory()->create([
            'branch_id' => $branch->id,
            'date' => now()->addDays(3)->toDateString(),
            'start_time' => '14:00:00',
            'end_time' => '16:00:00',
            'max_quota' => 40,
            'estimated_walk_in' => 0,
        ]);

        $customer = Customer::factory()->create(['name' => 'Andi Wijaya', 'phone' => '081299998888', 'email' => 'andi@example.com']);
        $pendingOld = Reservation::factory()->forStatus(ReservationStatus::Pending)->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot1->id,
            'customer_id' => $customer->id,
            'reservation_date' => $slot1->date->toDateString(),
            'guest_count' => 12,
            'created_at' => now()->subMinutes(20),
        ]);

        // 1. Eskalasi > 15 menit
        $this->artisan('app:escalate-unconfirmed-reservations')->assertExitCode(0);
        $this->assertCount(1, $fake->sent);
        $this->assertStringContainsString('BELUM DIKONFIRMASI', $fake->sent[0]['message']);
        $this->assertStringNotContainsString('081299998888', $fake->sent[0]['message']);

        // 2. Reschedule mandiri oleh pelanggan
        $confirmed = Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot1->id,
            'customer_id' => $customer->id,
            'reservation_date' => $slot1->date->toDateString(),
            'guest_count' => 2,
        ]);
        $statusService = app(ReservationStatusService::class);
        $statusService->reschedule($confirmed, $slot2);

        $this->assertCount(2, $fake->sent);
        $this->assertStringContainsString('JADWAL DIUBAH', $fake->sent[1]['message']);
        $this->assertStringNotContainsString('081299998888', $fake->sent[1]['message']);

        // 3. Batal mandiri oleh pelanggan
        $statusService->cancel($confirmed->fresh());
        $this->assertCount(3, $fake->sent);
        $this->assertStringContainsString('RESERVASI DIBATALKAN', $fake->sent[2]['message']);
        $this->assertStringNotContainsString('081299998888', $fake->sent[2]['message']);

        // 4. Aksi admin di web (Terima/Check-in/Tolak) TIDAK spam ke grup WA
        $this->actingAs($this->owner())
            ->post(route('admin.reservations.accept', $pendingOld))
            ->assertRedirect();
        $this->assertCount(3, $fake->sent);

        // 5. Lamaran kerja & Partnership/Proposal baru masuk ke grup WA tanpa HP/email/CV
        $opening = JobOpening::factory()->create(['title' => 'Barista Shift Pagi', 'branch_id' => $branch->id]);
        $this->post(route('career.store', $opening), [
            'name' => 'Bagas Putra',
            'whatsapp' => '081277776666',
            'email' => 'bagas-rahasia@example.com',
            'cv' => UploadedFile::fake()->createWithContent('cv.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n"),
            'answers' => ['q1' => 'jawaban-rahasia'],
        ])->assertRedirect();

        $this->post(route('partnership.store'), [
            'name' => 'Sinta Partner',
            'organization' => 'Kopi Nusantara',
            'whatsapp' => '081255554444',
            'email' => 'sinta-partner@example.com',
            'category' => 'Lokasi',
            'message' => 'Ajukan kemitraan lokasi',
        ])->assertRedirect();

        $this->assertCount(5, $fake->sent);
        $jobMsg = $fake->sent[3]['message'];
        $partnerMsg = $fake->sent[4]['message'];

        $this->assertStringContainsString('LAMARAN BARU', $jobMsg);
        $this->assertStringContainsString('Demangan', $jobMsg);
        $this->assertStringNotContainsString('081277776666', $jobMsg);
        $this->assertStringNotContainsString('bagas-rahasia@example.com', $jobMsg);
        $this->assertStringNotContainsString('jawaban-rahasia', $jobMsg);

        $this->assertStringContainsString('PARTNERSHIP BARU', $partnerMsg);
        $this->assertStringContainsString('Semua cabang', $partnerMsg);
        $this->assertStringNotContainsString('081255554444', $partnerMsg);
        $this->assertStringNotContainsString('sinta-partner@example.com', $partnerMsg);
    }

    public function test_ringkasan_harian_0800_wib_terkirim_ke_grup_wa_dan_idempotent(): void
    {
        $fake = $this->fakeGateway();
        $branch = Branch::factory()->create(['name' => 'Nabe Coffee Kusumanegara', 'pic_email' => 'pic@nabe.test']);
        $slot = CapacitySlot::factory()->create([
            'branch_id' => $branch->id,
            'date' => '2026-12-26',
            'start_time' => '09:00:00',
            'end_time' => '11:00:00',
        ]);
        Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'customer_id' => Customer::factory()->create(['name' => 'Dewi Lestari', 'phone' => '081288887777'])->id,
            'reservation_code' => 'NABE-DIGEST-01',
            'reservation_date' => '2026-12-26',
            'guest_count' => 4,
        ]);

        $this->artisan('app:send-daily-digest --date=2026-12-26')->assertExitCode(0);
        // Jalankan ulang di tanggal yang sama -> idempotent, tidak mengirim dua kali.
        $this->artisan('app:send-daily-digest --date=2026-12-26')->assertExitCode(0);

        $this->assertCount(1, $fake->sent);
        $this->assertSame(self::ADMIN_GROUP, $fake->sent[0]['to']);
        $this->assertStringContainsString('NABE-DIGEST-01', $fake->sent[0]['message']);
        $this->assertStringContainsString('Nabe Coffee Kusumanegara', $fake->sent[0]['message']);
        $this->assertStringNotContainsString('081288887777', $fake->sent[0]['message']);

        $this->assertDatabaseHas('notification_logs', [
            'kind' => 'daily_digest',
            'channel' => BranchNotificationDispatcher::CHANNEL_WHATSAPP,
            'recipient' => self::ADMIN_GROUP,
            'status' => NotificationStatus::Sent->value,
        ]);
    }

    public function test_ketika_bot_mati_atau_gagal_reservasi_tetap_berhasil_dan_gagal_tercatat_di_log(): void
    {
        $this->fakeGateway(fail: true);
        $branch = Branch::factory()->create(['name' => 'Nabe Coffee Batikan', 'pic_email' => 'pic@nabe.test']);
        $slot = CapacitySlot::factory()->create([
            'branch_id' => $branch->id,
            'date' => now()->addDay()->toDateString(),
            'start_time' => '11:00:00',
            'end_time' => '13:00:00',
            'max_quota' => 30,
            'estimated_walk_in' => 0,
        ]);

        $ticket = app(DatabaseReservationCreator::class)->createPending([
            'branch_id' => $branch->id,
            'reservation_date' => $slot->date->toDateString(),
            'reservation_time' => '11:00',
            'guests' => 3,
            'preorder_pathway' => 'outlet',
            'customer_name' => 'Tamu Uji',
            'customer_phone' => '081200009999',
            'customer_email' => 'tamu-uji@example.com',
            'payment_scheme' => 'outlet',
        ]);

        $this->assertDatabaseHas('reservations', ['reservation_code' => $ticket['code']]);
        $this->assertDatabaseHas('notification_logs', [
            'reservation_id' => $ticket['reservation_id'],
            'kind' => ReservationNotificationKind::NEW_RESERVATION,
            'channel' => BranchNotificationDispatcher::CHANNEL_WHATSAPP,
            'recipient' => self::ADMIN_GROUP,
            'status' => NotificationStatus::Failed->value,
        ]);
    }

    public function test_keamanan_webhook_dan_filter_grup_pesan_biasa(): void
    {
        $this->postWebhook(['group_jid' => self::ADMIN_GROUP, 'message' => '/hariini'], null)
            ->assertStatus(403);
        $this->postWebhook(['group_jid' => self::ADMIN_GROUP, 'message' => '/hariini'], 'secret-salah')
            ->assertStatus(403);

        // Grup lain / chat pribadi diabaikan
        $this->postWebhook(['group_jid' => '120363099999999999@g.us', 'message' => '/hariini'])
            ->assertOk()
            ->assertJson(['ok' => true, 'handled' => false, 'reply' => null]);

        // Pesan milik bot sendiri diabaikan
        $this->postWebhook(['group_jid' => self::ADMIN_GROUP, 'message' => '/hariini', 'from_me' => true])
            ->assertOk()
            ->assertJson(['ok' => true, 'handled' => false, 'reply' => null]);

        // Obrolan biasa tanpa "/" diabaikan
        $this->postWebhook(['group_jid' => self::ADMIN_GROUP, 'message' => 'pagi tim semua cabang'])
            ->assertOk()
            ->assertJson(['ok' => true, 'handled' => false, 'reply' => null]);

        // Perintah tidak dikenal membalas teks standar
        $this->postWebhook(['group_jid' => self::ADMIN_GROUP, 'message' => '/tidaktahu'])
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'handled' => true,
                'reply' => WhatsAppGroupCommandHandler::UNKNOWN_COMMAND_REPLY,
            ]);
    }

    public function test_sembilan_perintah_admin_grup_wa_berjalan_dan_memicu_email_pembeli(): void
    {
        Carbon::setTestNow(Carbon::today('Asia/Jakarta')->setTime(8, 0));

        try {
            $soragan = Branch::factory()->create(['name' => 'Nabe Coffee Soragan']);
            $demangan = Branch::factory()->create(['name' => 'Nabe Coffee Demangan']);
            $today = today('Asia/Jakarta')->toDateString();
            $tomorrow = today('Asia/Jakarta')->addDay()->toDateString();

            $slotSoraganToday = CapacitySlot::factory()->create(['branch_id' => $soragan->id, 'date' => $today, 'start_time' => '10:00:00', 'end_time' => '12:00:00']);
            $slotDemanganTomorrow = CapacitySlot::factory()->create(['branch_id' => $demangan->id, 'date' => $tomorrow, 'start_time' => '15:00:00', 'end_time' => '17:00:00']);

            $customer = Customer::factory()->create(['name' => 'Citra Melati', 'phone' => '081233334444', 'email' => 'citra@example.com']);
            $menu = Menu::factory()->create(['branch_id' => $soragan->id, 'name' => 'Kopi Susu Nabe', 'price' => 25000]);

            $resToday = Reservation::factory()->forStatus(ReservationStatus::Pending)->create([
                'branch_id' => $soragan->id,
                'capacity_slot_id' => $slotSoraganToday->id,
                'customer_id' => $customer->id,
                'reservation_code' => 'NABE-WA-001',
                'reservation_date' => $today,
                'guest_count' => 10,
                'event_purpose' => 'Meeting Tim',
                'facilities' => ['Meeting room'],
            ]);
            $resToday->items()->create([
                'menu_id' => $menu->id,
                'quantity' => 2,
                'unit_price' => 25000,
                'subtotal' => 50000,
            ]);
            $resToday->payment()->create([
                'status' => PaymentStatus::AwaitingConfirmation,
                'total_amount' => 200000,
                'down_payment_amount' => 100000,
            ]);

            $resTomorrow = Reservation::factory()->forStatus(ReservationStatus::Pending)->create([
                'branch_id' => $demangan->id,
                'capacity_slot_id' => $slotDemanganTomorrow->id,
                'customer_id' => Customer::factory()->create(['name' => 'Dodi Pratama', 'phone' => '081244445555', 'email' => 'dodi@example.com'])->id,
                'reservation_code' => 'NABE-WA-002',
                'reservation_date' => $tomorrow,
                'guest_count' => 4,
                'event_purpose' => 'Arisan',
            ]);

            // 1. /hariini & /hariini soragan
            $hariIni = $this->postWebhook(['group_jid' => self::ADMIN_GROUP, 'message' => '/hariini soragan'])
                ->assertOk()
                ->json('reply');
            $this->assertStringContainsString('NABE-WA-001', $hariIni);
            $this->assertStringNotContainsString('NABE-WA-002', $hariIni);
            $this->assertStringNotContainsString('081233334444', $hariIni);

            // 2. /besok
            $besok = $this->postWebhook(['group_jid' => self::ADMIN_GROUP, 'message' => '/besok'])
                ->assertOk()
                ->json('reply');
            $this->assertStringContainsString('NABE-WA-002', $besok);
            $this->assertStringContainsString('Arisan', $besok);
            $this->assertStringNotContainsString('081244445555', $besok);

            // 3. /pending
            $pending = $this->postWebhook(['group_jid' => self::ADMIN_GROUP, 'message' => '/pending'])
                ->assertOk()
                ->json('reply');
            $this->assertStringContainsString('NABE-WA-001', $pending);
            $this->assertStringContainsString('NABE-WA-002', $pending);

            // 4. /detail <kode> (satu-satunya pesan yang memuat kontak pembeli)
            $detail = $this->postWebhook(['group_jid' => self::ADMIN_GROUP, 'message' => '/detail NABE-WA-001'])
                ->assertOk()
                ->json('reply');
            $this->assertStringContainsString('Nabe Coffee Soragan', $detail);
            $this->assertStringContainsString('2× Kopi Susu Nabe', $detail);
            $this->assertStringContainsString('Meeting room', $detail);
            $this->assertStringContainsString('WA: +6281233334444', $detail);
            $this->assertStringContainsString('Email: citra@example.com', $detail);

            // 5. /dp <kode> [nominal] -> ubah payment status + kirim email DP ke pembeli
            $dpReply = $this->postWebhook(['group_jid' => self::ADMIN_GROUP, 'message' => '/dp NABE-WA-001 100000'])
                ->assertOk()
                ->json('reply');
            $this->assertStringContainsString('Rp100.000', $dpReply);
            $this->assertSame(PaymentStatus::DownPaymentReceived, $resToday->payment->fresh()->status);
            $this->assertSame(100000, $resToday->payment->fresh()->paid_amount);
            Mail::assertSent(
                ReservationNotificationMail::class,
                fn (ReservationNotificationMail $mail): bool => $mail->hasTo('citra@example.com'),
            );
            $this->assertDatabaseHas('notification_logs', [
                'reservation_id' => $resToday->id,
                'kind' => WhatsAppNotificationService::KIND_PAYMENT,
                'channel' => 'email',
                'status' => NotificationStatus::Sent->value,
            ]);

            // 6. /konfirmasi <kode> -> confirmed + kirim e-tiket email ke pembeli
            $confirmReply = $this->postWebhook(['group_jid' => self::ADMIN_GROUP, 'message' => '/konfirmasi NABE-WA-001'])
                ->assertOk()
                ->json('reply');
            $this->assertStringContainsString('berhasil dikonfirmasi', $confirmReply);
            $this->assertSame(ReservationStatus::Confirmed, $resToday->fresh()->status);
            $this->assertDatabaseHas('notification_logs', [
                'reservation_id' => $resToday->id,
                'kind' => WhatsAppNotificationService::KIND_ETICKET,
                'channel' => 'email',
                'status' => NotificationStatus::Sent->value,
            ]);

            // 7. /checkin <kode> -> completed
            $checkinReply = $this->postWebhook(['group_jid' => self::ADMIN_GROUP, 'message' => '/checkin NABE-WA-001'])
                ->assertOk()
                ->json('reply');
            $this->assertStringContainsString('Check-in', $checkinReply);
            $this->assertSame(ReservationStatus::Completed, $resToday->fresh()->status);

            // 8. /batal <kode> [alasan] -> canceled + kirim email pembatalan ke pembeli
            $batalReply = $this->postWebhook(['group_jid' => self::ADMIN_GROUP, 'message' => '/batal NABE-WA-002 Ruang renovasi'])
                ->assertOk()
                ->json('reply');
            $this->assertStringContainsString('berhasil dibatalkan', $batalReply);
            $resTomorrow->refresh();
            $this->assertSame(ReservationStatus::Canceled, $resTomorrow->status);
            $this->assertSame('Ruang renovasi', $resTomorrow->cancel_reason);
            $this->assertDatabaseHas('notification_logs', [
                'reservation_id' => $resTomorrow->id,
                'kind' => WhatsAppNotificationService::KIND_REJECTED,
                'channel' => 'email',
                'status' => NotificationStatus::Sent->value,
            ]);

            // 9. /bantuan & /help
            foreach (['/bantuan', '/help'] as $helpCmd) {
                $helpReply = $this->postWebhook(['group_jid' => self::ADMIN_GROUP, 'message' => $helpCmd])
                    ->assertOk()
                    ->json('reply');
                foreach (['reservasi', 'hari ini', 'besok', 'pending', 'belum beres', 'kuota', 'lunas', 'tidak datang', 'detail', 'konfirmasi', 'batal', 'checkin', 'dp', 'bantuan'] as $name) {
                    $this->assertStringContainsString($name, $helpReply);
                }
            }
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_parsing_nominal_dp_ketat_guard_batal_dan_pertahankan_catatan_admin(): void
    {
        $branch = Branch::factory()->create(['name' => 'Nabe Coffee Soragan']);
        $slot = CapacitySlot::factory()->create(['branch_id' => $branch->id, 'date' => now()->addDay()->toDateString()]);

        $res = Reservation::factory()->forStatus(ReservationStatus::Pending)->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'customer_id' => Customer::factory()->create(['email' => 'dp-test@example.com'])->id,
            'reservation_code' => 'NABE-DP-01',
            'reservation_date' => $slot->date->toDateString(),
        ]);
        $res->payment()->create([
            'status' => PaymentStatus::AwaitingConfirmation,
            'total_amount' => 2000000,
            'down_payment_amount' => 500000,
            'notes' => 'Transfer BCA atas nama awal',
        ]);

        // Format tidak jelas atau negatif wajib ditolak tanpa ubah DB atau kirim email.
        foreach (['/dp NABE-DP-01 -50000', '/dp NABE-DP-01 50rb a/n Budi 2'] as $invalidCmd) {
            $reply = $this->postWebhook(['group_jid' => self::ADMIN_GROUP, 'message' => $invalidCmd])
                ->assertOk()
                ->json('reply');
            $this->assertStringContainsString('Format nominal DP tidak valid', $reply);
        }
        $this->assertSame(PaymentStatus::AwaitingConfirmation, $res->payment->fresh()->status);
        Mail::assertNothingSent();

        // Format valid: 100rb -> 100.000, 100k -> 100.000, 50.000,00 -> 50.000, Rp 100.000 -> 100.000, 1,5jt -> 1.500.000
        $cases = [
            ['100rb', 100000, 'Rp100.000'],
            ['100k', 100000, 'Rp100.000'],
            ['50.000,00', 50000, 'Rp50.000'],
            ['Rp 100.000', 100000, 'Rp100.000'],
            ['1,5jt', 1500000, 'Rp1.500.000'],
        ];

        foreach ($cases as [$input, $expectedInt, $expectedFormatted]) {
            $reply = $this->postWebhook(['group_jid' => self::ADMIN_GROUP, 'message' => "/dp NABE-DP-01 {$input}"])
                ->assertOk()
                ->json('reply');
            $this->assertStringContainsString($expectedFormatted, $reply);
            $payment = $res->payment->fresh();
            $this->assertSame(PaymentStatus::DownPaymentReceived, $payment->status);
            $this->assertSame($expectedInt, $payment->paid_amount);
            // Catatan pembayaran admin sebelumnya tidak tertimpa.
            $this->assertSame('Transfer BCA atas nama awal', $payment->notes);
        }

        // Guard reservasi batal tidak boleh ditandai DP.
        $canceled = Reservation::factory()->forStatus(ReservationStatus::Canceled)->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'reservation_code' => 'NABE-DP-BATAL',
            'reservation_date' => $slot->date->toDateString(),
        ]);
        $cancelReply = $this->postWebhook(['group_jid' => self::ADMIN_GROUP, 'message' => '/dp NABE-DP-BATAL 100rb'])
            ->assertOk()
            ->json('reply');
        $this->assertStringContainsString('sudah dibatalkan', $cancelReply);
        $this->assertNull($canceled->payment);
    }

    public function test_pending_dan_aksi_grup_mencakup_rescheduled_samaran_catatan_filter_ambigu_dan_retry(): void
    {
        $fake = $this->fakeGateway();
        $soragan = Branch::factory()->create(['name' => 'Nabe Coffee Soragan']);
        $batikan = Branch::factory()->create(['name' => 'Nabe Coffee Batikan']);
        $tomorrow = today('Asia/Jakarta')->addDay()->toDateString();
        $slotTomorrow = CapacitySlot::factory()->create(['branch_id' => $soragan->id, 'date' => $tomorrow, 'start_time' => '13:00:00', 'end_time' => '15:00:00']);

        $rescheduled = Reservation::factory()->forStatus(ReservationStatus::Rescheduled)->create([
            'branch_id' => $soragan->id,
            'capacity_slot_id' => $slotTomorrow->id,
            'customer_id' => Customer::factory()->create(['name' => 'Hana Sari', 'phone' => '081211112222', 'email' => 'hana@example.com'])->id,
            'reservation_code' => 'NABE-RESCH-01',
            'reservation_date' => $tomorrow,
            'notes' => 'Hubungi 0812-3456-7890 atau hana.pribadi@gmail.com dekat colokan',
        ]);

        // 1. /pending menampilkan status Rescheduled juga, bukan hanya Pending
        $pendingReply = $this->postWebhook(['group_jid' => self::ADMIN_GROUP, 'message' => '/pending'])
            ->assertOk()
            ->json('reply');
        $this->assertStringContainsString('NABE-RESCH-01', $pendingReply);
        $this->assertStringContainsString('Dijadwal Ulang', $pendingReply);

        // 2. whatsappGroupBody untuk Rescheduled menyertakan petunjuk balasan & menyamarkan HP/email pada Catatan
        $groupMsg = ReservationNotificationMessage::whatsappGroupBody($rescheduled, ReservationNotificationKind::STATUS_CHANGED);
        $this->assertStringContainsString('Balas pesan ini: *konfirmasi*', $groupMsg);
        $this->assertStringContainsString("└ NABE-RESCH-01\n", $groupMsg);
        $this->assertStringContainsString('dekat colokan', $groupMsg);
        $this->assertStringNotContainsString('0812-3456-7890', $groupMsg);
        $this->assertStringNotContainsString('hana.pribadi@gmail.com', $groupMsg);

        // 3. /detail juga menyamarkan HP/email yang ditulis pelanggan di kolom Catatan
        $detailReply = $this->postWebhook(['group_jid' => self::ADMIN_GROUP, 'message' => '/detail NABE-RESCH-01'])
            ->assertOk()
            ->json('reply');
        $this->assertStringContainsString('dekat colokan', $detailReply);
        $this->assertStringNotContainsString('0812-3456-7890', $detailReply);
        $this->assertStringNotContainsString('hana.pribadi@gmail.com', $detailReply);

        // 4. Filter cabang yang ambigu (cocok >1 cabang) meminta pilihan spesifik
        $ambiguousReply = $this->postWebhook(['group_jid' => self::ADMIN_GROUP, 'message' => '/hariini nabe coffee'])
            ->assertOk()
            ->json('reply');
        $this->assertStringContainsString('cocok dengan beberapa cabang', $ambiguousReply);
        $this->assertStringContainsString('Soragan', $ambiguousReply);
        $this->assertStringContainsString('Batikan', $ambiguousReply);

        // 5. /konfirmasi & /batal untuk jadwal yang sudah lewat melaporkan bahwa email tidak dikirim
        Carbon::setTestNow(Carbon::today('Asia/Jakarta')->setTime(16, 0));
        try {
            $pastSlot = CapacitySlot::factory()->create([
                'branch_id' => $batikan->id,
                'date' => Carbon::today('Asia/Jakarta')->toDateString(),
                'start_time' => '09:00:00',
                'end_time' => '11:00:00',
            ]);
            $pastRes = Reservation::factory()->forStatus(ReservationStatus::Pending)->create([
                'branch_id' => $batikan->id,
                'capacity_slot_id' => $pastSlot->id,
                'reservation_code' => 'NABE-LEWAT-01',
                'reservation_date' => $pastSlot->date->toDateString(),
            ]);

            $pastConfirm = $this->postWebhook(['group_jid' => self::ADMIN_GROUP, 'message' => '/konfirmasi NABE-LEWAT-01'])
                ->assertOk()
                ->json('reply');
            $this->assertStringContainsString('e-tiket email tidak dikirim', $pastConfirm);

            // Yang sudah dikonfirmasi dan jamnya lewat dicatat "tidak datang", sama seperti di web.
            $this->assertStringContainsString('tidak bisa dibatalkan', $this->postWebhook(['group_jid' => self::ADMIN_GROUP, 'message' => '/batal NABE-LEWAT-01 Telat'])->json('reply'));
            $this->assertSame(ReservationStatus::Confirmed, $pastRes->fresh()->status);

            $pastRes->fresh()->update(['status' => ReservationStatus::Pending]);
            $pastCancel = $this->postWebhook(['group_jid' => self::ADMIN_GROUP, 'message' => '/batal NABE-LEWAT-01 Telat'])
                ->assertOk()
                ->json('reply');
            $this->assertStringContainsString('email pemberitahuan tidak dikirim', $pastCancel);
        } finally {
            Carbon::setTestNow();
        }

        // 6. Retry log WA gagal dengan recipient kosong atau JID grup lama disinkronkan ke WHATSAPP_ADMIN_GROUP_JID aktif
        $failedLog = NotificationLog::create([
            'reservation_id' => $rescheduled->id,
            'kind' => ReservationNotificationKind::NEW_RESERVATION,
            'recipient' => '120363000000000000@g.us',
            'channel' => BranchNotificationDispatcher::CHANNEL_WHATSAPP,
            'status' => NotificationStatus::Failed,
            'attempts' => 1,
            'last_error' => 'Grup lama sudah diganti.',
            'message' => '[Nabe Coffee Soragan] Pesan uji retry',
        ]);

        $this->actingAs($this->owner())
            ->post(route('admin.notifications.retry', $failedLog))
            ->assertRedirect();

        $failedLog->refresh();
        $this->assertSame(self::ADMIN_GROUP, $failedLog->recipient);
        $this->assertSame(NotificationStatus::Sent, $failedLog->status);
        $this->assertCount(1, $fake->sent);

        // 7. Webhook nonaktif (503) & secret kosong (403) fail-closed
        config(['services.whatsapp.webhook_secret' => '']);
        $this->postWebhook(['group_jid' => self::ADMIN_GROUP, 'message' => '/hariini'])
            ->assertStatus(403);

        config(['services.whatsapp.webhook_secret' => self::WEBHOOK_SECRET, 'services.whatsapp.enabled' => false]);
        $this->postWebhook(['group_jid' => self::ADMIN_GROUP, 'message' => '/hariini'])
            ->assertStatus(503);
    }

    public function test_regex_samaran_pertahankan_tanggal_jam_nominal_dan_samarkan_event_purpose_serta_dp_ulang(): void
    {
        config(['services.whatsapp.enabled' => true]);

        // SanitizeGroupText tidak boleh menyamarkan tanggal, jam, maupun nominal, tetapi menyamarkan 0812/3456/7890 & email
        $text = 'Acara 26-12-2026 jam 18.00 - 21.00 total 1.500.000 CP 0812/3456/7890 atau panitia@example.com';
        $sanitized = ReservationNotificationMessage::sanitizeGroupText($text);
        $this->assertStringContainsString('26-12-2026', $sanitized);
        $this->assertStringContainsString('18.00 - 21.00', $sanitized);
        $this->assertStringContainsString('1.500.000', $sanitized);
        $this->assertStringNotContainsString('0812/3456/7890', $sanitized);
        $this->assertStringNotContainsString('panitia@example.com', $sanitized);

        $branch = Branch::factory()->create(['name' => 'Nabe Coffee Soragan']);
        $slot = CapacitySlot::factory()->create(['branch_id' => $branch->id, 'date' => now()->addDay()->toDateString()]);
        $res = Reservation::factory()->forStatus(ReservationStatus::Pending)->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'customer_id' => Customer::factory()->create(['email' => 'acara@example.com'])->id,
            'reservation_code' => 'NABE-EVENT-01',
            'reservation_date' => $slot->date->toDateString(),
            'event_purpose' => 'Meeting CP +62 812-9876-5432 tanggal 27-12-2026',
        ]);
        $res->payment()->create([
            'status' => PaymentStatus::AwaitingConfirmation,
            'total_amount' => 0,
            'down_payment_amount' => 0,
        ]);

        // event_purpose disamarkan di pesan grup & /detail, tanggal tetap utuh
        $groupMsg = ReservationNotificationMessage::whatsappGroupBody($res, ReservationNotificationKind::HIGH_PRIORITY);
        $this->assertStringContainsString('27-12-2026', $groupMsg);
        $this->assertStringNotContainsString('812-9876-5432', $groupMsg);

        $detailReply = $this->postWebhook(['group_jid' => self::ADMIN_GROUP, 'message' => '/detail NABE-EVENT-01'])
            ->assertOk()
            ->json('reply');
        $this->assertStringContainsString('27-12-2026', $detailReply);
        $this->assertStringNotContainsString('812-9876-5432', $detailReply);

        // Batas atas wajar saat total_amount === 0
        $overLimit = $this->postWebhook(['group_jid' => self::ADMIN_GROUP, 'message' => '/dp NABE-EVENT-01 500jt'])
            ->assertOk()
            ->json('reply');
        $this->assertStringContainsString('melebihi batas wajar', $overLimit);

        // /dp pertama kali kirim email; /dp ulang tanpa nominal baru membedakan balasan (tidak kirim email ulang)
        $firstDp = $this->postWebhook(['group_jid' => self::ADMIN_GROUP, 'message' => '/dp NABE-EVENT-01 250rb'])
            ->assertOk()
            ->json('reply');
        $this->assertStringContainsString('Konfirmasi DP dikirim ke email pelanggan', $firstDp);
        Mail::assertSentCount(1);

        $repeatDp = $this->postWebhook(['group_jid' => self::ADMIN_GROUP, 'message' => '/dp NABE-EVENT-01'])
            ->assertOk()
            ->json('reply');
        $this->assertStringContainsString('sudah berstatus DP diterima', $repeatDp);
        $this->assertStringNotContainsString('Konfirmasi DP dikirim', $repeatDp);
        Mail::assertSentCount(1);
    }
}
