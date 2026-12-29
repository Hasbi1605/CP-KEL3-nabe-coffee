<?php

namespace Tests\Feature\Auth;

use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Menu;
use App\Models\User;
use App\Services\Auth\TwoFactorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private TwoFactorService $twoFactor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->twoFactor = app(TwoFactorService::class);
    }

    private function userWithConfirmedTwoFactor(array $overrides = []): User
    {
        $setup = $this->twoFactor->generateSetup();

        return User::factory()->owner()->create(array_merge([
            'email' => 'owner@nabe.coffee',
            'password' => 'password-benar',
            'two_factor_secret' => $setup['secret'],
            'two_factor_recovery_codes' => $setup['recovery_codes'],
            'two_factor_confirmed_at' => now(),
        ], $overrides));
    }

    public function test_login_without_two_factor_redirects_to_setup_with_qr_and_recovery_codes(): void
    {
        User::factory()->owner()->create([
            'email' => 'owner@nabe.coffee',
            'password' => 'password-benar',
        ]);

        $this->post('/login', [
            'email' => 'owner@nabe.coffee',
            'password' => 'password-benar',
        ])->assertRedirect(route('two-factor.setup'));

        $this->get('/two-factor-setup')
            ->assertOk()
            ->assertSee('AKTIVASI 2FA.')
            ->assertSee('<svg', false)
            ->assertSee('Simpan 8 Kode Cadangan Darurat');
    }

    public function test_user_can_confirm_two_factor_with_valid_totp(): void
    {
        $user = User::factory()->owner()->create([
            'email' => 'owner@nabe.coffee',
            'password' => 'password-benar',
        ]);

        $this->actingAs($user)->get('/two-factor-setup')->assertOk();
        $pending = session('two_factor.pending');
        $code = $this->twoFactor->getCurrentTotp($pending['secret']);

        $this->post('/two-factor-setup', ['code' => $code])
            ->assertRedirect(route('admin.dashboard'))
            ->assertSessionHas('status');

        $user->refresh();
        $this->assertNotNull($user->two_factor_confirmed_at);
        $this->assertCount(8, $user->two_factor_recovery_codes);
        $this->assertTrue(session('two_factor.passed'));
    }

    public function test_wrong_confirmation_code_is_rejected(): void
    {
        $user = User::factory()->owner()->create();

        $this->actingAs($user)->get('/two-factor-setup')->assertOk();

        $this->post('/two-factor-setup', ['code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->assertNull($user->fresh()->two_factor_confirmed_at);
    }

    public function test_login_with_two_factor_requires_valid_challenge_code(): void
    {
        $user = $this->userWithConfirmedTwoFactor();
        $code = $this->twoFactor->getCurrentTotp($user->two_factor_secret);

        $this->withSession(['two_factor.passed' => true])->post('/login', [
            'email' => 'owner@nabe.coffee',
            'password' => 'password-benar',
        ])->assertRedirect(route('two-factor.login'))
            ->assertSessionMissing('two_factor.passed');

        $this->post('/two-factor-challenge', ['code' => '000000'])
            ->assertSessionHasErrors(['code' => 'Kode autentikasi salah.']);

        $this->post('/two-factor-challenge', ['code' => $code])
            ->assertRedirect(route('admin.dashboard'));

        $this->assertTrue(session('two_factor.passed'));
    }

    public function test_recovery_code_works_once_and_is_consumed(): void
    {
        $user = $this->userWithConfirmedTwoFactor();
        $recoveryCode = $user->two_factor_recovery_codes[0];

        $this->actingAs($user)->post('/two-factor-challenge', [
            'recovery_code' => $recoveryCode,
        ])->assertRedirect(route('admin.dashboard'));

        $user->refresh();
        $this->assertCount(7, $user->two_factor_recovery_codes);
        $this->assertNotContains($recoveryCode, $user->two_factor_recovery_codes);

        // Kode yang sama tidak bisa dipakai dua kali.
        session()->forget('two_factor.passed');
        $this->post('/two-factor-challenge', ['recovery_code' => $recoveryCode])
            ->assertSessionHasErrors('recovery_code');
    }

    public function test_stale_requests_cannot_reuse_or_restore_consumed_recovery_codes(): void
    {
        $user = $this->userWithConfirmedTwoFactor();
        $requestA = $user->fresh();
        $requestB = $user->fresh();
        [$firstCode, $secondCode] = $user->two_factor_recovery_codes;

        $this->assertTrue($this->twoFactor->consumeRecoveryCode($requestA, $firstCode));
        $this->assertFalse($this->twoFactor->consumeRecoveryCode($requestB, $firstCode));
        $this->assertTrue($this->twoFactor->consumeRecoveryCode($requestB, $secondCode));

        $remaining = $user->fresh()->two_factor_recovery_codes;
        $this->assertCount(6, $remaining);
        $this->assertNotContains($firstCode, $remaining);
        $this->assertNotContains($secondCode, $remaining);
    }

    public function test_stale_user_cannot_consume_recovery_codes_after_reset(): void
    {
        $user = $this->userWithConfirmedTwoFactor();
        $staleUser = $user->fresh();
        $code = $user->two_factor_recovery_codes[0];
        $this->twoFactor->resetForUser($user);

        $this->assertFalse($this->twoFactor->consumeRecoveryCode($staleUser, $code));
        $this->assertNull($user->fresh()->two_factor_recovery_codes);
    }

    public function test_challenge_is_locked_for_sixty_seconds_after_five_wrong_codes(): void
    {
        $user = $this->userWithConfirmedTwoFactor();
        RateLimiter::clear('two-factor:'.$user->id.'|127.0.0.1');
        RateLimiter::clear('two-factor-account:'.$user->id);

        $this->actingAs($user);

        foreach (range(1, 4) as $attempt) {
            $this->post('/two-factor-challenge', ['code' => '00000'.$attempt])
                ->assertSessionHasErrors('code');
        }

        // Kegagalan ke-5 menghentikan sesi pra-2FA dan mengunci akun sementara.
        $this->post('/two-factor-challenge', ['code' => '000005'])
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');
        $this->assertGuest();

        // Walau login ulang dengan sandi benar dari IP lain, challenge 2FA tetap terkunci per akun.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.55'])
            ->actingAs($user)
            ->post('/two-factor-challenge', [
                'code' => $this->twoFactor->getCurrentTotp($user->two_factor_secret),
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');

        $this->assertStringStartsWith('Terlalu banyak kode 2FA salah.', (string) session('error'));
        $this->assertGuest();
    }

    public function test_two_factor_middleware_redirects_unverified_and_allows_verified(): void
    {
        Route::middleware(['web', 'auth', 'two-factor'])->get('/_test-protected', fn () => 'ok-protected');

        $unconfirmed = User::factory()->owner()->create();
        $this->actingAs($unconfirmed)->get('/_test-protected')
            ->assertRedirect(route('two-factor.setup'));

        $confirmed = $this->userWithConfirmedTwoFactor(['email' => 'lain@nabe.coffee']);
        $this->actingAs($confirmed)->get('/_test-protected')
            ->assertRedirect(route('two-factor.login'));

        $this->withSession(['two_factor.passed' => true])
            ->get('/_test-protected')
            ->assertOk()
            ->assertSee('ok-protected');
    }

    public function test_dashboard_requires_login_and_verified_two_factor(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));

        $unconfirmed = User::factory()->owner()->create();
        $this->actingAs($unconfirmed)->get(route('admin.dashboard'))
            ->assertRedirect(route('two-factor.setup'));

        $confirmed = $this->userWithConfirmedTwoFactor();
        $this->actingAs($confirmed)->get(route('admin.dashboard'))
            ->assertRedirect(route('two-factor.login'));

        $this->withSession(['two_factor.passed' => true])
            ->get(route('admin.dashboard'))->assertOk();

        $admin = $this->userWithConfirmedTwoFactor([
            'email' => 'admin@nabe.coffee',
            'role' => 'branch_admin',
            'branch_id' => Branch::factory(),
        ]);
        $this->actingAs($admin)->withSession(['two_factor.passed' => true])
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Admin')
            ->assertDontSee('Analitik');
    }

    public function test_master_data_requires_two_factor_before_reads_and_writes(): void
    {
        $records = [
            'branches' => Branch::factory()->create(),
            'menus' => Menu::factory()->create(),
            'capacity-slots' => CapacitySlot::factory()->create(),
        ];

        $this->actingAs(User::factory()->owner()->create());
        foreach ($records as $resource => $record) {
            $this->get('/admin/'.$resource)->assertRedirect(route('two-factor.setup'));
        }

        $this->actingAs($this->userWithConfirmedTwoFactor());
        foreach ($records as $resource => $record) {
            $url = '/admin/'.$resource;
            foreach ([$url, $url.'/create', $url.'/'.$record->id, $url.'/'.$record->id.'/edit'] as $page) {
                $this->get($page)->assertRedirect(route('two-factor.login'));
            }
            $this->post($url)->assertRedirect(route('two-factor.login'));
            $this->put($url.'/'.$record->id)->assertRedirect(route('two-factor.login'));
            $this->delete($url.'/'.$record->id)->assertRedirect(route('two-factor.login'));
            $this->assertModelExists($record);
        }
    }

    public function test_owner_can_reset_branch_admin_two_factor_but_admin_cannot_reset_owner(): void
    {
        $owner = $this->userWithConfirmedTwoFactor();
        $admin = $this->userWithConfirmedTwoFactor([
            'email' => 'admin@nabe.coffee',
            'role' => 'branch_admin',
            'branch_id' => Branch::factory(),
        ]);

        $this->actingAs($owner)->withSession(['two_factor.passed' => true, 'auth.password_confirmed_at' => now()->timestamp])
            ->post(route('admin.users.reset-two-factor', $admin))
            ->assertRedirect()
            ->assertSessionHas('status');

        $admin->refresh();
        $this->assertNull($admin->two_factor_secret);
        $this->assertNull($admin->two_factor_confirmed_at);

        // Admin cabang tidak boleh me-reset 2FA owner.
        $adminConfirmed = $this->userWithConfirmedTwoFactor([
            'email' => 'admin2@nabe.coffee',
            'role' => 'branch_admin',
            'branch_id' => Branch::factory(),
        ]);
        $this->actingAs($adminConfirmed)->post(route('admin.users.reset-two-factor', $owner))
            ->assertForbidden();

        $this->assertNotNull($owner->fresh()->two_factor_secret);
    }

    public function test_password_only_owner_cannot_reset_two_factor(): void
    {
        $owner = $this->userWithConfirmedTwoFactor();
        $admin = $this->userWithConfirmedTwoFactor([
            'email' => 'admin@nabe.coffee',
            'role' => 'branch_admin',
            'branch_id' => Branch::factory(),
        ]);

        $this->post('/login', ['email' => $owner->email, 'password' => 'password-benar'])
            ->assertRedirect(route('two-factor.login'));

        foreach ([$owner, $admin] as $target) {
            $this->post(route('admin.users.reset-two-factor', $target))
                ->assertRedirect(route('two-factor.login'))
                ->assertSessionMissing('status');

            $this->assertSame($target->two_factor_secret, $target->fresh()->two_factor_secret);
            $this->assertSame($target->two_factor_recovery_codes, $target->fresh()->two_factor_recovery_codes);
            $this->assertNotNull($target->fresh()->two_factor_confirmed_at);
        }

        $this->assertNotTrue(session('two_factor.passed'));
    }

    public function test_verified_owner_cannot_reset_own_or_another_owner_two_factor(): void
    {
        $owner = $this->userWithConfirmedTwoFactor();
        $otherOwner = $this->userWithConfirmedTwoFactor(['email' => 'other-owner@nabe.coffee']);
        $this->actingAs($owner)->withSession(['two_factor.passed' => true, 'auth.password_confirmed_at' => now()->timestamp]);

        foreach ([$owner, $otherOwner] as $target) {
            $this->post(route('admin.users.reset-two-factor', $target))
                ->assertForbidden()
                ->assertSessionMissing('status');

            $this->assertSame($target->two_factor_secret, $target->fresh()->two_factor_secret);
            $this->assertSame($target->two_factor_recovery_codes, $target->fresh()->two_factor_recovery_codes);
            $this->assertNotNull($target->fresh()->two_factor_confirmed_at);
        }
    }

    public function test_guest_cannot_access_two_factor_pages(): void
    {
        $this->get('/two-factor-setup')->assertRedirect(route('login'));
        $this->get('/two-factor-challenge')->assertRedirect(route('login'));
    }

    public function test_old_auth_ui_tests_still_pass_for_authenticated_unconfirmed_pages(): void
    {
        $user = User::factory()->owner()->create();

        $this->actingAs($user)->get('/two-factor-setup')
            ->assertOk()
            ->assertSee('AKTIVASI 2FA.')
            ->assertSee('Simpan 8 Kode Cadangan Darurat');

        $confirmed = $this->userWithConfirmedTwoFactor(['email' => 'ui@nabe.coffee']);
        $this->actingAs($confirmed)->get('/two-factor-challenge')
            ->assertOk()
            ->assertSee('VERIFIKASI 2FA.')
            ->assertSee('name="code"', false)
            ->assertSee('name="recovery_code"', false)
            ->assertSee(route('logout'), false);
    }

    public function test_totp_code_cannot_be_replayed_within_window(): void
    {
        $user = $this->userWithConfirmedTwoFactor(['email' => 'replay@nabe.coffee']);
        $code = $this->twoFactor->getCurrentTotp($user->two_factor_secret);

        $this->actingAs($user)
            ->post('/two-factor-challenge', ['code' => $code])
            ->assertRedirect(route('admin.dashboard'));

        session()->forget('two_factor.passed');

        $this->actingAs($user)
            ->post('/two-factor-challenge', ['code' => $code])
            ->assertSessionHasErrors('code');
    }

    public function test_recovery_code_lockout_errors_on_recovery_code_field_and_keeps_panel_open(): void
    {
        $user = $this->userWithConfirmedTwoFactor(['email' => 'lockout-rec@nabe.coffee']);
        RateLimiter::clear('two-factor:'.$user->id.'|127.0.0.1');
        RateLimiter::clear('two-factor-account:'.$user->id);

        $this->actingAs($user);

        foreach (range(1, 4) as $attempt) {
            $this->post('/two-factor-challenge', ['recovery_code' => 'WRONG-000'.$attempt])
                ->assertSessionHasErrors('recovery_code');
        }

        // Kegagalan ke-5 menghentikan sesi pra-2FA demi keamanan.
        $this->post('/two-factor-challenge', ['recovery_code' => 'WRONG-0005'])
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');
        $this->assertGuest();

        $this->actingAs($user)
            ->post('/two-factor-challenge', ['recovery_code' => $user->two_factor_recovery_codes[0]])
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');
        $this->assertGuest();
    }

    public function test_reset_two_factor_revokes_active_sessions_and_rotates_remember_token(): void
    {
        $owner = $this->userWithConfirmedTwoFactor(['email' => 'owner-revoke@nabe.coffee']);
        $admin = $this->userWithConfirmedTwoFactor([
            'email' => 'admin-revoke@nabe.coffee',
            'role' => 'branch_admin',
            'branch_id' => Branch::factory(),
            'remember_token' => 'old-remember-token',
        ]);

        DB::table('sessions')->insert([
            'id' => 'sess-admin-1',
            'user_id' => $admin->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'phpunit',
            'payload' => base64_encode('a:0:{}'),
            'last_activity' => time(),
        ]);

        $this->actingAs($owner)
            ->withSession(['two_factor.passed' => true, 'auth.password_confirmed_at' => now()->timestamp])
            ->post(route('admin.users.reset-two-factor', $admin))
            ->assertRedirect();

        $this->assertDatabaseMissing('sessions', ['id' => 'sess-admin-1']);
        $this->assertNotSame('old-remember-token', $admin->fresh()->remember_token);
    }

    public function test_two_factor_setup_is_rate_limited_and_exposes_logout_button(): void
    {
        $user = User::factory()->owner()->create(['email' => 'setup-limit@nabe.coffee']);
        RateLimiter::clear('two-factor-setup:'.$user->id.'|127.0.0.1');
        RateLimiter::clear('two-factor-setup-account:'.$user->id);

        $this->actingAs($user)->get('/two-factor-setup')
            ->assertOk()
            ->assertSee(route('logout'), false)
            ->assertSee('[&>svg]:size-full', false);

        foreach (range(1, 4) as $attempt) {
            $this->post('/two-factor-setup', ['code' => '00000'.$attempt])
                ->assertSessionHasErrors('code');
        }

        $this->post('/two-factor-setup', ['code' => '000005'])
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');
        $this->assertStringContainsString('Terlalu banyak kode aktivasi 2FA salah', (string) session('error'));
        $this->assertGuest();
    }
}
