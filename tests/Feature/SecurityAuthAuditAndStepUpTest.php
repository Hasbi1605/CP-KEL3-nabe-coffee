<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\ReservationStatus;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Auth\TwoFactorService;
use App\Services\Security\SecurityAuditLogger;
use App\Services\WhatsApp\WhatsAppGroupCommandHandler;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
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
            ->patch(route('admin.users.activate', $admin))
            ->assertRedirect(route('admin.password.confirm'));

        $this->actingAs($owner)->withSession($staleSession)
            ->put(route('admin.whatsapp-bot.group.update'), ['admin_group_jid' => '120363012345678901@g.us'])
            ->assertRedirect(route('admin.password.confirm'));

        // Jalur inline current_password di POST aksi sensitif tidak diterima (harus lewat /admin/confirm-password ber-throttle).
        $this->actingAs($owner)->withSession($staleSession)
            ->post(route('admin.users.store'), [
                'name' => 'Owner Ilegal',
                'email' => 'ilegal@nabe.coffee',
                'role' => 'owner',
                'current_password' => 'SandiOwnerKuat#2026',
            ])
            ->assertRedirect(route('admin.password.confirm'));

        $this->assertDatabaseMissing('users', ['email' => 'ilegal@nabe.coffee']);

        // Endpoint /admin/confirm-password membatasi tebakan salah setelah 5 kali.
        for ($i = 1; $i <= 5; $i++) {
            $this->actingAs($owner)->withSession(['two_factor.passed' => true])
                ->post(route('admin.password.confirm.store'), ['current_password' => 'salah-'.$i])
                ->assertSessionHasErrors('current_password');
        }

        $this->actingAs($owner)->withSession(['two_factor.passed' => true])
            ->post(route('admin.password.confirm.store'), ['current_password' => 'SandiOwnerKuat#2026'])
            ->assertSessionHasErrors('current_password');
        $this->assertStringStartsWith('Terlalu banyak percobaan konfirmasi kata sandi.', (string) session('errors')->first('current_password'));

        // Pastikan tidak ada mutasi yang terjadi saat step-up gagal.
        $this->assertNull($admin->fresh()->disabled_at);
        $this->assertNotNull($admin->fresh()->two_factor_confirmed_at);

        // Setelah konfirmasi sandi berhasil (dari subnet lain), aksi sensitif dapat dijalankan.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.88'])
            ->actingAs($owner)->withSession(['two_factor.passed' => true])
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

    public function test_semua_mutasi_reservasi_dan_pembayaran_lewat_web_tercatat_di_log_keamanan(): void
    {
        Mail::fake();
        $owner = $this->ownerWith2fa();
        $branch = Branch::factory()->create();
        $todaySlot = CapacitySlot::factory()->create([
            'branch_id' => $branch->id,
            'date' => today()->toDateString(),
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
            'max_quota' => 50,
            'estimated_walk_in' => 0,
        ]);
        $futureSlot = CapacitySlot::factory()->create([
            'branch_id' => $branch->id,
            'date' => today()->addDays(2)->toDateString(),
            'start_time' => '14:00:00',
            'end_time' => '16:00:00',
            'max_quota' => 50,
            'estimated_walk_in' => 0,
        ]);

        $captured = [];
        Log::shouldReceive('channel')->with('security')->andReturnSelf();
        Log::shouldReceive('log')->andReturnUsing(function (string $level, string $message, array $context) use (&$captured): void {
            $captured[] = ['level' => $level, 'message' => $message, 'context' => $context];
        });

        $session = ['two_factor.passed' => true, 'auth.password_confirmed_at' => now()->timestamp];

        // 1) accept + payment + check-in
        $r1 = Reservation::factory()->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $todaySlot->id,
            'reservation_date' => $todaySlot->date,
            'status' => ReservationStatus::Pending,
        ]);
        Payment::create([
            'reservation_id' => $r1->id,
            'status' => PaymentStatus::AwaitingConfirmation,
            'total_amount' => 150000,
            'down_payment_amount' => 50000,
            'paid_amount' => null,
        ]);

        $this->actingAs($owner)->withSession($session)
            ->post(route('admin.reservations.accept', $r1))->assertRedirect();
        $this->actingAs($owner)->withSession($session)
            ->post(route('admin.reservations.payment', $r1), [
                'payment_status' => PaymentStatus::PaidInFull->value,
                'paid_amount' => 150000,
            ])->assertRedirect();
        $this->actingAs($owner)->withSession($session)
            ->post(route('admin.reservations.check-in', $r1))->assertRedirect();

        // 2) reschedule + reject + refund
        $r2 = Reservation::factory()->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $todaySlot->id,
            'reservation_date' => $todaySlot->date,
            'status' => ReservationStatus::Confirmed,
        ]);
        Payment::create([
            'reservation_id' => $r2->id,
            'status' => PaymentStatus::DownPaymentReceived,
            'total_amount' => 150000,
            'down_payment_amount' => 50000,
            'paid_amount' => 50000,
        ]);

        $this->actingAs($owner)->withSession($session)
            ->post(route('admin.reservations.reschedule', $r2), [
                'reservation_date' => $futureSlot->date->toDateString(),
                'reservation_time' => '14:00',
            ])->assertRedirect();
        $this->actingAs($owner)->withSession($session)
            ->post(route('admin.reservations.reject', $r2), ['reason' => 'Tutup mendadak'])->assertRedirect();
        $this->actingAs($owner)->withSession($session)
            ->post(route('admin.reservations.refund', $r2), ['refund_status' => RefundStatus::Refunded->value])->assertRedirect();

        // 3) no-show
        $pastSlot = CapacitySlot::factory()->create([
            'branch_id' => $branch->id,
            'date' => today()->subDay()->toDateString(),
            'start_time' => '09:00:00',
            'end_time' => '11:00:00',
        ]);
        $r3 = Reservation::factory()->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $pastSlot->id,
            'reservation_date' => $pastSlot->date,
            'status' => ReservationStatus::Confirmed,
        ]);
        $this->actingAs($owner)->withSession($session)
            ->post(route('admin.reservations.no-show', $r3))->assertRedirect();

        $events = collect($captured)->pluck('message')->all();

        foreach ([
            'admin.reservation_accepted',
            'admin.reservation_payment_marked',
            'admin.reservation_checked_in',
            'admin.reservation_rescheduled',
            'admin.reservation_rejected',
            'admin.reservation_refund_settled',
            'admin.reservation_no_show',
        ] as $expectedEvent) {
            $this->assertContains($expectedEvent, $events, "Event audit {$expectedEvent} tidak tercatat.");
        }

        $paymentEvent = collect($captured)->firstWhere('message', 'admin.reservation_payment_marked');
        $this->assertSame(150000, $paymentEvent['context']['paid_amount']);
        $this->assertSame($owner->email, $paymentEvent['context']['actor_email']);
    }

    public function test_pesan_sandi_bocor_menggunakan_bahasa_indonesia(): void
    {
        $this->app->instance(UncompromisedVerifier::class, new class implements UncompromisedVerifier
        {
            public function verify($data): bool
            {
                return false;
            }
        });

        $request = new ChangePasswordRequest;
        $validator = Validator::make(
            ['password' => 'SandiBocorYangPanjang123'],
            ['password' => [Password::min(12)->uncompromised()]],
            $request->messages(),
        );

        $this->assertTrue($validator->fails());
        $this->assertStringContainsString('kebocoran data', (string) $validator->errors()->first('password'));
    }
}
