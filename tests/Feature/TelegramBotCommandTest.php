<?php

namespace Tests\Feature;

use App\Enums\NotificationStatus;
use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Customer;
use App\Models\Reservation;
use App\Services\Telegram\TelegramBotCommandHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TelegramBotCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.telegram.enabled' => true,
            'services.telegram.bot_token' => 'test-bot-token',
            'services.telegram.api_url' => 'https://api.telegram.org',
        ]);
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]], 200),
        ]);
    }

    private function branch(string $name, string $chatId): Branch
    {
        return Branch::factory()->create([
            'name' => $name,
            'telegram_chat_id' => $chatId,
            'pic_email' => null,
        ]);
    }

    private function reservation(Branch $branch, string $code, ReservationStatus $status, ?string $date = null): Reservation
    {
        $date ??= today()->format('Y-m-d');
        $slot = CapacitySlot::factory()->create([
            'branch_id' => $branch->id,
            'date' => $date,
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
        ]);

        return Reservation::factory()->forStatus($status)->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'customer_id' => Customer::factory()->create(['name' => 'Pelanggan '.$code])->id,
            'reservation_code' => $code,
            'reservation_date' => $date,
            'guest_count' => 4,
        ]);
    }

    public function test_hariini_hanya_menampilkan_reservasi_cabang_chat_terkait(): void
    {
        $branchA = $this->branch('Nabe Coffee Kusumanegara', '-100111');
        $branchB = $this->branch('Nabe Coffee Demangan', '-100222');
        $this->reservation($branchA, 'NABE-A-001', ReservationStatus::Pending);
        $this->reservation($branchB, 'NABE-B-001', ReservationStatus::Confirmed);

        $result = app(TelegramBotCommandHandler::class)->handle('-100111', '/hariini');

        $this->assertTrue($result['handled']);
        $this->assertStringContainsString('NABE-A-001', (string) $result['reply']);
        $this->assertStringNotContainsString('NABE-B-001', (string) $result['reply']);
    }

    public function test_konfirmasi_mengubah_status_dan_mencatat_notifikasi_cabang(): void
    {
        $branch = $this->branch('Nabe Coffee Kusumanegara', '-100111');
        $reservation = $this->reservation($branch, 'NABE-A-002', ReservationStatus::Pending);

        $result = app(TelegramBotCommandHandler::class)->handle('-100111', '/konfirmasi NABE-A-002');

        $this->assertStringContainsString('berhasil dikonfirmasi', (string) $result['reply']);
        $this->assertSame(ReservationStatus::Confirmed, $reservation->refresh()->status);
        $this->assertDatabaseHas('notification_logs', [
            'reservation_id' => $reservation->id,
            'kind' => 'status_changed',
            'channel' => 'telegram',
            'recipient' => '-100111',
            'status' => NotificationStatus::Sent->value,
        ]);
    }

    public function test_batal_mengubah_status_dan_id_numerik_diterima(): void
    {
        $branch = $this->branch('Nabe Coffee Kusumanegara', '-100111');
        $reservation = $this->reservation($branch, 'NABE-A-003', ReservationStatus::Confirmed);

        $result = app(TelegramBotCommandHandler::class)->handle('-100111', '/batal '.$reservation->id);

        $this->assertStringContainsString('berhasil dibatalkan', (string) $result['reply']);
        $this->assertSame(ReservationStatus::Canceled, $reservation->refresh()->status);
        $this->assertDatabaseHas('notification_logs', [
            'reservation_id' => $reservation->id,
            'kind' => 'canceled',
            'channel' => 'telegram',
            'recipient' => '-100111',
        ]);
    }

    public function test_perintah_lintas_cabang_dan_chat_tak_terdaftar_ditolak(): void
    {
        $branchA = $this->branch('Nabe Coffee Kusumanegara', '-100111');
        $branchB = $this->branch('Nabe Coffee Demangan', '-100222');
        $reservationB = $this->reservation($branchB, 'NABE-B-009', ReservationStatus::Pending);

        $handler = app(TelegramBotCommandHandler::class);
        $cross = $handler->handle('-100111', '/konfirmasi NABE-B-009');
        $this->assertStringContainsString('tidak ditemukan untuk cabang ini', (string) $cross['reply']);
        $this->assertSame(ReservationStatus::Pending, $reservationB->refresh()->status);

        $unknown = $handler->handle('-999999', '/konfirmasi NABE-B-009');
        $this->assertFalse($unknown['handled']);
        $this->assertNull($unknown['reply']);
        $this->assertSame(ReservationStatus::Pending, $reservationB->refresh()->status);
    }

    public function test_perintah_tidak_valid_dan_reservasi_terminal_dijawab_aman(): void
    {
        $branch = $this->branch('Nabe Coffee Kusumanegara', '-100111');
        $completed = $this->reservation($branch, 'NABE-A-004', ReservationStatus::Completed);
        $handler = app(TelegramBotCommandHandler::class);

        $unknown = $handler->handle('-100111', '/ngawur');
        $this->assertStringContainsString('Perintah tidak dikenali', (string) $unknown['reply']);

        $invalid = $handler->handle('-100111', '/konfirmasi NABE-A-004');
        $this->assertStringContainsString('tidak dapat dikonfirmasi', (string) $invalid['reply']);
        $this->assertSame(ReservationStatus::Completed, $completed->refresh()->status);
    }

    public function test_webhook_memproses_update_dan_secret_salah_ditolak(): void
    {
        config(['services.telegram.webhook_secret' => 'webhook-secret']);
        $branch = $this->branch('Nabe Coffee Kusumanegara', '-100111');
        $reservation = $this->reservation($branch, 'NABE-A-005', ReservationStatus::Pending);

        $this->postJson(route('telegram.webhook'), [
            'message' => [
                'chat' => ['id' => -100111],
                'text' => '/konfirmasi NABE-A-005',
            ],
        ])->assertForbidden();
        $this->assertSame(ReservationStatus::Pending, $reservation->refresh()->status);

        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'webhook-secret')
            ->postJson(route('telegram.webhook'), [
                'message' => [
                    'chat' => ['id' => -100111],
                    'text' => '/konfirmasi NABE-A-005',
                ],
            ])
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertSame(ReservationStatus::Confirmed, $reservation->refresh()->status);
        Http::assertSent(fn (HttpRequest $request): bool => str_contains((string) $request['text'], 'berhasil dikonfirmasi'));
    }

    public function test_webhook_fail_closed_saat_secret_kosong_atau_telegram_nonaktif(): void
    {
        $branch = $this->branch('Nabe Coffee Kusumanegara', '-100111');
        $reservation = $this->reservation($branch, 'NABE-A-006', ReservationStatus::Pending);

        // Secret kosong -> wajib ditolak 403 (tidak fail-open).
        config(['services.telegram.enabled' => true, 'services.telegram.webhook_secret' => '']);
        $this->postJson(route('telegram.webhook'), [
            'message' => [
                'chat' => ['id' => -100111],
                'text' => '/konfirmasi NABE-A-006',
            ],
        ])->assertForbidden();
        $this->assertSame(ReservationStatus::Pending, $reservation->refresh()->status);

        // Telegram nonaktif -> wajib ditolak 503 dan perintah tidak dieksekusi.
        config(['services.telegram.enabled' => false, 'services.telegram.webhook_secret' => 'webhook-secret']);
        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'webhook-secret')
            ->postJson(route('telegram.webhook'), [
                'message' => [
                    'chat' => ['id' => -100111],
                    'text' => '/konfirmasi NABE-A-006',
                ],
            ])->assertStatus(503);
        $this->assertSame(ReservationStatus::Pending, $reservation->refresh()->status);
    }

    public function test_obrolan_grup_biasa_tanpa_garis_miring_diabaikan(): void
    {
        $this->branch('Nabe Coffee Kusumanegara', '-100111');
        $result = app(TelegramBotCommandHandler::class)->handle('-100111', 'Halo tim, shift sore sudah siap?');

        $this->assertFalse($result['handled']);
        $this->assertNull($result['reply']);
    }
}
