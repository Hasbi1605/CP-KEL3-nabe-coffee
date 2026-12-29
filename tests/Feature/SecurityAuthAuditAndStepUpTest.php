<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Auth\TwoFactorService;
use App\Services\Security\SecurityAuditLogger;
use App\Services\WhatsApp\WhatsAppGroupCommandHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SecurityAuthAuditAndStepUpTest extends TestCase
{
    use RefreshDatabase;

    private function ownerWith2fa(array $overrides = []): User
    {
        $setup = app(TwoFactorService::class)->generateSetup();

        return User::factory()->owner()->create(array_merge([
            'password' => 'SandiOwnerKuat#2026',
            'two_factor_secret' => $setup['secret'],
            'two_factor_recovery_codes' => app(TwoFactorService::class)->hashRecoveryCodes($setup['recovery_codes']),
            'two_factor_confirmed_at' => now(),
        ], $overrides));
    }

    public function test_login_dibatasi_per_akun_lintas_ip_dan_menunda_remember_token_hingga_2fa_lolos(): void
    {
        $setup = app(TwoFactorService::class)->generateSetup();
        $owner = User::factory()->owner()->create([
            'email' => 'owner-lock@nabe.coffee',
            'password' => 'SandiOwnerKuat#2026',
            'two_factor_secret' => $setup['secret'],
            'two_factor_recovery_codes' => app(TwoFactorService::class)->hashRecoveryCodes($setup['recovery_codes']),
            'two_factor_confirmed_at' => now(),
        ]);

        // 10 kegagalan dari 10 IP berbeda tetap mengunci akun selama 15 menit (IP-independent).
        for ($i = 1; $i <= 10; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "198.51.100.{$i}"])
                ->post('/login', [
                    'email' => 'owner-lock@nabe.coffee',
                    'password' => 'salah-terus-'.$i,
                ])
                ->assertSessionHasErrors('email');
        }

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.99'])
            ->post('/login', [
                'email' => 'owner-lock@nabe.coffee',
                'password' => 'SandiOwnerKuat#2026',
            ])
            ->assertSessionHasErrors('email');

        $this->assertStringStartsWith('Terlalu banyak percobaan login.', (string) session('errors')->first('email'));
        $this->assertGuest();

        // Uji remember_me tertunda untuk akun baru: setelah /login token masih null, baru terisi setelah challenge 2FA!
        $owner2 = $this->ownerWith2fa(['email' => 'remember-defer@nabe.coffee', 'remember_token' => null]);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->post('/login', [
                'email' => 'remember-defer@nabe.coffee',
                'password' => 'SandiOwnerKuat#2026',
                'remember' => '1',
            ])
            ->assertRedirect(route('two-factor.login'));

        $this->assertNull($owner2->fresh()->remember_token);

        $totp = app(TwoFactorService::class)->getCurrentTotp($owner2->two_factor_secret);
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->post('/two-factor-challenge', ['code' => $totp])
            ->assertRedirect(route('admin.dashboard'));

        $this->assertNotNull($owner2->fresh()->remember_token);
    }

    public function test_aksi_sensitif_owner_memerlukan_konfirmasi_kata_sandi_terbaru_step_up(): void
    {
        $owner = $this->ownerWith2fa();
        $branch = Branch::factory()->create();
        $admin = User::factory()->branchAdmin()->create([
            'branch_id' => $branch->id,
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);

        // Sesi 2FA valid tetapi BELUM konfirmasi sandi (atau sudah > 10 menit).
        $staleSession = [
            'two_factor.passed' => true,
            'auth.password_confirmed_at' => now()->subMinutes(15)->timestamp,
        ];

        $this->actingAs($owner)->withSession($staleSession)
            ->post(route('admin.users.reset-password', $admin))
            ->assertRedirect(route('admin.password.confirm'));

        $this->actingAs($owner)->withSession($staleSession)
            ->post(route('admin.users.reset-two-factor', $admin))
            ->assertRedirect(route('admin.password.confirm'));

        $this->actingAs($owner)->withSession($staleSession)
            ->patch(route('admin.users.deactivate', $admin))
            ->assertRedirect(route('admin.password.confirm'));

        $this->actingAs($owner)->withSession($staleSession)
            ->put(route('admin.whatsapp-bot.group.update'), ['admin_group_jid' => '120363012345678901@g.us'])
            ->assertRedirect(route('admin.password.confirm'));

        // Pastikan tidak ada mutasi yang terjadi saat step-up gagal.
        $this->assertNull($admin->fresh()->disabled_at);
        $this->assertNotNull($admin->fresh()->two_factor_confirmed_at);

        // Setelah konfirmasi sandi berhasil, aksi sensitif dapat dijalankan.
        $this->actingAs($owner)->withSession(['two_factor.passed' => true])
            ->post(route('admin.password.confirm.store'), ['current_password' => 'SandiOwnerKuat#2026'])
            ->assertRedirect();

        $this->actingAs($owner)
            ->withSession(['two_factor.passed' => true, 'auth.password_confirmed_at' => session('auth.password_confirmed_at')])
            ->patch(route('admin.users.deactivate', $admin))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('success');

        $this->assertNotNull($admin->fresh()->disabled_at);
        $this->assertStringContainsString('grup WhatsApp Admin', (string) session('success'));
    }

    public function test_recovery_code_disimpan_terhash_bcrypt_dan_tetap_kompatibel_dengan_format_lama(): void
    {
        $service = app(TwoFactorService::class);
        $plain = $service->generateRecoveryCodes();
        $hashed = $service->hashRecoveryCodes($plain);

        $this->assertCount(8, $hashed);
        $this->assertTrue(Hash::check($plain[0], $hashed[0]));
        $this->assertNotSame($plain[0], $hashed[0]);

        $userHashed = User::factory()->owner()->create([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_recovery_codes' => $hashed,
            'two_factor_confirmed_at' => now(),
        ]);

        $this->assertTrue($service->consumeRecoveryCode($userHashed, strtolower($plain[0])));
        $this->assertFalse($service->consumeRecoveryCode($userHashed, $plain[0]));
        $this->assertCount(7, $userHashed->fresh()->two_factor_recovery_codes);

        // Akun lama dengan kode plaintext terenkripsi tetap dapat masuk sekali.
        $userLegacy = User::factory()->owner()->create([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_recovery_codes' => ['ABCD-EFGH', 'JKLM-NPQR'],
            'two_factor_confirmed_at' => now(),
        ]);

        $this->assertTrue($service->consumeRecoveryCode($userLegacy, 'abcd-efgh'));
        $this->assertCount(1, $userLegacy->fresh()->two_factor_recovery_codes);
    }

    public function test_kebijakan_kata_sandi_menolak_di_bawah_12_karakter(): void
    {
        $owner = $this->ownerWith2fa();

        $this->actingAs($owner)
            ->withSession(['two_factor.passed' => true])
            ->put(route('admin.account.password'), [
                'current_password' => 'SandiOwnerKuat#2026',
                'password' => '11karakter!',
                'password_confirmation' => '11karakter!',
            ])
            ->assertSessionHasErrors('password');
    }

    public function test_security_audit_logger_meredaksi_rahasia_dan_mencatat_mutasi_bot_wa_beserta_pengirim(): void
    {
        Mail::fake();
        config()->set('services.whatsapp.enabled', true);
        config()->set('services.whatsapp.admin_group_jid', '120363000000@g.us');

        $captured = [];
        Log::shouldReceive('channel')->with('security')->andReturnSelf();
        Log::shouldReceive('log')->andReturnUsing(function (string $level, string $message, array $context) use (&$captured): void {
            $captured[] = ['level' => $level, 'message' => $message, 'context' => $context];
        });

        // 1) Redaksi field sensitif.
        app(SecurityAuditLogger::class)->record('test.redaction', [
            'password' => 'rahasia-sangat-penting',
            'two_factor_secret' => 'SECRETBASE32',
            'normal_field' => 'aman',
        ]);

        $this->assertSame('[REDACTED]', $captured[0]['context']['password']);
        $this->assertSame('[REDACTED]', $captured[0]['context']['two_factor_secret']);
        $this->assertSame('aman', $captured[0]['context']['normal_field']);

        // 2) Perintah mutasi bot WA mencatat pengirim (@lid / JID + pushName).
        $branch = Branch::factory()->create();
        $slot = CapacitySlot::factory()->create(['branch_id' => $branch->id, 'date' => today()->addDay()->toDateString()]);
        $reservation = Reservation::factory()->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'reservation_date' => $slot->date,
            'status' => ReservationStatus::Pending,
        ]);

        app(WhatsAppGroupCommandHandler::class)->handle(
            '120363000000@g.us',
            '/konfirmasi '.$reservation->reservation_code,
            null,
            '1234567890@lid',
            'Admin Demangan',
        );

        $waEvent = collect($captured)->firstWhere('message', 'wa_bot.reservation_confirmed');
        $this->assertNotNull($waEvent);
        $this->assertSame('1234567890@lid', $waEvent['context']['wa_sender']);
        $this->assertSame('Admin Demangan', $waEvent['context']['wa_sender_name']);
        $this->assertSame($reservation->reservation_code, $waEvent['context']['target_code']);
    }
}
