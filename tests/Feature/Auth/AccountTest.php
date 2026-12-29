<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\Auth\TwoFactorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    private const DISABLED = 'Akun ini dinonaktifkan. Hubungi Owner.';

    private function account(array $overrides = []): User
    {
        $setup = app(TwoFactorService::class)->generateSetup();

        return User::factory()->branchAdmin()->create($overrides + [
            'password' => 'sandi-lama-123',
            'two_factor_secret' => $setup['secret'],
            'two_factor_recovery_codes' => $setup['recovery_codes'],
            'two_factor_confirmed_at' => now(),
        ]);
    }

    private function verified(User $user): static
    {
        return $this->actingAs($user)->withSession(['two_factor.passed' => true]);
    }

    private function sessionRow(User $user, string $id): void
    {
        DB::table('sessions')->insert([
            'id' => $id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time(),
        ]);
    }

    public function test_akun_nonaktif_tidak_bisa_login_dan_sandi_salah_tetap_pesan_umum(): void
    {
        $user = $this->account(['disabled_at' => now()]);

        $this->post('/login', ['email' => $user->email, 'password' => 'salah'])
            ->assertSessionHasErrors(['email' => 'Email atau kata sandi salah.']);
        $this->post('/login', ['email' => $user->email, 'password' => 'sandi-lama-123'])
            ->assertSessionHasErrors(['email' => self::DISABLED]);
        $this->assertGuest();

        $this->get('/login')->assertSee('Lupa kata sandi? Minta Owner meresetnya.');
    }

    public function test_sesi_akun_yang_dinonaktifkan_dikeluarkan_dari_semua_halaman(): void
    {
        $user = $this->account(['disabled_at' => now()]);

        foreach ([route('admin.dashboard'), route('admin.account.edit'), route('two-factor.login'), route('two-factor.setup')] as $url) {
            $this->verified($user)->get($url)
                ->assertRedirect(route('login'))
                ->assertSessionHas('error', self::DISABLED);
            $this->assertGuest();
        }
    }

    public function test_cookie_ingat_saya_tidak_memasukkan_akun_nonaktif(): void
    {
        // Token sengaja tidak diputar: middleware tetap harus menolak.
        $user = $this->account(['disabled_at' => now(), 'remember_token' => 'token-ingat']);

        $this->withCookie(Auth::guard('web')->getRecallerName(), $user->id.'|token-ingat|'.$user->password)
            ->get(route('admin.dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', self::DISABLED);
        $this->assertGuest();
    }

    public function test_sandi_sementara_wajib_diganti_setelah_2fa(): void
    {
        $user = $this->account(['must_change_password' => true]);

        $this->post('/login', ['email' => $user->email, 'password' => 'sandi-lama-123'])
            ->assertRedirect(route('two-factor.login'));
        $this->post('/two-factor-challenge', ['recovery_code' => $user->two_factor_recovery_codes[0]]);

        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.account.edit'));
        $this->get(route('admin.reservations.index'))->assertRedirect(route('admin.account.edit'));
        $this->post(route('admin.account.recovery-codes'), ['current_password' => 'sandi-lama-123'])
            ->assertRedirect(route('admin.account.edit'));
        $this->get(route('admin.account.edit'))->assertOk()->assertSee('kata sandi sementara');

        $this->put(route('admin.account.password'), [
            'current_password' => 'sandi-lama-123', 'password' => 'sandi-baru-456', 'password_confirmation' => 'sandi-baru-456',
        ])->assertSessionHasNoErrors();

        $this->assertFalse($user->fresh()->must_change_password);
        $this->get(route('admin.dashboard'))->assertOk();
    }

    public function test_logout_tetap_bisa_saat_wajib_ganti_sandi(): void
    {
        $this->verified($this->account(['must_change_password' => true]))
            ->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_ganti_sandi_menjaga_sesi_ini_dan_mencabut_yang_lain(): void
    {
        config(['session.driver' => 'database']);
        $user = $this->account(['remember_token' => 'lama']);
        $other = $this->account();
        $this->sessionRow($user, str_repeat('a', 40));
        $this->sessionRow($other, str_repeat('b', 40));

        $this->verified($user)->put(route('admin.account.password'), [
            'current_password' => 'sandi-lama-123', 'password' => 'sandi-baru-456', 'password_confirmation' => 'sandi-baru-456',
        ])->assertRedirect(route('admin.account.edit'))->assertSessionHas('success');

        $this->assertTrue(Hash::check('sandi-baru-456', $user->fresh()->password));
        $this->assertNotSame('lama', $user->fresh()->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => str_repeat('a', 40)]);
        $this->assertDatabaseHas('sessions', ['id' => session()->getId(), 'user_id' => $user->id]);
        $this->assertDatabaseHas('sessions', ['id' => str_repeat('b', 40)]);
        $this->assertAuthenticatedAs($user);
    }

    public function test_validasi_ganti_sandi_dan_pembatasan_percobaan(): void
    {
        $this->verified($this->account());
        $put = fn (string $current, string $new, ?string $confirm = null) => $this->put(route('admin.account.password'), [
            'current_password' => $current, 'password' => $new, 'password_confirmation' => $confirm ?? $new,
        ]);

        $put('salah', 'sandi-baru-456')->assertSessionHasErrors('current_password');
        $put('sandi-lama-123', 'pendek')->assertSessionHasErrors('password');
        $put('sandi-lama-123', 'sandi-lama-123')->assertSessionHasErrors('password');
        $put('sandi-lama-123', 'sandi-baru-456', 'beda-sekali-789')->assertSessionHasErrors('password');
        $put('salah', 'sandi-baru-456');
        $put('sandi-lama-123', 'sandi-baru-456')->assertTooManyRequests();
    }

    public function test_kode_cadangan_baru_tampil_sekali_dan_kode_lama_hangus(): void
    {
        $user = $this->account();
        $old = $user->two_factor_recovery_codes;
        $this->verified($user);

        $this->post(route('admin.account.recovery-codes'), ['current_password' => 'salah'])
            ->assertSessionHasErrorsIn('recovery', 'current_password');
        $this->assertSame($old, $user->fresh()->two_factor_recovery_codes);

        $this->post(route('admin.account.recovery-codes'), ['current_password' => 'sandi-lama-123'])
            ->assertRedirect(route('admin.account.edit'));
        $new = session('recovery_codes');
        $storedHashes = $user->fresh()->two_factor_recovery_codes;

        $this->assertCount(8, $new);
        $this->assertCount(8, $storedHashes);
        $this->assertEmpty(array_intersect($old, $new));
        $this->assertStringStartsWith('$2y$', $storedHashes[0]);
        $this->assertNotContains($new[0], $storedHashes);
        $this->get(route('admin.account.edit'))->assertSee($new[0]);
        $this->get(route('admin.account.edit'))->assertDontSee($new[0]);
        $this->assertFalse(app(TwoFactorService::class)->consumeRecoveryCode($user->fresh(), $old[0]));
        $this->assertTrue(app(TwoFactorService::class)->consumeRecoveryCode($user->fresh(), $new[0]));
    }

    public function test_perintah_reset_owner(): void
    {
        $owner = $this->account([
            'role' => 'owner', 'branch_id' => null, 'email' => 'owner@nabe.coffee',
            'disabled_at' => now(), 'remember_token' => 'lama',
        ]);
        $this->sessionRow($owner, 'sesi-owner');

        $this->artisan('app:reset-owner', ['email' => 'owner@nabe.coffee'])
            ->expectsConfirmation('Reset kata sandi dan 2FA untuk owner@nabe.coffee?', 'no')
            ->assertFailed();
        $this->assertNotNull($owner->fresh()->disabled_at);

        $this->artisan('app:reset-owner', ['email' => 'Owner@Nabe.Coffee', '--force' => true])
            ->expectsOutputToContain('Kata sandi sementara:')
            ->assertSuccessful();

        $owner->refresh();
        $this->assertNull($owner->disabled_at);
        $this->assertTrue($owner->must_change_password);
        $this->assertNull($owner->two_factor_confirmed_at);
        $this->assertFalse(Hash::check('sandi-lama-123', $owner->password));
        $this->assertNotSame('lama', $owner->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'sesi-owner']);
    }

    public function test_perintah_reset_owner_menolak_selain_owner(): void
    {
        $admin = $this->account();

        $this->artisan('app:reset-owner', ['email' => $admin->email, '--force' => true])->assertFailed();
        $this->artisan('app:reset-owner', ['email' => 'tidak-ada@nabe.coffee', '--force' => true])->assertFailed();

        $this->assertTrue(Hash::check('sandi-lama-123', $admin->fresh()->password));
    }
}
