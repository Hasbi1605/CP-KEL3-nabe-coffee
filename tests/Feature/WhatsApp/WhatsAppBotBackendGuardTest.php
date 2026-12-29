<?php

namespace Tests\Feature\WhatsApp;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\WhatsApp\FakeWhatsAppGateway;
use App\Services\WhatsApp\WhatsAppBotAdminClient;
use App\Services\WhatsApp\WhatsAppBotSettingsService;
use App\Services\WhatsApp\WhatsAppGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WhatsAppBotBackendGuardTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'backend-guard-secret';

    private const GATEWAY_URL = 'http://127.0.0.1:3001';

    private const GROUP_A = '120363012345678901@g.us';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        config([
            'services.whatsapp.enabled' => true,
            'services.whatsapp.gateway_url' => self::GATEWAY_URL,
            'services.whatsapp.secret' => self::SECRET,
            'services.whatsapp.webhook_secret' => self::SECRET,
            'services.whatsapp.admin_group_jid' => self::GROUP_A,
        ]);
    }

    public function test_polling_qr_berkali_kali_tidak_menghabiskan_kuota_throttle_aksi_lain(): void
    {
        $owner = User::factory()->create([
            'role' => UserRole::Owner,
            'branch_id' => null,
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);

        $fakeGateway = new FakeWhatsAppGateway;
        $this->app->instance(WhatsAppGateway::class, $fakeGateway);

        Http::fake([
            self::GATEWAY_URL.'/status' => Http::response([
                'ok' => true,
                'enabled' => true,
                'connected' => true,
                'state' => 'connected',
                'phone' => '6281••••7890',
                'adminGroupJid' => self::GROUP_A,
            ]),
            self::GATEWAY_URL.'/reconnect' => Http::response(['ok' => true, 'state' => 'connecting']),
            self::GATEWAY_URL.'/reset-session' => Http::response(['ok' => true, 'state' => 'connecting', 'loggedOut' => true]),
        ]);

        // 10 kali polling berturut-turut (melebihi limit 5/menit tombol tes kirim & reset)
        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($owner)
                ->withSession(['two_factor.passed' => true])
                ->getJson(route('admin.whatsapp-bot.poll'))
                ->assertOk();
        }

        // Tes kirim, reconnect, dan reset sesi tetap tidak terkena 429
        $this->actingAs($owner)
            ->withSession(['two_factor.passed' => true])
            ->post(route('admin.whatsapp-bot.test-send'))
            ->assertRedirect(route('admin.whatsapp-bot.index'));

        $this->actingAs($owner)
            ->withSession(['two_factor.passed' => true])
            ->post(route('admin.whatsapp-bot.reconnect'))
            ->assertRedirect(route('admin.whatsapp-bot.index'));

        $this->actingAs($owner)
            ->withSession(['two_factor.passed' => true, 'auth.password_confirmed_at' => now()->timestamp])
            ->post(route('admin.whatsapp-bot.reset-session'))
            ->assertRedirect();

        $this->assertCount(1, $fakeGateway->sent);
    }

    public function test_client_reset_session_meneruskan_flag_logged_out_dengan_default_true(): void
    {
        Http::fakeSequence(self::GATEWAY_URL.'/reset-session')
            ->push(['ok' => true, 'state' => 'connecting', 'loggedOut' => false])
            ->push(['ok' => true, 'state' => 'connecting', 'loggedOut' => true])
            ->push(['ok' => true, 'state' => 'connecting']);

        $client = app(WhatsAppBotAdminClient::class);

        $first = $client->resetSession();
        $this->assertTrue($first['ok']);
        $this->assertFalse($first['logged_out']);

        $second = $client->resetSession();
        $this->assertTrue($second['ok']);
        $this->assertTrue($second['logged_out']);

        $third = $client->resetSession();
        $this->assertTrue($third['ok']);
        $this->assertTrue($third['logged_out']);
    }

    public function test_settings_service_menyimpan_dengan_lock_dan_menjaga_riwayat_audit(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Owner, 'name' => 'Owner Uji']);
        $service = app(WhatsAppBotSettingsService::class);

        $saved = $service->saveAdminGroup(self::GROUP_A, 'Admin Pusat', $owner);
        $this->assertSame(self::GROUP_A, $saved['admin_group_jid']);
        $this->assertSame('Admin Pusat', $saved['admin_group_name']);

        $service->recordAudit('reconnect', $owner, 'Sambung ulang manual.');
        $after = $service->all();

        $this->assertSame(self::GROUP_A, $after['admin_group_jid']);
        $this->assertCount(2, $after['audit_logs']);
        $this->assertSame('reconnect', $after['audit_logs'][0]['action']);
        $this->assertSame('save_group', $after['audit_logs'][1]['action']);
    }
}
