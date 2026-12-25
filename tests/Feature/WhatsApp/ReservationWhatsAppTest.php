<?php

namespace Tests\Feature\WhatsApp;

use App\Enums\NotificationStatus;
use App\Enums\ReservationStatus;
use App\Jobs\SendReservationEticket;
use App\Jobs\SendReservationReminder;
use App\Mail\ReservationNotificationMail;
use App\Models\Customer;
use App\Models\NotificationLog;
use App\Models\Reservation;
use App\Models\User;
use App\Services\WhatsApp\FakeWhatsAppGateway;
use App\Services\WhatsApp\HttpWhatsAppGateway;
use App\Services\WhatsApp\ReservationMessageTemplates;
use App\Services\WhatsApp\WaMeLink;
use App\Services\WhatsApp\WhatsAppGateway;
use App\Services\WhatsApp\WhatsAppGatewayException;
use App\Services\WhatsApp\WhatsAppNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

class ReservationWhatsAppTest extends TestCase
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

    /** Pasang gateway palsu yang aktif untuk memastikan WA bot tidak pernah mengirim ke pelanggan. */
    private function useFakeGateway(bool $fail = false): FakeWhatsAppGateway
    {
        $fake = new FakeWhatsAppGateway($fail);
        $this->app->instance(WhatsAppGateway::class, $fake);
        config(['services.whatsapp.enabled' => true]);

        return $fake;
    }

    /** Buat reservasi untuk pelanggan dengan nama/telepon/email tertentu. */
    private function reservationFor(
        string $name,
        string $phone,
        ReservationStatus $status,
        array $overrides = [],
        ?string $email = 'tamu@example.com',
    ): Reservation {
        $customer = Customer::factory()->create([
            'name' => $name,
            'phone' => $phone,
            'email' => $email,
        ]);

        return Reservation::factory()->forStatus($status)->create(array_merge(
            ['customer_id' => $customer->id],
            $overrides,
        ));
    }

    public function test_accept_mengirim_etiket_lewat_email_tanpa_mengirim_wa_ke_pelanggan(): void
    {
        Mail::fake();
        $fake = $this->useFakeGateway();
        $reservation = $this->reservationFor('Tamu', '081234567890', ReservationStatus::Pending, email: 'pembeli@example.com');

        $this->actingAs($this->owner())
            ->post(route('admin.reservations.accept', $reservation))
            ->assertRedirect();

        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id,
            'status' => ReservationStatus::Confirmed->value,
        ]);

        $this->assertDatabaseHas('notification_logs', [
            'reservation_id' => $reservation->id,
            'kind' => 'eticket',
            'recipient' => 'pembeli@example.com',
            'channel' => 'email',
            'status' => NotificationStatus::Sent->value,
            'attempts' => 1,
        ]);

        $log = NotificationLog::where('reservation_id', $reservation->id)
            ->where('kind', 'eticket')
            ->sole();

        $this->assertNotNull($log->sent_at);
        $this->assertStringContainsString('NABE-', (string) $log->message);
        $this->assertStringContainsString($reservation->branch->name, (string) $log->message);

        // Email terkirim ke pembeli, dan bot WA tidak mengirim apa pun ke nomor pembeli.
        Mail::assertSent(
            ReservationNotificationMail::class,
            fn (ReservationNotificationMail $mail): bool => $mail->hasTo('pembeli@example.com')
                && str_contains($mail->messageBody, $reservation->reservation_code)
        );
        $this->assertCount(0, $fake->sent);
        $this->assertDatabaseMissing('notification_logs', ['reservation_id' => $reservation->id, 'channel' => 'whatsapp']);
    }

    public function test_etiket_tidak_terkirim_dua_kali(): void
    {
        Mail::fake();
        $reservation = Reservation::factory()->forStatus(ReservationStatus::Pending)->create();

        $this->actingAs($this->owner())
            ->post(route('admin.reservations.accept', $reservation))
            ->assertRedirect();

        // Job yang sama dijalankan lagi: log yang sudah terkirim tidak diulang.
        SendReservationEticket::dispatch($reservation->id);

        $customerEmails = Mail::sent(
            ReservationNotificationMail::class,
            fn (ReservationNotificationMail $mail): bool => $mail->hasTo($reservation->contactEmail())
        );
        $this->assertCount(1, $customerEmails);
        $this->assertSame(1, NotificationLog::where('reservation_id', $reservation->id)
            ->where('kind', 'eticket')->count());
    }

    public function test_pengingat_h1_terkirim_lewat_email_untuk_reservasi_besok(): void
    {
        Mail::fake();
        $fake = $this->useFakeGateway();
        $reservation = $this->reservationFor('Tamu Besok', '081234567890', ReservationStatus::Confirmed, [
            'reservation_date' => today()->addDay()->format('Y-m-d'),
        ], email: 'besok@example.com');

        $this->artisan('app:send-h1-reminders')->assertSuccessful();

        $this->assertDatabaseHas('notification_logs', [
            'reservation_id' => $reservation->id,
            'kind' => 'reminder',
            'channel' => 'email',
            'recipient' => 'besok@example.com',
            'status' => NotificationStatus::Sent->value,
        ]);

        Mail::assertSent(
            ReservationNotificationMail::class,
            fn (ReservationNotificationMail $mail): bool => $mail->hasTo('besok@example.com')
                && str_contains($mail->messageBody, 'BESOK')
                && str_contains($mail->messageBody, 'NABE-')
        );
        $this->assertCount(0, $fake->sent);
    }

    public function test_pengingat_h1_tidak_terkirim_untuk_reservasi_batal(): void
    {
        Mail::fake();
        Reservation::factory()->forStatus(ReservationStatus::Canceled)->create([
            'reservation_date' => today()->addDay()->format('Y-m-d'),
        ]);

        $this->artisan('app:send-h1-reminders')->assertSuccessful();

        $this->assertSame(0, NotificationLog::count());
        Mail::assertNothingSent();
    }

    public function test_pengingat_h1_tidak_duplikat(): void
    {
        Mail::fake();
        $reservation = Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create([
            'reservation_date' => today()->addDay()->format('Y-m-d'),
        ]);

        $this->artisan('app:send-h1-reminders')->assertSuccessful();
        $this->artisan('app:send-h1-reminders')->assertSuccessful();

        $this->assertSame(1, NotificationLog::where('reservation_id', $reservation->id)
            ->where('kind', 'reminder')->count());
        Mail::assertSent(ReservationNotificationMail::class, 1);
    }

    public function test_command_hanya_menargetkan_reservasi_besok(): void
    {
        Mail::fake();

        Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create([
            'reservation_date' => today()->format('Y-m-d'),
        ]);
        Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create([
            'reservation_date' => today()->addDays(2)->format('Y-m-d'),
        ]);

        $this->artisan('app:send-h1-reminders')->assertSuccessful();

        $this->assertSame(0, NotificationLog::count());
        Mail::assertNothingSent();
    }

    public function test_rombongan_besar_didahulukan_dalam_pengingat(): void
    {
        Mail::fake();
        $tomorrow = today()->addDay()->format('Y-m-d');

        Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create([
            'reservation_date' => $tomorrow,
            'guest_count' => 2,
            'customer_id' => Customer::factory()->create(['name' => 'Tamu Biasa', 'email' => 'biasa@example.com'])->id,
        ]);
        Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create([
            'reservation_date' => $tomorrow,
            'guest_count' => 12,
            'customer_id' => Customer::factory()->create(['name' => 'Tamu Rombongan', 'email' => 'rombongan@example.com'])->id,
        ]);

        $this->artisan('app:send-h1-reminders')->assertSuccessful();

        $logs = NotificationLog::where('kind', 'reminder')->orderBy('id')->get();
        $this->assertCount(2, $logs);
        $this->assertStringContainsString('Tamu Rombongan', (string) $logs[0]->message);
    }

    public function test_smtp_gagal_reservasi_tetap_confirmed_dan_fallback_wame_tercatat(): void
    {
        Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP tidak tersedia.'));
        $reservation = $this->reservationFor('Tamu', '081234567890', ReservationStatus::Pending);

        // Proses utama (konfirmasi) harus tetap berhasil meski SMTP gagal.
        $this->actingAs($this->owner())
            ->post(route('admin.reservations.accept', $reservation))
            ->assertRedirect();

        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id,
            'status' => ReservationStatus::Confirmed->value,
        ]);

        $log = NotificationLog::where('reservation_id', $reservation->id)
            ->where('kind', 'eticket')
            ->where('channel', 'email')
            ->firstOrFail();

        $this->assertSame(NotificationStatus::Failed, $log->status);
        $this->assertSame(1, $log->attempts);
        $this->assertStringContainsString('SMTP tidak tersedia', $log->last_error ?? '');
        $this->assertStringStartsWith('https://wa.me/6281234567890', $log->fallback_url ?? '');
    }

    public function test_service_mencoba_tiga_kali_lalu_menyatakan_gagal(): void
    {
        Mail::shouldReceive('to')->times(3)->andThrow(new RuntimeException('SMTP gagal sementara.'));
        $reservation = $this->reservationFor('Tamu', '081234567890', ReservationStatus::Confirmed);

        $service = app(WhatsAppNotificationService::class);

        // Percobaan 1–2: masih antre; percobaan 3: gagal final + fallback wa.me.
        $service->sendEticket($reservation);
        $log = $service->sendEticket($reservation);
        $this->assertSame(NotificationStatus::Queued, $log->status);
        $this->assertSame(2, $log->attempts);

        $log = $service->sendEticket($reservation);
        $this->assertSame(NotificationStatus::Failed, $log->status);
        $this->assertSame(3, $log->attempts);
        $this->assertNotNull($log->last_error);
        $this->assertStringStartsWith('https://wa.me/6281234567890', $log->fallback_url ?? '');

        // Percobaan ke-4 tidak mengirim lagi.
        $service->sendEticket($reservation);
    }

    public function test_email_pelanggan_kosong_accept_tetap_berhasil_dan_fallback_tercatat(): void
    {
        Mail::fake();
        $reservation = $this->reservationFor('Tamu', '081234567890', ReservationStatus::Pending, email: null);

        $this->actingAs($this->owner())
            ->post(route('admin.reservations.accept', $reservation))
            ->assertRedirect();

        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id,
            'status' => ReservationStatus::Confirmed->value,
        ]);

        $log = NotificationLog::where('reservation_id', $reservation->id)
            ->where('kind', 'eticket')
            ->where('channel', 'email')
            ->firstOrFail();

        $this->assertSame(NotificationStatus::Failed, $log->status);
        $this->assertStringContainsString('Email pelanggan', $log->last_error ?? '');
        $this->assertStringStartsWith('https://wa.me/6281234567890', $log->fallback_url ?? '');
        Mail::assertNotSent(
            ReservationNotificationMail::class,
            fn (ReservationNotificationMail $mail): bool => str_contains($mail->mailSubject, 'E-Tiket')
        );
    }

    public function test_job_melewati_reservasi_yang_dibatalkan(): void
    {
        Mail::fake();
        $reservation = Reservation::factory()->forStatus(ReservationStatus::Canceled)->create();

        SendReservationReminder::dispatch($reservation->id);

        Mail::assertNothingSent();
        $this->assertSame(0, NotificationLog::count());
    }

    public function test_template_etiket_berisi_kode_dan_detail(): void
    {
        $reservation = Reservation::factory()->create([
            'customer_id' => Customer::factory()->create(['name' => 'Tamu Contoh'])->id,
            'guest_count' => 4,
        ]);

        $message = ReservationMessageTemplates::eticket($reservation);

        // Kode diambil dari kolom reservation_code, bukan dibuat dari id.
        $this->assertStringContainsString($reservation->reservation_code, $message);
        $this->assertStringNotContainsString('NABE-'.str_pad((string) $reservation->id, 6, '0', STR_PAD_LEFT), $message);
        $this->assertStringContainsString('Tamu Contoh', $message);
        $this->assertStringContainsString($reservation->branch->name, $message);
        $this->assertStringContainsString('4 orang', $message);
        $this->assertStringContainsString('15 menit', $message);
        $this->assertStringContainsString($reservation->reservation_date->translatedFormat('d F Y'), $message);
    }

    public function test_http_gateway_mengirim_header_secret_dan_menolak_401(): void
    {
        config([
            'services.whatsapp.enabled' => true,
            'services.whatsapp.fake' => false,
            'services.whatsapp.secret' => 'dummy-test-secret',
            'services.whatsapp.gateway_url' => 'http://127.0.0.1:3001',
        ]);

        Http::fake([
            'http://127.0.0.1:3001/send' => Http::sequence()
                ->push(['ok' => true, 'messageId' => 'msg-9'], 200)
                ->push(['ok' => false, 'error' => 'unauthorized'], 401),
        ]);

        $gateway = new HttpWhatsAppGateway;
        $ok = $gateway->send('6281234567890', 'Halo grup admin');

        $this->assertTrue($ok->ok);
        $this->assertSame('msg-9', $ok->messageId);
        Http::assertSent(fn ($request) => $request->header('X-WhatsApp-Secret') === ['dummy-test-secret']
            && $request->url() === 'http://127.0.0.1:3001/send');

        $this->expectException(WhatsAppGatewayException::class);
        $gateway->send('6281234567890', 'Harus gagal 401');
    }

    public function test_etiket_dikirim_ulang_setelah_reschedule_dan_last_error_direset_saat_retry_sukses(): void
    {
        Mail::fake();
        $reservation = $this->reservationFor('Tamu Reschedule', '081234567890', ReservationStatus::Confirmed, [
            'reservation_date' => today()->addDay()->format('Y-m-d'),
        ], email: 'reschedule@example.com');

        $service = app(WhatsAppNotificationService::class);

        // E-tiket pertama terkirim dan menyertakan akhiran WIB.
        $firstLog = $service->sendEticket($reservation);
        $this->assertSame(NotificationStatus::Sent, $firstLog->status);
        $this->assertStringContainsString('WIB', (string) $firstLog->message);

        // Jadwal berubah -> pesan e-tiket berbeda -> e-tiket baru dikirim.
        $reservation->update(['reservation_date' => today()->addDays(2)->format('Y-m-d')]);
        $secondLog = $service->sendEticket($reservation->fresh());
        $this->assertNotSame($firstLog->id, $secondLog->id);
        $this->assertSame(NotificationStatus::Sent, $secondLog->status);
        Mail::assertSent(ReservationNotificationMail::class, 2);

        // Retry sukses mereset last_error menjadi null.
        $mailFake = Mail::getFacadeRoot();
        Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('SMTP sementara putus.'));
        $retryRes = $this->reservationFor('Tamu Retry', '081234567891', ReservationStatus::Confirmed, email: 'retry@example.com');
        $retryLog = $service->sendEticket($retryRes);
        $this->assertNotNull($retryLog->last_error);

        Mail::swap($mailFake);
        $succeededLog = $service->sendEticket($retryRes);
        $this->assertSame(NotificationStatus::Sent, $succeededLog->status);
        $this->assertNull($succeededLog->last_error);
        $this->assertNull($succeededLog->fallback_url);
        Mail::assertSent(
            ReservationNotificationMail::class,
            fn (ReservationNotificationMail $mail): bool => $mail->hasTo('retry@example.com')
        );
    }

    public function test_wame_link_memakai_rawurlencode_dan_h1_mengecualikan_status_queued(): void
    {
        $url = WaMeLink::url('081234567890', 'Halo Nabe Coffee');
        $this->assertStringContainsString('Halo%20Nabe%20Coffee', $url);
        $this->assertStringNotContainsString('Halo+Nabe', $url);

        Mail::fake();
        $reservation = Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create([
            'reservation_date' => today()->addDay()->format('Y-m-d'),
        ]);

        NotificationLog::create([
            'reservation_id' => $reservation->id,
            'kind' => WhatsAppNotificationService::KIND_REMINDER,
            'recipient' => $reservation->contactEmail(),
            'channel' => 'email',
            'status' => NotificationStatus::Queued,
            'message' => 'queued',
        ]);

        $this->artisan('app:send-h1-reminders')->assertSuccessful();
        Mail::assertNothingSent();
    }

    public function test_pengingat_h1_memprioritaskan_skor_noshow_tertinggi(): void
    {
        Mail::fake();
        $fake = $this->useFakeGateway();
        $tomorrow = today()->addDay()->format('Y-m-d');

        $lowRisk = Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create([
            'reservation_date' => $tomorrow,
            'guest_count' => 12,
            'customer_id' => Customer::factory()->create(['name' => 'Rombongan Risiko Rendah', 'email' => 'rendah@example.com'])->id,
        ]);
        $highRisk = Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create([
            'reservation_date' => $tomorrow,
            'guest_count' => 3,
            'customer_id' => Customer::factory()->create(['name' => 'Tamu Risiko Tinggi', 'email' => 'tinggi@example.com'])->id,
        ]);

        config(['services.ai.url' => 'http://127.0.0.1:5000']);
        Http::fake([
            'http://127.0.0.1:5000/no-show-score' => function ($request) {
                $guests = (int) ($request->data()['features']['guest_count'] ?? 0);

                return Http::response([
                    'score' => $guests === 3 ? 0.85 : 0.15,
                    'risk_label' => $guests === 3 ? 'tinggi' : 'rendah',
                    'model' => 'prior',
                    'trained_rows' => 0,
                ], 200);
            },
        ]);

        $this->artisan('app:send-h1-reminders')->assertSuccessful();

        $logs = NotificationLog::where('kind', WhatsAppNotificationService::KIND_REMINDER)
            ->where('channel', 'email')
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $logs);
        $this->assertStringContainsString('Tamu Risiko Tinggi', (string) $logs[0]->message);
        $this->assertStringContainsString('Rombongan Risiko Rendah', (string) $logs[1]->message);
        $this->assertNotSame($lowRisk->id, $highRisk->id);
        $this->assertCount(0, $fake->sent);
    }
}
