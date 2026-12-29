<?php

namespace Tests\Feature;

use App\Enums\NotificationStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Mail\ReservationNotificationMail;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Reservation\BookingCircuitBreaker;
use App\Services\Reservation\DatabaseReservationCreator;
use App\Services\Security\EmailBudgetService;
use App\Services\WhatsApp\Bot\ReservationPicker;
use App\Services\WhatsApp\FakeWhatsAppGateway;
use App\Services\WhatsApp\ReservationMessageTemplates;
use App\Services\WhatsApp\WhatsAppGateway;
use App\Services\WhatsApp\WhatsAppGroupCommandHandler;
use App\Services\WhatsApp\WhatsAppNotificationService;
use App\Services\WhatsApp\WhatsAppSendResult;
use App\Support\ClientIp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SecurityAntiBotAndCircuitBreakerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Cache::flush();
    }

    public function test_client_ip_memotong_ipv6_ke_prefiks_64_dan_mempertahankan_ipv4_serta_kanonisasi_gmail(): void
    {
        $this->assertSame('203.0.113.10', ClientIp::subnetKey('203.0.113.10'));
        $this->assertSame('203.0.113.10', ClientIp::subnetKey('::ffff:203.0.113.10'));
        $this->assertSame(
            ClientIp::subnetKey('2001:db8:abcd:1234::1'),
            ClientIp::subnetKey('2001:db8:abcd:1234:ffff:eeee:dddd:cccc'),
        );
        $this->assertNotSame(
            ClientIp::subnetKey('2001:db8:abcd:1234::1'),
            ClientIp::subnetKey('2001:db8:abcd:1235::1'),
        );

        $this->assertSame('budi@gmail.com', ClientIp::canonicalEmail('B.u.d.i+spam123@Gmail.com '));
        $this->assertSame('budi@gmail.com', ClientIp::canonicalEmail('bu.di@googlemail.com'));
        $this->assertSame('user.name+tag@example.org', ClientIp::canonicalEmail(' User.Name+tag@EXAMPLE.org'));
    }

    public function test_throttle_ipv6_mengelompokkan_rotasi_host_dalam_satu_subnet_64(): void
    {
        [$branch, $date] = $this->branchWithSlots(1, quota: 60);

        for ($i = 1; $i <= 5; $i++) {
            $ip = sprintf('2001:db8:cafe:1234::%x', $i);
            $this->withServerVariables(['REMOTE_ADDR' => $ip])
                ->post(route('reservation.store'), $this->bookingPayload($branch, $date, '09:00', "08123456000{$i}", "tamu{$i}@example.com"))
                ->assertRedirect(route('reservation.create', ['step' => 6]));
        }

        // Alamat ke-6 masih satu /64 -> ditolak 429 walau 64 bit belakang berubah.
        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:cafe:1234:aaaa:bbbb:cccc:dddd'])
            ->post(route('reservation.store'), $this->bookingPayload($branch, $date, '09:00', '081234560006', 'tamu6@example.com'))
            ->assertStatus(429);
    }

    public function test_turnstile_wajib_dan_fail_closed_bila_diaktifkan(): void
    {
        [$branch, $date] = $this->branchWithSlots(1);

        config()->set('app.url', 'https://nabecoffe.app');
        config()->set('services.turnstile.enabled', true);
        config()->set('services.turnstile.site_key', 'site-key-uji');
        config()->set('services.turnstile.secret_key', '');

        // Enabled tanpa secret key -> fail-closed!
        $this->from(route('reservation.create'))
            ->post(route('reservation.store'), $this->bookingPayload($branch, $date) + [
                'cf-turnstile-response' => 'token-valid',
            ])
            ->assertRedirect(route('reservation.create'))
            ->assertSessionHasErrors('cf-turnstile-response');

        $this->assertSame(0, Reservation::count());

        // Set secret key, tetapi kirim tanpa token sama sekali -> tetap ditolak (implicit rule).
        config()->set('services.turnstile.secret_key', 'secret-uji');

        Http::fake([
            'challenges.cloudflare.com/*' => Http::sequence()
                ->push(['success' => true, 'hostname' => 'evil.example', 'action' => 'reservation'], 200)
                ->push(['success' => true, 'hostname' => 'nabecoffe.app', 'action' => 'login'], 200)
                ->push(['success' => true, 'hostname' => 'nabecoffe.app', 'action' => 'reservation'], 200),
        ]);

        $this->from(route('reservation.create'))
            ->post(route('reservation.store'), $this->bookingPayload($branch, $date))
            ->assertRedirect(route('reservation.create'))
            ->assertSessionHasErrors('cf-turnstile-response');

        Http::assertNothingSent();

        // Hostname tidak cocok -> ditolak.
        $this->from(route('reservation.create'))
            ->post(route('reservation.store'), $this->bookingPayload($branch, $date) + [
                'cf-turnstile-response' => 'token-host-salah',
            ])
            ->assertSessionHasErrors('cf-turnstile-response');

        // Action tidak cocok -> ditolak.
        $this->from(route('reservation.create'))
            ->post(route('reservation.store'), $this->bookingPayload($branch, $date) + [
                'cf-turnstile-response' => 'token-action-salah',
            ])
            ->assertSessionHasErrors('cf-turnstile-response');

        // Valid penuh -> lolos 1 kali, lalu replay token yang sama ditolak!
        $this->post(route('reservation.store'), $this->bookingPayload($branch, $date) + [
            'cf-turnstile-response' => 'token-sekali-pakai',
        ])
            ->assertRedirect(route('reservation.create', ['step' => 6]))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Reservation::count());

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.77'])
            ->from(route('reservation.create'))
            ->post(route('reservation.store'), $this->bookingPayload($branch, $date, '09:00', '081299998888', 'lain@example.com') + [
                'cf-turnstile-response' => 'token-sekali-pakai',
            ])
            ->assertSessionHasErrors('cf-turnstile-response');

        $this->assertSame(1, Reservation::count());
    }

    public function test_honeypot_reservasi_menolak_bot_secara_senyap(): void
    {
        [$branch, $date] = $this->branchWithSlots(1);

        $this->post(route('reservation.store'), $this->bookingPayload($branch, $date) + [
            'website' => 'https://spam-bot.invalid',
        ])->assertRedirect(route('reservation.create'));

        $this->assertSame(0, Reservation::count());
        Mail::assertNothingSent();
    }

    public function test_batas_reservasi_aktif_per_nomor_dan_kanonisasi_email_gmail(): void
    {
        [$branch, $date] = $this->branchWithSlots(3, quota: 40);
        $creator = app(DatabaseReservationCreator::class);

        $creator->createPending($this->bookingPayload($branch, $date, '09:00', '081234567890', 'pelanggan.nabe@gmail.com'));
        $creator->createPending($this->bookingPayload($branch, $date, '12:00', '+6281234567890', 'pelanggan2@example.com'));

        // Reservasi aktif ke-3 dengan nomor sama (format berbeda) ditolak.
        try {
            $creator->createPending($this->bookingPayload($branch, $date, '15:00', '6281234567890', 'pelanggan3@example.com'));
            $this->fail('Seharusnya ditolak oleh batas reservasi aktif per nomor.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('customer_phone', $e->errors());
        }

        // Reservasi aktif ke-2 dengan variasi Gmail dot+plus masih boleh, ke-3 ditolak!
        $creator->createPending($this->bookingPayload($branch, $date, '12:00', '081300001111', 'p.e.l.a.n.g.g.a.n.nabe+2@gmail.com'));

        try {
            $creator->createPending($this->bookingPayload($branch, $date, '15:00', '081300002222', 'pelanggannabe+3@googlemail.com'));
            $this->fail('Seharusnya ditolak oleh batas reservasi aktif per email kanonis.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('customer_email', $e->errors());
        }
    }

    public function test_circuit_breaker_menonaktifkan_auto_confirm_dan_meringkas_notifikasi_wa_saat_lonjakan(): void
    {
        config()->set('services.whatsapp.enabled', true);
        config()->set('services.whatsapp.admin_group_jid', '120363000000@g.us');
        $fakeWa = new FakeWhatsAppGateway;
        $this->app->instance(WhatsAppGateway::class, $fakeWa);

        [$branch, $date] = $this->branchWithSlots(1, quota: 200);
        $creator = app(DatabaseReservationCreator::class);

        // 5 reservasi pertama normal -> auto-confirm (Confirmed) + 5 notif WA grup.
        for ($i = 1; $i <= 5; $i++) {
            $ticket = $creator->createPending(
                $this->bookingPayload($branch, $date, '09:00', "08120000100{$i}", "normal{$i}@example.com"),
            );
            $this->assertTrue($ticket['auto_confirmed']);
        }

        $this->assertCount(5, $fakeWa->sent);
        $this->assertFalse(app(BookingCircuitBreaker::class)->isGlobalActive());

        // Reservasi ke-6 dan ke-7 dalam 10 menit -> circuit breaker aktif!
        // Auto-confirm dimatikan (masuk Pending) dan WA hanya mengirim 1 pesan ringkasan (total 6 pesan, bukan 7).
        $sixth = $creator->createPending(
            $this->bookingPayload($branch, $date, '09:00', '081200001006', 'lonjakan6@example.com'),
        );
        $seventh = $creator->createPending(
            $this->bookingPayload($branch, $date, '09:00', '081200001007', 'lonjakan7@example.com'),
        );

        $this->assertFalse($sixth['auto_confirmed']);
        $this->assertSame('pending', $sixth['status']);
        $this->assertFalse($seventh['auto_confirmed']);
        $this->assertSame('pending', $seventh['status']);
        $this->assertTrue(app(BookingCircuitBreaker::class)->isGlobalActive());

        $this->assertCount(6, $fakeWa->sent);
        $this->assertStringContainsString('MODE PENGAMAN RESERVASI', $fakeWa->sent[5]['message']);
    }

    public function test_circuit_breaker_cabang_aktif_bila_booking_tanpa_dp_melebihi_50_persen_kapasitas(): void
    {
        [$branch, $date] = $this->branchWithSlots(1, quota: 20);
        $creator = app(DatabaseReservationCreator::class);

        // Booking 1: 6/20 (30%) -> normal auto-confirm.
        $first = $creator->createPending(
            $this->bookingPayload($branch, $date, '09:00', '081233330001', 'satu@example.com', guests: 6),
        );
        $this->assertTrue($first['auto_confirmed']);

        // Booking 2: +6 = 12/20 (60% > 50%) dengan >= 2 transaksi outlet -> circuit breaker cabang aktif (Pending).
        $second = $creator->createPending(
            $this->bookingPayload($branch, $date, '09:00', '081233330002', 'dua@example.com', guests: 6),
        );
        $this->assertFalse($second['auto_confirmed']);
        $this->assertSame('pending', $second['status']);
        $this->assertTrue(app(BookingCircuitBreaker::class)->isBranchDateActive($branch->id, $date));
    }

    public function test_email_budget_menahan_email_otomatis_namun_tetap_memprioritaskan_perubahan_status_admin(): void
    {
        config()->set('services.email_budget.daily_soft_limit', 2);
        config()->set('services.email_budget.per_recipient_daily', 3);

        $budget = app(EmailBudgetService::class);
        $budget->recordSent('a@example.com');
        $budget->recordSent('b@example.com');

        [$branch, $date] = $this->branchWithSlots(1, quota: 40);
        $creator = app(DatabaseReservationCreator::class);

        // Jatah global 2 sudah tercapai -> auto-eticket pelanggan DAN email internal cabang ditahan di log (Failed).
        $ticket = $creator->createPending(
            $this->bookingPayload($branch, $date, '09:00', '081277770001', 'pembeli@example.com'),
        );

        Mail::assertNotSent(
            ReservationNotificationMail::class,
            fn (ReservationNotificationMail $mail): bool => $mail->hasTo('pembeli@example.com'),
        );
        Mail::assertNotSent(
            ReservationNotificationMail::class,
            fn (ReservationNotificationMail $mail): bool => $mail->hasTo('pic@example.com'),
        );

        $this->assertDatabaseHas('notification_logs', [
            'reservation_id' => $ticket['reservation_id'],
            'kind' => WhatsAppNotificationService::KIND_ETICKET,
            'status' => NotificationStatus::Failed->value,
        ]);

        // Perubahan status oleh admin (mis. pembatalan) tetap diprioritaskan di atas batas lunak global.
        $reservation = Reservation::findOrFail($ticket['reservation_id']);
        $reservation->update(['status' => ReservationStatus::Canceled]);
        $log = app(WhatsAppNotificationService::class)->send($reservation, WhatsAppNotificationService::KIND_REJECTED);

        $this->assertSame(NotificationStatus::Sent, $log->status);
        Mail::assertSent(
            ReservationNotificationMail::class,
            fn (ReservationNotificationMail $mail): bool => $mail->hasTo('pembeli@example.com'),
        );
    }

    public function test_cek_status_dibatasi_per_nomor_per_subnet_dan_batas_lintas_ip_lebih_longgar(): void
    {
        $customer = Customer::factory()->create(['phone' => '081288887777']);
        $branch = Branch::factory()->create();
        $slot = CapacitySlot::factory()->create(['branch_id' => $branch->id]);
        $reservation = Reservation::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'reservation_date' => $slot->date,
        ]);

        // 5 kegagalan dari subnet IPv6 yang sama mengunci subnet itu untuk nomor tersebut.
        for ($i = 1; $i <= 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "2001:db8:abcd:1111::{$i}"])
                ->post(route('reservation.status.lookup'), [
                    'reservation_code' => 'NABE-20261201-SALAH'.$i,
                    'phone' => '+62 812-8888-7777',
                ])
                ->assertRedirect(route('reservation.status'))
                ->assertSessionHas('lookup_error');
        }

        // Pemilik sah dari IP lain tetap bisa masuk walau penyerang gagal 5 kali dari subnet berbeda.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.99'])
            ->post(route('reservation.status.lookup'), [
                'reservation_code' => $reservation->reservation_code,
                'phone' => '081288887777',
            ])
            ->assertRedirect(route('reservation.status'))
            ->assertSessionMissing('lookup_error');

        $this->assertSame($reservation->id, session('verified_reservation_id'));

        // Setelah total 15 kegagalan terdistribusi lintas IP, batas global nomor tetap mengunci.
        for ($i = 6; $i <= 15; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "198.51.100.{$i}"])
                ->post(route('reservation.status.lookup'), [
                    'reservation_code' => 'NABE-20261201-BRUTE'.$i,
                    'phone' => '081288887777',
                ])
                ->assertRedirect(route('reservation.status'));
        }

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.200'])
            ->post(route('reservation.status.lookup'), [
                'reservation_code' => $reservation->reservation_code,
                'phone' => '081288887777',
            ])
            ->assertRedirect(route('reservation.status'))
            ->assertSessionHas('lookup_error', 'Terlalu banyak percobaan pencarian untuk nomor ini. Coba lagi dalam beberapa menit.');
    }

    public function test_command_expire_stale_pending_melindungi_rombongan_dan_menunggu_dp_serta_mengabari_pelanggan(): void
    {
        $branch = Branch::factory()->create();
        $pastSlot = CapacitySlot::factory()->create(['branch_id' => $branch->id, 'date' => today()->subDay()->toDateString()]);
        $futureSlot = CapacitySlot::factory()->create(['branch_id' => $branch->id, 'date' => today()->addDays(14)->toDateString()]);

        // 1) Jadwal lewat -> dibatalkan senyap tanpa email.
        $stalePast = Reservation::factory()->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $pastSlot->id,
            'reservation_date' => $pastSlot->date,
            'guest_count' => 3,
            'status' => ReservationStatus::Pending,
            'contact_email' => 'lewat@example.com',
        ]);

        // 2) Reguler bayar di outlet (non-prioritas, non-DP) > 24 jam di luar mode lonjakan -> dibatalkan + kirim kabar ke pelanggan.
        $staleRegular = Reservation::factory()->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $futureSlot->id,
            'reservation_date' => $futureSlot->date,
            'guest_count' => 3,
            'status' => ReservationStatus::Pending,
            'contact_name' => 'Tamu Reguler',
            'contact_email' => 'reguler@example.com',
            'created_at' => now()->subHours(25),
        ]);
        Payment::create([
            'reservation_id' => $staleRegular->id,
            'status' => PaymentStatus::NotRequired,
            'total_amount' => 0,
            'down_payment_amount' => 0,
            'paid_amount' => null,
        ]);

        // 3) Rombongan 12 tamu untuk 14 hari lagi (menunggu DP) > 24 jam -> TIDAK boleh dibatalkan diam-diam!
        $highPriorityDp = Reservation::factory()->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $futureSlot->id,
            'reservation_date' => $futureSlot->date,
            'guest_count' => 12,
            'status' => ReservationStatus::Pending,
            'contact_email' => 'rombongan@example.com',
            'created_at' => now()->subHours(25),
        ]);
        Payment::create([
            'reservation_id' => $highPriorityDp->id,
            'status' => PaymentStatus::AwaitingConfirmation,
            'total_amount' => 400000,
            'down_payment_amount' => 120000,
            'paid_amount' => null,
        ]);

        // 4) Pending yang sudah mencatat DP -> TIDAK boleh dibatalkan otomatis.
        $paidPending = Reservation::factory()->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $futureSlot->id,
            'reservation_date' => $futureSlot->date,
            'guest_count' => 4,
            'status' => ReservationStatus::Pending,
            'created_at' => now()->subHours(30),
        ]);
        Payment::create([
            'reservation_id' => $paidPending->id,
            'status' => PaymentStatus::DownPaymentReceived,
            'total_amount' => 100000,
            'down_payment_amount' => 50000,
            'paid_amount' => 50000,
        ]);

        $this->artisan('app:expire-stale-reservations')->assertExitCode(0);

        $this->assertSame(ReservationStatus::Canceled, $stalePast->fresh()->status);
        $this->assertSame(ReservationStatus::Canceled, $staleRegular->fresh()->status);
        $this->assertSame(ReservationStatus::Pending, $highPriorityDp->fresh()->status);
        $this->assertSame(ReservationStatus::Pending, $paidPending->fresh()->status);

        // Pelanggan jadwal mendatang yang dibatalkan dikabari, sementara jadwal lewat tetap senyap.
        Mail::assertSent(ReservationNotificationMail::class, fn (ReservationNotificationMail $m): bool => $m->hasTo('reguler@example.com'));
        Mail::assertNotSent(ReservationNotificationMail::class, fn (ReservationNotificationMail $m): bool => $m->hasTo('lewat@example.com'));

        // Teks tanda terima Pending selaras dengan aturan config (24 jam untuk reguler, 2 jam untuk prioritas/DP).
        $this->assertStringContainsString('24 jam', ReservationMessageTemplates::received($staleRegular));
        $this->assertStringNotContainsString('24 jam', ReservationMessageTemplates::received($highPriorityDp));
        $this->assertStringContainsString('2 jam', ReservationMessageTemplates::received($highPriorityDp));
    }

    public function test_expire_stale_pending_tetap_mengabari_pelanggan_jadwal_mendatang_saat_circuit_breaker_aktif_namun_menghormati_jatah_email(): void
    {
        $branch = Branch::factory()->create();
        $today = today()->toDateString();
        $soonStart = now()->addMinutes(90);
        $soonSlot = CapacitySlot::factory()->create([
            'branch_id' => $branch->id,
            'date' => $soonStart->toDateString(),
            'start_time' => $soonStart->format('H:i:s'),
            'end_time' => $soonStart->copy()->addHours(2)->format('H:i:s'),
        ]);

        // Aktifkan circuit breaker global & cabang.
        Cache::put('booking-circuit-breaker:global', 'Lonjakan uji', now()->addHour());

        $upcomingGroup = Reservation::factory()->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $soonSlot->id,
            'reservation_date' => $soonSlot->date,
            'guest_count' => 12,
            'status' => ReservationStatus::Pending,
            'contact_name' => 'Rombongan Sibuk',
            'contact_email' => 'rombongan-sibuk@example.com',
            'created_at' => now()->subDays(3),
        ]);
        Payment::create([
            'reservation_id' => $upcomingGroup->id,
            'status' => PaymentStatus::AwaitingConfirmation,
            'total_amount' => 300000,
            'down_payment_amount' => 100000,
            'paid_amount' => null,
        ]);

        // Walau circuit breaker aktif, pembatalan jadwal mendatang tetap mengabari pelanggan.
        $this->artisan('app:expire-stale-reservations')->assertExitCode(0);

        $this->assertSame(ReservationStatus::Canceled, $upcomingGroup->fresh()->status);
        Mail::assertSent(
            ReservationNotificationMail::class,
            fn (ReservationNotificationMail $m): bool => $m->hasTo('rombongan-sibuk@example.com'),
        );

        // Namun bila jatah email harian global sudah tercapai, auto-reject tertahan di budget (tidak memboroskan kuota).
        config()->set('services.email_budget.daily_soft_limit', 1);
        $secondGroup = Reservation::factory()->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $soonSlot->id,
            'reservation_date' => $soonSlot->date,
            'guest_count' => 12,
            'status' => ReservationStatus::Pending,
            'contact_name' => 'Rombongan Kedua',
            'contact_email' => 'rombongan-kedua@example.com',
            'created_at' => now()->subDays(3),
        ]);

        $this->artisan('app:expire-stale-reservations')->assertExitCode(0);

        $this->assertSame(ReservationStatus::Canceled, $secondGroup->fresh()->status);
        Mail::assertNotSent(
            ReservationNotificationMail::class,
            fn (ReservationNotificationMail $m): bool => $m->hasTo('rombongan-kedua@example.com'),
        );
        $this->assertDatabaseHas('notification_logs', [
            'reservation_id' => $secondGroup->id,
            'kind' => WhatsAppNotificationService::KIND_REJECTED,
            'status' => NotificationStatus::Failed->value,
        ]);
    }

    public function test_kirim_ulang_duplikat_tetap_mengembalikan_tiket_sama_dengan_dua_token_turnstile_berbeda(): void
    {
        $this->withCookie(config('session.cookie'), str_repeat('a', 40));
        [$branch, $date] = $this->branchWithSlots(1, quota: 40);

        config()->set('app.url', 'https://nabecoffe.app');
        config()->set('services.turnstile.enabled', true);
        config()->set('services.turnstile.site_key', 'site-key-uji');
        config()->set('services.turnstile.secret_key', 'secret-uji');

        Http::fake([
            'challenges.cloudflare.com/*' => Http::sequence()
                ->push(['success' => true, 'hostname' => 'nabecoffe.app', 'action' => 'reservation'], 200)
                ->push(['success' => true, 'hostname' => 'nabecoffe.app', 'action' => 'reservation'], 200),
        ]);

        $payload = $this->bookingPayload($branch, $date, '09:00', '081255551234', 'dobel@example.com');

        $this->post(route('reservation.store'), $payload + ['cf-turnstile-response' => 'token-pertama'])
            ->assertRedirect(route('reservation.create', ['step' => 6]))
            ->assertSessionHasNoErrors();

        $firstCode = session('reservation_ticket.code');

        // Kiriman kedua dengan token Turnstile BARU harus cocok sidik jarinya dan langsung mengembalikan tiket sama.
        $this->post(route('reservation.store'), $payload + ['cf-turnstile-response' => 'token-kedua'])
            ->assertRedirect(route('reservation.create', ['step' => 6]))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Reservation::count());
        $this->assertSame($firstCode, session('reservation_ticket.code'));
    }

    public function test_eskalasi_dan_email_cabang_diringkas_saat_circuit_breaker_aktif_serta_peringatan_per_cabang_dan_retry_bila_gateway_gagal(): void
    {
        config()->set('services.whatsapp.enabled', true);
        config()->set('services.whatsapp.admin_group_jid', '120363000000@g.us');

        $attempts = 0;
        $delivered = [];
        $flakyGateway = new class($attempts, $delivered) implements WhatsAppGateway
        {
            public function __construct(public int &$attempts, public array &$delivered) {}

            public function send(string $to, string $message): WhatsAppSendResult
            {
                $this->attempts++;
                if ($this->attempts === 1) {
                    return WhatsAppSendResult::failure('503 sementara');
                }

                $this->delivered[] = ['to' => $to, 'message' => $message];

                return WhatsAppSendResult::success('msg-'.$this->attempts);
            }
        };
        $this->app->instance(WhatsAppGateway::class, $flakyGateway);

        $branchA = Branch::factory()->create(['name' => 'Nabe Coffee Demangan', 'pic_email' => 'demangan@example.com']);
        $branchB = Branch::factory()->create(['name' => 'Nabe Coffee Soragan', 'pic_email' => 'soragan@example.com']);
        $date = today()->addDay()->toDateString();

        $slotA = CapacitySlot::create([
            'branch_id' => $branchA->id, 'date' => $date, 'start_time' => '09:00:00', 'end_time' => '11:00:00', 'max_quota' => 20, 'estimated_walk_in' => 0,
        ]);
        $slotB = CapacitySlot::create([
            'branch_id' => $branchB->id, 'date' => $date, 'start_time' => '09:00:00', 'end_time' => '11:00:00', 'max_quota' => 20, 'estimated_walk_in' => 0,
        ]);

        // Paksa circuit breaker cabang A aktif; percobaan kirim alert pertama gagal 503 -> kunci dilepas -> percobaan kedua berhasil!
        Cache::put("booking-circuit-breaker:branch:{$branchA->id}:{$date}", 'Lonjakan cabang A', now()->addHour());
        $resA = Reservation::factory()->create([
            'branch_id' => $branchA->id,
            'capacity_slot_id' => $slotA->id,
            'reservation_date' => $date,
            'guest_count' => 12,
            'status' => ReservationStatus::Pending,
            'created_at' => now()->subMinutes(20),
        ]);

        $breaker = app(BookingCircuitBreaker::class);
        $this->assertFalse($breaker->sendSummaryAlertIfNeeded($resA, 'Lonjakan cabang A', "branch:{$branchA->id}:{$date}"));
        $this->assertTrue($breaker->sendSummaryAlertIfNeeded($resA, 'Lonjakan cabang A', "branch:{$branchA->id}:{$date}"));

        // Cabang B ikut terpicu -> tetap mendapat peringatan sendiri yang menyebut Soragan!
        Cache::put("booking-circuit-breaker:branch:{$branchB->id}:{$date}", 'Lonjakan cabang B', now()->addHour());
        $resB = Reservation::factory()->create([
            'branch_id' => $branchB->id,
            'capacity_slot_id' => $slotB->id,
            'reservation_date' => $date,
            'guest_count' => 12,
            'status' => ReservationStatus::Pending,
            'created_at' => now()->subMinutes(20),
        ]);

        $this->assertTrue($breaker->sendSummaryAlertIfNeeded($resB, 'Lonjakan cabang B', "branch:{$branchB->id}:{$date}"));
        $this->assertCount(2, $delivered);
        $this->assertStringContainsString('Demangan', $delivered[0]['message']);
        $this->assertStringContainsString('Soragan', $delivered[1]['message']);

        // Eskalasi 15 menit selama circuit breaker aktif tidak mengirim spam WA dan menahan email berlebih.
        $this->artisan('app:escalate-unconfirmed-reservations')->assertExitCode(0);
        $this->assertCount(2, $delivered);
        // Maksimal 1 email internal per cabang per pemicu (tidak meledak bila ada banyak reservasi).
        $resA2 = Reservation::factory()->create([
            'branch_id' => $branchA->id,
            'capacity_slot_id' => $slotA->id,
            'reservation_date' => $date,
            'guest_count' => 12,
            'status' => ReservationStatus::Pending,
            'created_at' => now()->subMinutes(25),
        ]);
        $this->artisan('app:escalate-unconfirmed-reservations')->assertExitCode(0);
        $this->assertCount(2, $delivered);
        $this->assertCount(
            1,
            Mail::sent(ReservationNotificationMail::class, fn (ReservationNotificationMail $m): bool => $m->hasTo('demangan@example.com')),
        );
        $this->assertDatabaseHas('notification_logs', [
            'reservation_id' => $resA2->id,
            'channel' => 'email',
            'status' => NotificationStatus::Failed->value,
        ]);
    }

    public function test_expire_stale_pending_memeriksa_ulang_di_dalam_transaksi_agar_tidak_menimpa_konfirmasi_admin(): void
    {
        $branch = Branch::factory()->create();
        $slot = CapacitySlot::factory()->create(['branch_id' => $branch->id, 'date' => today()->subDay()->toDateString()]);

        $first = Reservation::factory()->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'reservation_date' => $slot->date,
            'status' => ReservationStatus::Pending,
        ]);
        $second = Reservation::factory()->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'reservation_date' => $slot->date,
            'status' => ReservationStatus::Pending,
        ]);

        // Simulasikan admin mengonfirmasi $second tepat saat $first sedang diproses dalam loop command.
        $hookActive = true;
        Reservation::updating(function (Reservation $model) use (&$hookActive, $first, $second): void {
            if ($hookActive && $model->id === $first->id) {
                $hookActive = false;
                Reservation::query()->whereKey($second->id)->update(['status' => ReservationStatus::Confirmed->value]);
            }
        });

        try {
            $this->artisan('app:expire-stale-reservations')->assertExitCode(0);
        } finally {
            $hookActive = false;
        }

        $this->assertSame(ReservationStatus::Canceled, $first->fresh()->status);
        $this->assertSame(ReservationStatus::Confirmed, $second->fresh()->status);
    }

    public function test_semua_kode_acak_baru_memuat_angka_dan_bot_wa_mengenali_kode_6_karakter_termasuk_tanpa_angka(): void
    {
        $date = today()->addDay()->toDateString();

        for ($i = 0; $i < 100; $i++) {
            $code = Reservation::generateCode($date);
            $this->assertMatchesRegularExpression(
                '/^NABE-\d{8}-(?=[A-HJ-NP-Z2-9]{6}$)(?=.*[2-9])(?=.*[A-HJ-NP-Z])[A-HJ-NP-Z2-9]{6}$/',
                $code,
            );
        }

        config()->set('services.whatsapp.enabled', true);
        config()->set('services.whatsapp.admin_group_jid', '120363000000@g.us');

        $branch = Branch::factory()->create();
        $slot = CapacitySlot::factory()->create(['branch_id' => $branch->id, 'date' => $date]);
        $lettersOnly = Reservation::factory()->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'reservation_date' => $date,
            'reservation_code' => 'NABE-'.today()->addDay()->format('Ymd').'-ABCDEF',
            'status' => ReservationStatus::Pending,
        ]);

        $handler = app(WhatsAppGroupCommandHandler::class);
        $reply = $handler->handle('120363000000@g.us', '/detail ABCDEF');

        $this->assertTrue($reply['handled']);
        $this->assertStringContainsString('DETAIL RESERVASI', (string) $reply['reply']);
        $this->assertStringContainsString($lettersOnly->reservation_code, (string) $reply['reply']);

        $help = $handler->handle('120363000000@g.us', '/bantuan');
        $this->assertStringContainsString('Akhiran kode:', (string) $help['reply']);
    }

    public function test_admin_bulk_cancel_menghormati_isolasi_cabang_dan_melindungi_yang_sudah_bayar(): void
    {
        $branchA = Branch::factory()->create();
        $branchB = Branch::factory()->create();
        $slotA = CapacitySlot::factory()->create(['branch_id' => $branchA->id, 'date' => today()->addDay()->toDateString()]);
        $slotB = CapacitySlot::factory()->create(['branch_id' => $branchB->id, 'date' => today()->addDay()->toDateString()]);

        $adminA = User::factory()->create([
            'role' => 'branch_admin',
            'branch_id' => $branchA->id,
            'two_factor_secret' => 'TESTSECRET123456',
            'two_factor_confirmed_at' => now(),
        ]);

        $pendingA = Reservation::factory()->create([
            'branch_id' => $branchA->id,
            'capacity_slot_id' => $slotA->id,
            'reservation_date' => $slotA->date,
            'status' => ReservationStatus::Pending,
        ]);
        $paidPendingA = Reservation::factory()->create([
            'branch_id' => $branchA->id,
            'capacity_slot_id' => $slotA->id,
            'reservation_date' => $slotA->date,
            'status' => ReservationStatus::Pending,
        ]);
        Payment::create([
            'reservation_id' => $paidPendingA->id,
            'status' => PaymentStatus::DownPaymentReceived,
            'total_amount' => 100000,
            'down_payment_amount' => 50000,
            'paid_amount' => 50000,
        ]);
        $pendingB = Reservation::factory()->create([
            'branch_id' => $branchB->id,
            'capacity_slot_id' => $slotB->id,
            'reservation_date' => $slotB->date,
            'status' => ReservationStatus::Pending,
        ]);

        // Admin cabang A membersihkan lonjakan 60 menit (walau kirim branch_id cabang B) -> hanya cabang A tanpa bayar yang dibatalkan.
        $this->actingAs($adminA)
            ->withSession(['two_factor.passed' => true])
            ->post(route('admin.reservations.bulk-cancel'), [
                'mode' => 'recent_pending',
                'since_minutes' => 60,
                'branch_id' => $branchB->id,
                'reason' => 'Pembersihan serangan spam',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(ReservationStatus::Canceled, $pendingA->fresh()->status);
        $this->assertSame(ReservationStatus::Pending, $paidPendingA->fresh()->status);
        $this->assertSame(ReservationStatus::Pending, $pendingB->fresh()->status);
        Mail::assertNothingSent();

        // Mode selected: Admin cabang A mencoba menyertakan ID milik cabang B -> cabang B tidak tersentuh.
        $this->actingAs($adminA)
            ->withSession(['two_factor.passed' => true])
            ->post(route('admin.reservations.bulk-cancel'), [
                'mode' => 'selected',
                'ids' => [$pendingB->id],
                'reason' => 'Coba lintas cabang',
            ])
            ->assertRedirect()
            ->assertSessionHas('warning');

        $this->assertSame(ReservationStatus::Pending, $pendingB->fresh()->status);
    }

    public function test_reservation_picker_mendukung_akhiran_kode_acak_baru_maupun_numerik_lama(): void
    {
        $branch = Branch::factory()->create();
        $slot = CapacitySlot::factory()->create(['branch_id' => $branch->id, 'date' => today()->addDay()->toDateString()]);

        $legacy = Reservation::factory()->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'reservation_date' => $slot->date,
            'reservation_code' => 'NABE-'.today()->addDay()->format('Ymd').'-0009',
            'status' => ReservationStatus::Pending,
        ]);

        $modern = Reservation::factory()->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'reservation_date' => $slot->date,
            'reservation_code' => null,
            'status' => ReservationStatus::Pending,
        ]);

        $picker = app(ReservationPicker::class);
        $suffix = substr($modern->reservation_code, -6);

        $this->assertSame($legacy->id, $picker->byCodeEnding('0009')->sole()->id);
        $this->assertSame($modern->id, $picker->byCodeEnding($suffix)->sole()->id);
    }

    /**
     * @return array{0: Branch, 1: string}
     */
    private function branchWithSlots(int $count = 1, int $quota = 40): array
    {
        $branch = Branch::factory()->create(['pic_email' => 'pic@example.com']);
        $date = today()->addDay()->toDateString();
        $times = [
            ['09:00:00', '11:00:00'],
            ['12:00:00', '14:00:00'],
            ['15:00:00', '17:00:00'],
        ];

        for ($i = 0; $i < $count; $i++) {
            CapacitySlot::create([
                'branch_id' => $branch->id,
                'date' => $date,
                'start_time' => $times[$i][0],
                'end_time' => $times[$i][1],
                'max_quota' => $quota,
                'estimated_walk_in' => 0,
            ]);
        }

        return [$branch, $date];
    }

    /**
     * @return array<string, mixed>
     */
    private function bookingPayload(
        Branch $branch,
        string $date,
        string $time = '09:00',
        string $phone = '081234567890',
        string $email = 'tamu@example.com',
        int $guests = 2,
    ): array {
        return [
            'branch_id' => $branch->id,
            'reservation_date' => $date,
            'reservation_time' => $time,
            'guests' => $guests,
            'preorder_pathway' => 'outlet',
            'customer_name' => 'Tamu Uji',
            'customer_phone' => $phone,
            'customer_email' => $email,
            'payment_scheme' => 'outlet',
        ];
    }
}
