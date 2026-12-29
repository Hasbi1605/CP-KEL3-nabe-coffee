<?php

namespace Tests\Feature\WhatsApp;

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\User;
use App\Notifications\BranchNotificationDispatcher;
use App\Services\WhatsApp\FakeWhatsAppGateway;
use App\Services\WhatsApp\WhatsAppBotAdminClient;
use App\Services\WhatsApp\WhatsAppBotSettingsService;
use App\Services\WhatsApp\WhatsAppGateway;
use App\Services\WhatsApp\WhatsAppGroupCommandHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WhatsAppBotAdminPanelTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'panel-bot-secret-test';

    private const GATEWAY_URL = 'http://127.0.0.1:3001';

    private const GROUP_A = '120363012345678901@g.us';

    private const GROUP_B = '120363999888777666@g.us';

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

    private function owner(bool $withTwoFactor = true): User
    {
        return User::factory()->create([
            'role' => UserRole::Owner,
            'branch_id' => null,
            'two_factor_secret' => $withTwoFactor ? 'JBSWY3DPEHPK3PXP' : null,
            'two_factor_confirmed_at' => $withTwoFactor ? now() : null,
        ]);
    }

    private function actAsVerifiedOwner(User $owner): self
    {
        return $this->actingAs($owner)->withSession([
            'two_factor.passed' => true,
            'auth.password_confirmed_at' => now()->timestamp,
        ]);
    }

    public function test_hanya_owner_dengan_2fa_yang_bisa_mengakses_panel_bot_whatsapp(): void
    {
        $branch = Branch::factory()->create();
        $branchAdmin = User::factory()->create([
            'role' => UserRole::BranchAdmin,
            'branch_id' => $branch->id,
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);

        // Guest -> login
        $this->get(route('admin.whatsapp-bot.index'))->assertRedirect(route('login'));

        // Admin Cabang -> 403 di halaman maupun seluruh aksi
        $this->actingAs($branchAdmin)
            ->withSession(['two_factor.passed' => true])
            ->get(route('admin.whatsapp-bot.index'))
            ->assertForbidden();

        $this->actingAs($branchAdmin)
            ->withSession(['two_factor.passed' => true])
            ->post(route('admin.whatsapp-bot.reset-session'))
            ->assertForbidden();

        $this->actingAs($branchAdmin)
            ->withSession(['two_factor.passed' => true])
            ->put(route('admin.whatsapp-bot.group.update'), ['admin_group_jid' => self::GROUP_B])
            ->assertForbidden();

        // Owner tanpa verifikasi 2FA di sesi -> redirect ke challenge 2FA
        $owner = $this->owner(withTwoFactor: true);
        $this->flushSession();
        $this->actingAs($owner)
            ->get(route('admin.whatsapp-bot.index'))
            ->assertRedirect(route('two-factor.login'));
    }

    public function test_halaman_tetap_tampil_rapi_saat_service_node_mati_tanpa_500_dan_secret_tidak_bocor(): void
    {
        Http::fake(function (): never {
            throw new ConnectionException('Connection refused');
        });

        $owner = $this->owner();
        $response = $this->actAsVerifiedOwner($owner)
            ->get(route('admin.whatsapp-bot.index'));

        $response->assertOk();
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $response->assertSee('Tidak berjalan');
        $response->assertSee('Cek lagi');
        $response->assertDontSee(self::SECRET);
    }

    public function test_poll_qr_menggambar_svg_lokal_dengan_no_store_dan_tidak_menyimpan_qr(): void
    {
        $fakeQrString = '2@fake-baileys-qr-token-only-in-memory-12345';

        Http::fake([
            self::GATEWAY_URL.'/status' => Http::response([
                'ok' => true,
                'enabled' => true,
                'connected' => false,
                'state' => 'awaiting_qr',
                'hasQr' => true,
                'qrUpdatedAt' => '2026-12-26T08:15:00.000Z',
                'phone' => null,
                'adminGroupJid' => self::GROUP_A,
                'lastError' => null,
            ]),
            self::GATEWAY_URL.'/qr' => Http::response([
                'ok' => true,
                'state' => 'awaiting_qr',
                'qr' => $fakeQrString,
                'updatedAt' => '2026-12-26T08:15:00.000Z',
            ]),
        ]);

        $owner = $this->owner();
        $response = $this->actAsVerifiedOwner($owner)
            ->getJson(route('admin.whatsapp-bot.poll', ['with_qr' => 1]));

        $response->assertOk();
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $response->assertJsonPath('state', 'awaiting_qr');

        $svg = (string) $response->json('qrSvg');
        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringNotContainsString(self::SECRET, $response->getContent());
        // String QR mentah tidak tertulis di storage pengaturan.
        $this->assertFalse(Storage::disk('local')->exists(WhatsAppBotSettingsService::FILE));
    }

    public function test_pilih_dan_simpan_grup_admin_dari_web_sinkron_ke_node_dan_langsung_dipakai_laravel(): void
    {
        $syncedPayload = null;

        Http::fake([
            self::GATEWAY_URL.'/status' => Http::response([
                'ok' => true,
                'enabled' => true,
                'connected' => true,
                'state' => 'connected',
                'hasQr' => false,
                'phone' => '6281••••7890',
                'adminGroupJid' => self::GROUP_A,
            ]),
            self::GATEWAY_URL.'/groups' => Http::response([
                'ok' => true,
                'groups' => [
                    ['jid' => self::GROUP_A, 'subject' => 'Grup Lama'],
                    ['jid' => self::GROUP_B, 'subject' => 'Admin Nabe Coffee Pusat'],
                ],
            ]),
            self::GATEWAY_URL.'/admin-group' => function ($request) use (&$syncedPayload) {
                $this->assertSame(self::SECRET, $request->header('X-WhatsApp-Secret')[0] ?? null);
                $syncedPayload = $request->data();

                return Http::response(['ok' => true, 'adminGroupJid' => $syncedPayload['admin_group_jid']]);
            },
        ]);

        $owner = $this->owner();

        // Nomor pribadi ditolak oleh Form Request
        $this->actAsVerifiedOwner($owner)
            ->put(route('admin.whatsapp-bot.group.update'), ['admin_group_jid' => '6281234567890'])
            ->assertSessionHasErrors('admin_group_jid');

        // Simpan grup baru dari web
        $this->actAsVerifiedOwner($owner)
            ->put(route('admin.whatsapp-bot.group.update'), [
                'admin_group_jid' => self::GROUP_B,
                'admin_group_name' => 'Nama palsu dari form',
            ])
            ->assertRedirect(route('admin.whatsapp-bot.index'))
            ->assertSessionHas('success');

        $this->assertSame(['admin_group_jid' => self::GROUP_B], $syncedPayload);
        $this->assertSame(self::GROUP_B, app(BranchNotificationDispatcher::class)->resolveWhatsAppAdminGroupJid());

        // Perintah grup di WhatsAppGroupCommandHandler sekarang langsung mengikuti grup baru (bukan grup lama)
        $handler = app(WhatsAppGroupCommandHandler::class);
        $this->assertFalse($handler->handle(self::GROUP_A, '/bantuan')['handled']);
        $this->assertTrue($handler->handle(self::GROUP_B, '/bantuan')['handled']);

        // Riwayat audit tercatat
        $saved = app(WhatsAppBotSettingsService::class)->all();
        $this->assertSame('Admin Nabe Coffee Pusat', $saved['admin_group_name']);
        $this->assertNotEmpty($saved['audit_logs']);
        $this->assertSame('save_group', $saved['audit_logs'][0]['action']);
    }

    public function test_peringatan_mismatch_tampil_jika_jid_laravel_dan_node_berbeda(): void
    {
        Http::fake([
            self::GATEWAY_URL.'/status' => Http::response([
                'ok' => true,
                'enabled' => true,
                'connected' => true,
                'state' => 'connected',
                'phone' => '6281••••7890',
                'adminGroupJid' => self::GROUP_B,
            ]),
            self::GATEWAY_URL.'/groups' => Http::sequence()
                ->push(['ok' => true, 'groups' => [['jid' => self::GROUP_A, 'subject' => 'Kru']]])
                ->push(['ok' => true, 'groups' => []]),
        ]);

        $owner = $this->owner();
        $this->actAsVerifiedOwner($owner)
            ->get(route('admin.whatsapp-bot.index'))
            ->assertOk()
            ->assertSee('Bot belum memakai grup ini. Simpan lagi.');

        // Bot tidak lagi menjadi anggota grup tersimpan.
        $this->actAsVerifiedOwner($owner)
            ->get(route('admin.whatsapp-bot.index'))
            ->assertSee('Nomor bot belum ada di grup ini.');
    }

    public function test_aksi_reconnect_reset_session_dan_tes_kirim_berjalan_serta_mencatat_audit(): void
    {
        $fake = new FakeWhatsAppGateway;
        $this->app->instance(WhatsAppGateway::class, $fake);

        Http::fake([
            self::GATEWAY_URL.'/reconnect' => Http::response(['ok' => true, 'state' => 'connecting']),
            self::GATEWAY_URL.'/reset-session' => Http::response(['ok' => true, 'state' => 'connecting', 'loggedOut' => true]),
        ]);

        $owner = $this->owner();

        // 1. Reconnect
        $this->actAsVerifiedOwner($owner)
            ->post(route('admin.whatsapp-bot.reconnect'))
            ->assertRedirect(route('admin.whatsapp-bot.index'))
            ->assertSessionHas('success');

        // 2. Reset sesi -> redirect dengan show_qr=1
        $this->actAsVerifiedOwner($owner)
            ->post(route('admin.whatsapp-bot.reset-session'))
            ->assertRedirect(route('admin.whatsapp-bot.index', ['show_qr' => 1]))
            ->assertSessionMissing('error');

        // 3. Tes kirim ke grup terdaftar dengan teks tetap
        $this->actAsVerifiedOwner($owner)
            ->post(route('admin.whatsapp-bot.test-send'))
            ->assertRedirect(route('admin.whatsapp-bot.index'))
            ->assertSessionHas('success');

        $this->assertCount(1, $fake->sent);
        $this->assertSame(self::GROUP_A, $fake->sent[0]['to']);
        $this->assertStringContainsString('Tes koneksi Bot WhatsApp Admin berhasil', $fake->sent[0]['message']);

        // 3 audit entry tercatat
        $logs = app(WhatsAppBotSettingsService::class)->all()['audit_logs'];
        $this->assertCount(3, $logs);
        $this->assertSame(['test_send', 'reset_session', 'reconnect'], array_column($logs, 'action'));
    }

    public function test_grup_yang_hanya_ada_di_bot_ditawarkan_untuk_dipakai_bukan_dihapus(): void
    {
        config(['services.whatsapp.admin_group_jid' => '']);
        Http::fake([
            self::GATEWAY_URL.'/status' => Http::response(['ok' => true, 'enabled' => true, 'connected' => false, 'state' => 'awaiting_qr', 'adminGroupJid' => self::GROUP_B]),
        ]);

        $this->actAsVerifiedOwner($this->owner())
            ->get(route('admin.whatsapp-bot.index'))
            ->assertOk()
            ->assertSee('Pakai grup ini')
            ->assertSee('name="admin_group_jid" value="'.self::GROUP_B.'"', false);
    }

    public function test_tes_kirim_yang_ditolak_gateway_tidak_dilaporkan_berhasil(): void
    {
        $this->app->instance(WhatsAppGateway::class, new FakeWhatsAppGateway(fail: true));

        $this->actAsVerifiedOwner($this->owner())
            ->post(route('admin.whatsapp-bot.test-send'))
            ->assertSessionHas('error')
            ->assertSessionMissing('success');
    }

    public function test_owner_diminta_menghapus_perangkat_lama_bila_logout_gagal(): void
    {
        $this->mock(WhatsAppBotAdminClient::class)
            ->shouldReceive('resetSession')->once()
            ->andReturn(['ok' => true, 'error' => null, 'logged_out' => false]);

        $this->actAsVerifiedOwner($this->owner())
            ->post(route('admin.whatsapp-bot.reset-session'))
            ->assertRedirect(route('admin.whatsapp-bot.index', ['show_qr' => 1]))
            ->assertSessionHas('error');
    }
}
