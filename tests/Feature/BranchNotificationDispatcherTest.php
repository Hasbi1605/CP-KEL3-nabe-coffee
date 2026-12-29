<?php

namespace Tests\Feature;

use App\Enums\NotificationStatus;
use App\Enums\ReservationStatus;
use App\Jobs\SendBranchTelegramNotification;
use App\Mail\ReservationNotificationMail;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Customer;
use App\Models\NotificationLog;
use App\Models\Reservation;
use App\Models\User;
use App\Notifications\BranchNotificationDispatcher;
use App\Notifications\ReservationNotificationKind;
use App\Services\Reservation\DatabaseReservationCreator;
use App\Services\Reservation\ReservationStatusService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

class BranchNotificationDispatcherTest extends TestCase
{
    use RefreshDatabase;

    private function enableTelegram(): void
    {
        config([
            'services.telegram.enabled' => true,
            'services.telegram.bot_token' => 'test-bot-token',
            'services.telegram.api_url' => 'https://api.telegram.org',
            'services.telegram.timeout' => 5,
        ]);
    }

    private function createBranchWithSlot(string $name, string $chatId, string $email): array
    {
        $branch = Branch::factory()->create([
            'name' => $name,
            'telegram_chat_id' => $chatId,
            'pic_email' => $email,
        ]);

        $slot = CapacitySlot::factory()->create([
            'branch_id' => $branch->id,
            'date' => now()->addDay()->format('Y-m-d'),
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
            'max_quota' => 50,
            'estimated_walk_in' => 0,
        ]);

        return [$branch, $slot];
    }

    public function test_isolasi_branch_id_hanya_mengirim_ke_telegram_dan_email_cabang_terkait(): void
    {
        $this->enableTelegram();
        Mail::fake();
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 101]], 200),
        ]);

        [$branchA, $slotA] = $this->createBranchWithSlot('Cabang A', '-100111111', 'pic-a@nabe.test');
        [$branchB] = $this->createBranchWithSlot('Cabang B', '-100222222', 'pic-b@nabe.test');

        app(DatabaseReservationCreator::class)->createPending([
            'branch_id' => $branchA->id,
            'reservation_date' => $slotA->date->format('Y-m-d'),
            'reservation_time' => '10:00',
            'guests' => 4,
            'preorder_pathway' => 'outlet',
            'customer_name' => 'Budi Santoso',
            'customer_phone' => '081234567890',
            'customer_email' => 'budi@example.com',
            'payment_scheme' => 'outlet',
        ]);

        Http::assertSentCount(1);
        Http::assertSent(function (HttpRequest $request): bool {
            return $request->url() === 'https://api.telegram.org/bottest-bot-token/sendMessage'
                && $request['chat_id'] === '-100111111'
                && str_contains((string) $request['text'], 'Cabang A');
        });
        Http::assertNotSent(fn (HttpRequest $request): bool => $request['chat_id'] === '-100222222');

        $branchEmails = Mail::sent(ReservationNotificationMail::class, fn (ReservationNotificationMail $mail): bool => $mail->hasTo('pic-a@nabe.test'));
        $this->assertCount(1, $branchEmails);
        Mail::assertNotSent(ReservationNotificationMail::class, function (ReservationNotificationMail $mail): bool {
            return $mail->hasTo('pic-b@nabe.test');
        });

        $this->assertDatabaseHas('notification_logs', [
            'kind' => ReservationNotificationKind::NEW_RESERVATION,
            'channel' => BranchNotificationDispatcher::CHANNEL_TELEGRAM,
            'recipient' => '-100111111',
            'status' => NotificationStatus::Sent->value,
            'attempts' => 1,
        ]);

        $this->assertDatabaseHas('notification_logs', [
            'kind' => ReservationNotificationKind::NEW_RESERVATION,
            'channel' => BranchNotificationDispatcher::CHANNEL_EMAIL,
            'recipient' => 'pic-a@nabe.test',
            'status' => NotificationStatus::Sent->value,
            'attempts' => 1,
        ]);
    }

    public function test_job_menolak_pengiriman_bila_branch_id_tidak_cocok(): void
    {
        $this->enableTelegram();
        Http::fake();

        [$branchA, $slotA] = $this->createBranchWithSlot('Cabang A', '-100111111', 'pic-a@nabe.test');
        [$branchB] = $this->createBranchWithSlot('Cabang B', '-100222222', 'pic-b@nabe.test');

        $reservation = Reservation::factory()->forStatus(ReservationStatus::Pending)->create([
            'branch_id' => $branchA->id,
            'capacity_slot_id' => $slotA->id,
            'guest_count' => 2,
        ]);

        $log = NotificationLog::create([
            'reservation_id' => $reservation->id,
            'kind' => ReservationNotificationKind::NEW_RESERVATION,
            'recipient' => '-100222222',
            'channel' => BranchNotificationDispatcher::CHANNEL_TELEGRAM,
            'status' => NotificationStatus::Queued,
            'attempts' => 0,
            'message' => 'Test',
        ]);

        (new SendBranchTelegramNotification($log->id, $reservation->id, $branchB->id, 'Test'))->handle();

        Http::assertNothingSent();
        $log->refresh();
        $this->assertSame(NotificationStatus::Failed, $log->status);
        $this->assertStringContainsString('Isolasi cabang', (string) $log->last_error);
    }

    public function test_kegagalan_telegram_tercatat_di_log_tanpa_menggagalkan_email_maupun_reservasi(): void
    {
        $this->enableTelegram();
        Mail::fake();
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'Bad Gateway'], 502),
        ]);

        [$branch, $slot] = $this->createBranchWithSlot('Cabang Utama', '-100999888', 'pic@nabe.test');

        $ticket = app(DatabaseReservationCreator::class)->createPending([
            'branch_id' => $branch->id,
            'reservation_date' => $slot->date->format('Y-m-d'),
            'reservation_time' => '10:00',
            'guests' => 3,
            'preorder_pathway' => 'outlet',
            'customer_name' => 'Siti Aminah',
            'customer_phone' => '081298765432',
            'customer_email' => 'siti@example.com',
            'payment_scheme' => 'outlet',
        ]);

        $this->assertDatabaseHas('reservations', ['reservation_code' => $ticket['code']]);

        $telegramLog = NotificationLog::query()
            ->where('reservation_id', $ticket['reservation_id'])
            ->where('channel', BranchNotificationDispatcher::CHANNEL_TELEGRAM)
            ->first();

        $emailLog = NotificationLog::query()
            ->where('reservation_id', $ticket['reservation_id'])
            ->where('channel', BranchNotificationDispatcher::CHANNEL_EMAIL)
            ->first();

        $this->assertNotNull($telegramLog);
        $this->assertSame(NotificationStatus::Failed, $telegramLog->status);
        $this->assertStringContainsString('502', (string) $telegramLog->last_error);

        $this->assertNotNull($emailLog);
        $this->assertSame(NotificationStatus::Sent, $emailLog->status);
        $branchMails = Mail::sent(ReservationNotificationMail::class, fn (ReservationNotificationMail $mail): bool => $mail->hasTo('pic@nabe.test'));
        $this->assertCount(1, $branchMails);
    }

    public function test_mekanisme_retry_mencatat_percobaan_dan_berhasil_saat_percobaan_ulang(): void
    {
        $this->enableTelegram();
        Http::fakeSequence()
            ->push(['ok' => false, 'description' => 'Timeout'], 500)
            ->push(['ok' => true, 'result' => ['message_id' => 202]], 200);

        [$branch, $slot] = $this->createBranchWithSlot('Cabang Retry', '-100333444', 'retry@nabe.test');
        $reservation = Reservation::factory()->forStatus(ReservationStatus::Pending)->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'guest_count' => 2,
        ]);

        $log = NotificationLog::create([
            'reservation_id' => $reservation->id,
            'kind' => ReservationNotificationKind::NEW_RESERVATION,
            'recipient' => '-100333444',
            'channel' => BranchNotificationDispatcher::CHANNEL_TELEGRAM,
            'status' => NotificationStatus::Queued,
            'attempts' => 0,
            'message' => 'Pesan uji retry',
        ]);

        $job = new SendBranchTelegramNotification($log->id, $reservation->id, $branch->id, 'Subjek');
        $this->assertSame(3, $job->tries);
        $this->assertSame([60, 120], $job->backoff);

        try {
            $job->handle();
            $this->fail('Percobaan pertama seharusnya melempar exception untuk retry.');
        } catch (RuntimeException) {
            // Diharapkan gagal pada percobaan ke-1
        }

        $log->refresh();
        $this->assertSame(NotificationStatus::Queued, $log->status);
        $this->assertSame(1, $log->attempts);
        $this->assertNotNull($log->last_error);

        // Percobaan kedua berhasil
        $job->handle();

        $log->refresh();
        $this->assertSame(NotificationStatus::Sent, $log->status);
        $this->assertSame(2, $log->attempts);
        $this->assertNull($log->last_error);
        $this->assertNotNull($log->sent_at);
    }

    public function test_deteksi_prioritas_tinggi_untuk_rombongan_event_dan_meeting_room(): void
    {
        $this->enableTelegram();
        Mail::fake();
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 303]], 200),
        ]);

        [$branch, $slot] = $this->createBranchWithSlot('Cabang Prioritas', '-100555666', 'prio@nabe.test');
        $creator = app(DatabaseReservationCreator::class);

        // 1) >= 10 orang
        $largeGroup = $creator->createPending([
            'branch_id' => $branch->id,
            'reservation_date' => $slot->date->format('Y-m-d'),
            'reservation_time' => '10:00',
            'guests' => 12,
            'preorder_pathway' => 'outlet',
            'customer_name' => 'Rombongan Besar',
            'customer_phone' => '081200000001',
            'customer_email' => 'besar@example.com',
            'payment_scheme' => 'dp',
        ]);

        $this->assertDatabaseHas('notification_logs', [
            'reservation_id' => $largeGroup['reservation_id'],
            'kind' => ReservationNotificationKind::HIGH_PRIORITY,
            'channel' => BranchNotificationDispatcher::CHANNEL_TELEGRAM,
            'status' => NotificationStatus::Sent->value,
        ]);

        // 2) Event (meski tamu < 10)
        $eventBooking = $creator->createPending([
            'branch_id' => $branch->id,
            'reservation_date' => $slot->date->format('Y-m-d'),
            'reservation_time' => '10:00',
            'guests' => 4,
            'preorder_pathway' => 'outlet',
            'event_purpose' => 'Arisan Keluarga',
            'customer_name' => 'Panitia Acara',
            'customer_phone' => '081200000002',
            'customer_email' => 'acara@example.com',
            'payment_scheme' => 'outlet',
        ]);

        $this->assertDatabaseHas('notification_logs', [
            'reservation_id' => $eventBooking['reservation_id'],
            'kind' => ReservationNotificationKind::HIGH_PRIORITY,
            'channel' => BranchNotificationDispatcher::CHANNEL_EMAIL,
            'status' => NotificationStatus::Sent->value,
        ]);

        // 3) Meeting room (meski tamu < 10)
        $meetingBooking = $creator->createPending([
            'branch_id' => $branch->id,
            'reservation_date' => $slot->date->format('Y-m-d'),
            'reservation_time' => '10:00',
            'guests' => 5,
            'preorder_pathway' => 'outlet',
            'facilities' => ['Meeting room'],
            'customer_name' => 'Tim Kantor',
            'customer_phone' => '081200000003',
            'customer_email' => 'meeting@example.com',
            'payment_scheme' => 'outlet',
        ]);

        $this->assertDatabaseHas('notification_logs', [
            'reservation_id' => $meetingBooking['reservation_id'],
            'kind' => ReservationNotificationKind::HIGH_PRIORITY,
            'channel' => BranchNotificationDispatcher::CHANNEL_TELEGRAM,
            'status' => NotificationStatus::Sent->value,
        ]);

        // 4) Reservasi reguler (tidak memicu high_priority)
        $regularBooking = $creator->createPending([
            'branch_id' => $branch->id,
            'reservation_date' => $slot->date->format('Y-m-d'),
            'reservation_time' => '10:00',
            'guests' => 2,
            'preorder_pathway' => 'outlet',
            'customer_name' => 'Tamu Biasa',
            'customer_phone' => '081200000004',
            'customer_email' => 'biasa@example.com',
            'payment_scheme' => 'outlet',
        ]);

        $this->assertDatabaseMissing('notification_logs', [
            'reservation_id' => $regularBooking['reservation_id'],
            'kind' => ReservationNotificationKind::HIGH_PRIORITY,
        ]);
    }

    public function test_event_perubahan_status_dan_pembatalan_mengirim_notifikasi_ke_cabang_terkait(): void
    {
        $this->enableTelegram();
        Mail::fake();
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 404]], 200),
        ]);

        [$branch, $slot] = $this->createBranchWithSlot('Cabang Status', '-100777888', 'status@nabe.test');
        $admin = User::factory()->branchAdmin()->create([
            'branch_id' => $branch->id,
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);

        $reservation = Reservation::factory()->forStatus(ReservationStatus::Pending)->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'customer_id' => Customer::factory()->create()->id,
            'guest_count' => 3,
        ]);

        // Admin accept di web mengirim E-Tiket ke pelanggan tanpa spam status_changed ke admin sendiri.
        $this->actingAs($admin)
            ->withSession(['two_factor.passed' => true])
            ->post(route('admin.reservations.accept', $reservation))
            ->assertRedirect();

        $this->assertDatabaseHas('notification_logs', [
            'reservation_id' => $reservation->id,
            'kind' => 'eticket',
            'channel' => 'email',
            'status' => NotificationStatus::Sent->value,
        ]);
        $this->assertDatabaseMissing('notification_logs', [
            'reservation_id' => $reservation->id,
            'kind' => ReservationNotificationKind::STATUS_CHANGED,
        ]);

        // Customer cancel via service -> canceled ke cabang (Telegram & email cabang) + konfirmasi ke pelanggan.
        $cancelled = app(ReservationStatusService::class)->cancel($reservation->refresh());
        $this->assertTrue($cancelled);

        $this->assertDatabaseHas('notification_logs', [
            'reservation_id' => $reservation->id,
            'kind' => ReservationNotificationKind::CANCELED,
            'channel' => BranchNotificationDispatcher::CHANNEL_EMAIL,
            'recipient' => 'status@nabe.test',
            'status' => NotificationStatus::Sent->value,
        ]);
    }

    public function test_eskalasi_15_menit_untuk_reservasi_prioritas_tinggi_yang_belum_dikonfirmasi(): void
    {
        $this->enableTelegram();
        Mail::fake();
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 505]], 200),
        ]);

        [$branchA, $slotA] = $this->createBranchWithSlot('Cabang A', '-100111000', 'eskalasi-a@nabe.test');
        [$branchB, $slotB] = $this->createBranchWithSlot('Cabang B', '-100222000', 'eskalasi-b@nabe.test');

        // 1) Prioritas tinggi, pending > 15 menit -> HARUS dieskalasi ke Cabang A saja
        $overdueHighPriority = Reservation::factory()->forStatus(ReservationStatus::Pending)->create([
            'branch_id' => $branchA->id,
            'capacity_slot_id' => $slotA->id,
            'guest_count' => 15,
            'created_at' => now()->subMinutes(16),
        ]);

        // 2) Prioritas tinggi, pending baru 10 menit -> TIDAK dieskalasi
        $recentHighPriority = Reservation::factory()->forStatus(ReservationStatus::Pending)->create([
            'branch_id' => $branchA->id,
            'capacity_slot_id' => $slotA->id,
            'guest_count' => 15,
            'created_at' => now()->subMinutes(10),
        ]);

        // 3) Prioritas tinggi, sudah confirmed > 15 menit -> TIDAK dieskalasi
        $confirmedHighPriority = Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create([
            'branch_id' => $branchA->id,
            'capacity_slot_id' => $slotA->id,
            'guest_count' => 15,
            'created_at' => now()->subMinutes(20),
        ]);

        // 4) Prioritas biasa, pending > 15 menit -> TIDAK dieskalasi
        $overdueRegular = Reservation::factory()->forStatus(ReservationStatus::Pending)->create([
            'branch_id' => $branchB->id,
            'capacity_slot_id' => $slotB->id,
            'guest_count' => 2,
            'created_at' => now()->subMinutes(30),
        ]);

        $this->artisan('app:escalate-unconfirmed-reservations')
            ->assertExitCode(0);

        $this->assertDatabaseHas('notification_logs', [
            'reservation_id' => $overdueHighPriority->id,
            'kind' => ReservationNotificationKind::ESCALATION,
            'channel' => BranchNotificationDispatcher::CHANNEL_TELEGRAM,
            'recipient' => '-100111000',
            'status' => NotificationStatus::Sent->value,
        ]);

        $this->assertDatabaseMissing('notification_logs', [
            'reservation_id' => $recentHighPriority->id,
            'kind' => ReservationNotificationKind::ESCALATION,
        ]);
        $this->assertDatabaseMissing('notification_logs', [
            'reservation_id' => $confirmedHighPriority->id,
            'kind' => ReservationNotificationKind::ESCALATION,
        ]);
        $this->assertDatabaseMissing('notification_logs', [
            'reservation_id' => $overdueRegular->id,
            'kind' => ReservationNotificationKind::ESCALATION,
        ]);

        Http::assertNotSent(fn (HttpRequest $request): bool => $request['chat_id'] === '-100222000');

        // Idempotent: jalankan lagi tidak mengirim eskalasi ganda
        $this->artisan('app:escalate-unconfirmed-reservations')
            ->assertExitCode(0);

        $this->assertSame(
            2,
            NotificationLog::query()
                ->where('reservation_id', $overdueHighPriority->id)
                ->where('kind', ReservationNotificationKind::ESCALATION)
                ->count()
        );
    }

    public function test_scheduler_mendaftarkan_command_eskalasi_15_menit(): void
    {
        $events = app(Schedule::class)->events();
        $commands = collect($events)->map(fn ($event) => (string) $event->command);

        $this->assertTrue(
            $commands->contains(fn (string $cmd): bool => str_contains($cmd, 'app:escalate-unconfirmed-reservations'))
        );
    }

    public function test_telegram_nonaktif_dilewati_tanpa_log_dan_email_tetap_terkirim(): void
    {
        config(['services.telegram.enabled' => false]);
        Mail::fake();
        Http::fake();

        // Cabang yang chat ID-nya masih terisi pun tidak dikirimi maupun dicatat gagal.
        foreach (['', '-100333333'] as $chatId) {
            [$branch, $slot] = $this->createBranchWithSlot('Cabang '.$chatId, $chatId, 'pic@nabe.test');
            $reservation = Reservation::factory()->forStatus(ReservationStatus::Pending)->create([
                'branch_id' => $branch->id,
                'capacity_slot_id' => $slot->id,
            ]);

            app(BranchNotificationDispatcher::class)->dispatchNewReservation($reservation);

            $log = NotificationLog::query()->where('reservation_id', $reservation->id)->sole();
            $this->assertSame(BranchNotificationDispatcher::CHANNEL_EMAIL, $log->channel);
            $this->assertSame(NotificationStatus::Sent, $log->status);
        }

        Http::assertNothingSent();
    }

    public function test_eskalasi_tidak_membanjiri_notification_logs_saat_cabang_gagal_konfigurasi(): void
    {
        $this->enableTelegram();
        [$branch, $slot] = $this->createBranchWithSlot('Cabang Tanpa Kanal', '', '');

        $overdue = Reservation::factory()->forStatus(ReservationStatus::Pending)->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'guest_count' => 14,
            'created_at' => now()->subMinutes(20),
        ]);

        // Jalankan cron eskalasi 3x berturut-turut: harus tetap maksimal 2 log (telegram + email), tidak infinite flood.
        $this->artisan('app:escalate-unconfirmed-reservations')->assertExitCode(0);
        $this->artisan('app:escalate-unconfirmed-reservations')->assertExitCode(0);
        $this->artisan('app:escalate-unconfirmed-reservations')->assertExitCode(0);

        $this->assertSame(
            2,
            NotificationLog::query()
                ->where('reservation_id', $overdue->id)
                ->where('kind', ReservationNotificationKind::ESCALATION)
                ->where('status', NotificationStatus::Failed->value)
                ->count()
        );
    }
}
