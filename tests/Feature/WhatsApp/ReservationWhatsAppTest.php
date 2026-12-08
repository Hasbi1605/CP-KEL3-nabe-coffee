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
use App\Services\WhatsApp\WhatsAppNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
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

    /** Pasang gateway palsu yang aktif supaya tidak ada pesan sungguhan. */
    private function useFakeGateway(bool $fail = false): FakeWhatsAppGateway
    {
        $fake = new FakeWhatsAppGateway($fail);
        $this->app->instance(WhatsAppGateway::class, $fake);
        config(['services.whatsapp.enabled' => true]);

        return $fake;
    }

    /** Buat reservasi untuk pelanggan dengan nama/telepon tertentu. */
    private function reservationFor(string $name, string $phone, ReservationStatus $status, array $overrides = []): Reservation
    {
        $customer = Customer::factory()->create(['name' => $name, 'phone' => $phone]);

        return Reservation::factory()->forStatus($status)->create(array_merge(
            ['customer_id' => $customer->id],
            $overrides,
        ));
    }

    public function test_accept_mengirim_etiket_dan_mencatat_log(): void
    {
        $fake = $this->useFakeGateway();
        $reservation = $this->reservationFor('Tamu', '081234567890', ReservationStatus::Pending);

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
            'recipient' => '6281234567890',
            'channel' => 'whatsapp',
            'status' => NotificationStatus::Sent->value,
            'attempts' => 1,
        ]);

        $this->assertNotNull(
            NotificationLog::where('reservation_id', $reservation->id)->first()->sent_at
        );

        $this->assertCount(1, $fake->sent);
        $this->assertSame('6281234567890', $fake->sent[0]['to']);
        $this->assertStringContainsString('NABE-', $fake->sent[0]['message']);
        $this->assertStringContainsString($reservation->branch->name, $fake->sent[0]['message']);
    }

    public function test_etiket_tidak_terkirim_dua_kali(): void
    {
        $fake = $this->useFakeGateway();
        $reservation = Reservation::factory()->forStatus(ReservationStatus::Pending)->create();

        $this->actingAs($this->owner())
            ->post(route('admin.reservations.accept', $reservation))
            ->assertRedirect();

        // Job yang sama dijalankan lagi: log yang sudah terkirim tidak diulang.
        SendReservationEticket::dispatch($reservation->id);

        $this->assertCount(1, $fake->sent);
        $this->assertSame(1, NotificationLog::where('reservation_id', $reservation->id)
            ->where('kind', 'eticket')->count());
    }

    public function test_pengingat_h1_terkirim_untuk_reservasi_besok(): void
    {
        $fake = $this->useFakeGateway();
        $reservation = Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create([
            'reservation_date' => today()->addDay()->format('Y-m-d'),
        ]);

        $this->artisan('app:send-h1-reminders')->assertSuccessful();

        $this->assertDatabaseHas('notification_logs', [
            'reservation_id' => $reservation->id,
            'kind' => 'reminder',
            'status' => NotificationStatus::Sent->value,
        ]);

        $this->assertCount(1, $fake->sent);
        $this->assertStringContainsString('BESOK', $fake->sent[0]['message']);
        $this->assertStringContainsString('NABE-', $fake->sent[0]['message']);
    }

    public function test_pengingat_h1_tidak_terkirim_untuk_reservasi_batal(): void
    {
        $fake = $this->useFakeGateway();
        Reservation::factory()->forStatus(ReservationStatus::Canceled)->create([
            'reservation_date' => today()->addDay()->format('Y-m-d'),
        ]);

        $this->artisan('app:send-h1-reminders')->assertSuccessful();

        $this->assertSame(0, NotificationLog::count());
        $this->assertCount(0, $fake->sent);
    }

    public function test_pengingat_h1_tidak_duplikat(): void
    {
        $fake = $this->useFakeGateway();
        $reservation = Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create([
            'reservation_date' => today()->addDay()->format('Y-m-d'),
        ]);

        $this->artisan('app:send-h1-reminders')->assertSuccessful();
        $this->artisan('app:send-h1-reminders')->assertSuccessful();

        $this->assertSame(1, NotificationLog::where('reservation_id', $reservation->id)
            ->where('kind', 'reminder')->count());
        $this->assertCount(1, $fake->sent);
    }

    public function test_command_hanya_menargetkan_reservasi_besok(): void
    {
        $fake = $this->useFakeGateway();

        Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create([
            'reservation_date' => today()->format('Y-m-d'),
        ]);
        Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create([
            'reservation_date' => today()->addDays(2)->format('Y-m-d'),
        ]);

        $this->artisan('app:send-h1-reminders')->assertSuccessful();

        $this->assertSame(0, NotificationLog::count());
        $this->assertCount(0, $fake->sent);
    }

    public function test_rombongan_besar_didahulukan_dalam_pengingat(): void
    {
        $fake = $this->useFakeGateway();
        $tomorrow = today()->addDay()->format('Y-m-d');

        Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create([
            'reservation_date' => $tomorrow,
            'guest_count' => 2,
            'customer_id' => Customer::factory()->create(['name' => 'Tamu Biasa'])->id,
        ]);
        Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create([
            'reservation_date' => $tomorrow,
            'guest_count' => 12,
            'customer_id' => Customer::factory()->create(['name' => 'Tamu Rombongan'])->id,
        ]);

        $this->artisan('app:send-h1-reminders')->assertSuccessful();

        $this->assertCount(2, $fake->sent);
        $this->assertStringContainsString('Tamu Rombongan', $fake->sent[0]['message']);
    }

    public function test_gateway_gagal_reservasi_tetap_confirmed_dan_fallback_tercatat(): void
    {
        $fake = $this->useFakeGateway(fail: true);
        $reservation = $this->reservationFor('Tamu', '081234567890', ReservationStatus::Pending);

        // Proses utama (konfirmasi) harus tetap berhasil meski gateway mati.
        // Driver sync tidak mengulang job: kegagalan pertama langsung
        // difinalisasi oleh failed() — di queue database, job diulang
        // sampai $tries dengan backoff sebelum difinalisasi.
        $this->actingAs($this->owner())
            ->post(route('admin.reservations.accept', $reservation))
            ->assertRedirect();

        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id,
            'status' => ReservationStatus::Confirmed->value,
        ]);

        $log = NotificationLog::where('reservation_id', $reservation->id)
            ->where('kind', 'eticket')->firstOrFail();

        $this->assertSame(NotificationStatus::Failed, $log->status);
        $this->assertSame(1, $log->attempts);
        $this->assertNotNull($log->last_error);
        $this->assertStringStartsWith('https://wa.me/6281234567890', $log->fallback_url ?? '');
        $this->assertSame(1, $fake->attempts);
        $this->assertCount(0, $fake->sent);
    }

    public function test_service_mencoba_tiga_kali_lalu_menyatakan_gagal(): void
    {
        $fake = $this->useFakeGateway(fail: true);
        $reservation = $this->reservationFor('Tamu', '081234567890', ReservationStatus::Confirmed);

        $service = app(WhatsAppNotificationService::class);

        // Percobaan 1–2: masih antre; percobaan 3: gagal final + fallback.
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
        $this->assertSame(3, $fake->attempts);
    }

    public function test_gateway_tidak_aktif_accept_tetap_berhasil_dan_fallback_tercatat(): void
    {
        config(['services.whatsapp.enabled' => false]);

        $reservation = $this->reservationFor('Tamu', '081234567890', ReservationStatus::Pending);

        $this->actingAs($this->owner())
            ->post(route('admin.reservations.accept', $reservation))
            ->assertRedirect();

        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id,
            'status' => ReservationStatus::Confirmed->value,
        ]);

        $log = NotificationLog::where('reservation_id', $reservation->id)
            ->where('kind', 'eticket')->firstOrFail();

        $this->assertSame(NotificationStatus::Failed, $log->status);
        $this->assertStringContainsString('tidak aktif', $log->last_error ?? '');
        $this->assertStringStartsWith('https://wa.me/6281234567890', $log->fallback_url ?? '');
    }

    public function test_nomor_dinormalisasi_sebelum_kirim(): void
    {
        $fake = $this->useFakeGateway();
        $reservation = $this->reservationFor('Tamu', '0812-3456-7890', ReservationStatus::Pending);

        $this->actingAs($this->owner())
            ->post(route('admin.reservations.accept', $reservation))
            ->assertRedirect();

        $this->assertDatabaseHas('notification_logs', [
            'reservation_id' => $reservation->id,
            'recipient' => '6281234567890',
        ]);
        $this->assertSame('6281234567890', $fake->sent[0]['to']);
    }

    public function test_job_melewati_reservasi_yang_dibatalkan(): void
    {
        $fake = $this->useFakeGateway();
        $reservation = Reservation::factory()->forStatus(ReservationStatus::Canceled)->create();

        SendReservationReminder::dispatch($reservation->id);

        $this->assertCount(0, $fake->sent);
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

    /** Gateway HTTP memakai gateway sungguhan (Http::fake), bukan palsu. */
    private function useHttpGateway(): void
    {
        config([
            'services.whatsapp.enabled' => true,
            'services.whatsapp.fake' => false,
            'services.whatsapp.secret' => 'dummy-test-secret',
            'services.whatsapp.gateway_url' => 'http://127.0.0.1:3001',
        ]);
        $this->app->instance(WhatsAppGateway::class, new HttpWhatsAppGateway);
    }

    public function test_http_gateway_mengirim_header_secret(): void
    {
        $this->useHttpGateway();

        Http::fake([
            'http://127.0.0.1:3001/send' => Http::response(['ok' => true, 'messageId' => 'msg-9'], 200),
        ]);

        $reservation = $this->reservationFor('Tamu', '081234567890', ReservationStatus::Confirmed);

        $log = app(WhatsAppNotificationService::class)->sendEticket($reservation);

        $this->assertSame(NotificationStatus::Sent, $log->status);
        Http::assertSent(fn ($request) => $request->header('X-WhatsApp-Secret') === ['dummy-test-secret']
            && $request->url() === 'http://127.0.0.1:3001/send');
    }

    public function test_gateway_menolak_401_etiket_gagal_dan_fallback_tercatat(): void
    {
        $this->useHttpGateway();

        Http::fake([
            'http://127.0.0.1:3001/send' => Http::response(['ok' => false, 'error' => 'unauthorized'], 401),
        ]);

        $reservation = $this->reservationFor('Tamu', '081234567890', ReservationStatus::Confirmed);

        $service = app(WhatsAppNotificationService::class);

        // Percobaan 1–2: masih antre; percobaan 3: gagal final + fallback.
        $service->sendEticket($reservation);
        $log = $service->sendEticket($reservation);
        $this->assertSame(NotificationStatus::Queued, $log->status);
        $this->assertSame(2, $log->attempts);

        $log = $service->sendEticket($reservation);
        $this->assertSame(NotificationStatus::Failed, $log->status);
        $this->assertSame(3, $log->attempts);
        $this->assertStringContainsString('unauthorized', $log->last_error ?? '');
        $this->assertStringStartsWith('https://wa.me/6281234567890', $log->fallback_url ?? '');

        Http::assertSentCount(3);
    }

    public function test_etiket_dikirim_ulang_setelah_reschedule_dan_last_error_direset_saat_retry_sukses(): void
    {
        $fake = $this->useFakeGateway();
        $reservation = $this->reservationFor('Tamu Reschedule', '081234567890', ReservationStatus::Confirmed, [
            'reservation_date' => today()->addDay()->format('Y-m-d'),
        ]);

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
        $this->assertCount(2, $fake->sent);

        // Retry sukses mereset last_error menjadi null.
        $failingFake = $this->useFakeGateway(fail: true);
        $retryRes = $this->reservationFor('Tamu Retry', '081234567891', ReservationStatus::Confirmed);
        $retryLog = app(WhatsAppNotificationService::class)->sendEticket($retryRes);
        $this->assertNotNull($retryLog->last_error);

        $this->useFakeGateway(fail: false);
        $succeededLog = app(WhatsAppNotificationService::class)->sendEticket($retryRes);
        $this->assertSame(NotificationStatus::Sent, $succeededLog->status);
        $this->assertNull($succeededLog->last_error);
        $this->assertNull($succeededLog->fallback_url);
        $this->assertSame(1, $failingFake->attempts);
    }

    public function test_wame_link_memakai_rawurlencode_dan_h1_mengecualikan_status_queued(): void
    {
        $url = WaMeLink::url('081234567890', 'Halo Nabe Coffee');
        $this->assertStringContainsString('Halo%20Nabe%20Coffee', $url);
        $this->assertStringNotContainsString('Halo+Nabe', $url);

        $fake = $this->useFakeGateway();
        $reservation = Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create([
            'reservation_date' => today()->addDay()->format('Y-m-d'),
        ]);

        NotificationLog::create([
            'reservation_id' => $reservation->id,
            'kind' => WhatsAppNotificationService::KIND_REMINDER,
            'recipient' => '6281234567890',
            'channel' => 'whatsapp',
            'status' => NotificationStatus::Queued,
            'message' => 'queued',
        ]);

        $this->artisan('app:send-h1-reminders')->assertSuccessful();
        $this->assertCount(0, $fake->sent);
    }

    public function test_pengingat_h1_memprioritaskan_skor_noshow_tertinggi_dan_fallback_email_saat_wa_gagal(): void
    {
        $fake = $this->useFakeGateway();
        $tomorrow = today()->addDay()->format('Y-m-d');

        $lowRisk = Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create([
            'reservation_date' => $tomorrow,
            'guest_count' => 12,
            'customer_id' => Customer::factory()->create(['name' => 'Rombongan Risiko Rendah'])->id,
        ]);
        $highRisk = Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create([
            'reservation_date' => $tomorrow,
            'guest_count' => 3,
            'customer_id' => Customer::factory()->create(['name' => 'Tamu Risiko Tinggi'])->id,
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

        $this->assertCount(2, $fake->sent);
        $this->assertStringContainsString('Tamu Risiko Tinggi', $fake->sent[0]['message']);
        $this->assertStringContainsString('Rombongan Risiko Rendah', $fake->sent[1]['message']);
        $this->assertNotSame($lowRisk->id, $highRisk->id);

        // Bila gateway WhatsApp tidak aktif/gagal, pelanggan dengan email valid menerima email fallback.
        Mail::fake();
        config(['services.whatsapp.enabled' => false, 'services.ai.url' => null]);

        $customerWithEmail = Customer::factory()->create([
            'name' => 'Tamu Email Fallback',
            'phone' => '081234500001',
            'email' => 'fallback-tamu@example.com',
        ]);
        $resFallback = Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create([
            'reservation_date' => $tomorrow,
            'customer_id' => $customerWithEmail->id,
        ]);

        $this->artisan('app:send-h1-reminders')->assertSuccessful();

        Mail::assertSent(
            ReservationNotificationMail::class,
            fn ($mail) => $mail->hasTo('fallback-tamu@example.com')
        );
        $this->assertDatabaseHas('notification_logs', [
            'reservation_id' => $resFallback->id,
            'kind' => WhatsAppNotificationService::KIND_REMINDER,
            'channel' => 'email',
            'recipient' => 'fallback-tamu@example.com',
            'status' => NotificationStatus::Sent->value,
        ]);
    }
}
