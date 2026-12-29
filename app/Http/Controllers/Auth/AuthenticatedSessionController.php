<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureAccountActive;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Services\Security\SecurityAuditLogger;
use App\Support\ClientIp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    private const MAX_SUBNET_ATTEMPTS = 5;

    private const MAX_ACCOUNT_ATTEMPTS = 10;

    private const SUBNET_DECAY_SECONDS = 60;

    private const ACCOUNT_DECAY_SECONDS = 900;

    /**
     * Tujuan setelah login sesuai peran user.
     *
     * Setelah dashboard admin (2.1) tersedia, Owner dan Admin Cabang
     * yang sudah lolos 2FA masuk ke dashboard. Fallback beranda hanya
     * dipakai untuk peran yang tidak dikenal.
     */
    public static function redirectPathFor(?object $user): string
    {
        return match ($user->role ?? null) {
            UserRole::Owner, UserRole::BranchAdmin => route('admin.dashboard'),
            UserRole::Owner->value, UserRole::BranchAdmin->value => route('admin.dashboard'),
            default => route('home'),
        };
    }

    public function create(): View|RedirectResponse
    {
        if (Auth::check()) {
            // Pengguna yang sudah login tidak perlu kembali ke intended lama
            // (mis. beranda publik dari sesi sebelumnya); langsung ke tujuan
            // perannya. Middleware auth/2FA di route tujuan tetap berlaku.
            return redirect(self::redirectPathFor(Auth::user()));
        }

        return view('auth.login');
    }

    /**
     * @throws ValidationException
     */
    public function store(LoginRequest $request, SecurityAuditLogger $audit): RedirectResponse
    {
        $credentials = $request->only('email', 'password');
        $email = mb_strtolower(trim((string) $request->input('email', '')));
        $subnetKey = $this->subnetThrottleKey($email, $request->ip());
        $accountKey = $this->accountThrottleKey($email);

        $subnetLimited = RateLimiter::tooManyAttempts($subnetKey, self::MAX_SUBNET_ATTEMPTS);
        $accountLimited = RateLimiter::tooManyAttempts($accountKey, self::MAX_ACCOUNT_ATTEMPTS);

        if ($subnetLimited || $accountLimited) {
            $seconds = max(
                $subnetLimited ? RateLimiter::availableIn($subnetKey) : 0,
                $accountLimited ? RateLimiter::availableIn($accountKey) : 0,
            );
            $audit->record('auth.login_throttled', ['target_email' => $email], level: 'warning', request: $request);

            throw ValidationException::withMessages([
                'email' => "Terlalu banyak percobaan login. Coba lagi dalam {$seconds} detik.",
            ]);
        }

        // Callback hanya jalan setelah kata sandi benar, jadi status nonaktif
        // tidak bocor kepada yang salah sandi.
        $disabled = false;
        $isActive = function (User $user) use (&$disabled): bool {
            $disabled = $user->disabled_at !== null;

            return ! $disabled;
        };

        // Cookie persisten remember_me sengaja TIDAK diterbitkan pada tahap sandi:
        // preferensi disimpan sementara di sesi lalu baru diaktifkan setelah 2FA lolos.
        if (! Auth::attemptWhen($credentials, $isActive, false)) {
            RateLimiter::hit($subnetKey, self::SUBNET_DECAY_SECONDS);
            RateLimiter::hit($accountKey, self::ACCOUNT_DECAY_SECONDS);
            $audit->record('auth.login_failed', [
                'target_email' => $email,
                'account_disabled' => $disabled,
            ], level: 'warning', request: $request);

            throw ValidationException::withMessages([
                'email' => $disabled ? EnsureAccountActive::MESSAGE : 'Email atau kata sandi salah.',
            ]);
        }

        RateLimiter::clear($subnetKey);
        RateLimiter::clear($accountKey);
        $request->session()->regenerate();
        $request->session()->forget(['two_factor.passed', 'auth.password_confirmed_at']);
        $request->session()->put('two_factor.remember', $request->boolean('remember'));

        $user = Auth::user();
        $audit->record('auth.login_password_verified', [
            'remember_requested' => $request->boolean('remember'),
        ], actor: $user, request: $request);

        // Tugas 1.5: setelah kata sandi benar, user wajib melewati 2FA
        // sebelum dianggap lolos penuh oleh middleware `two-factor`.
        if (empty($user->two_factor_secret) || $user->two_factor_confirmed_at === null) {
            return redirect()->route('two-factor.setup');
        }

        return redirect()->route('two-factor.login');
    }

    public function destroy(Request $request, SecurityAuditLogger $audit): RedirectResponse
    {
        $user = $request->user();
        $audit->record('auth.logout', [], actor: $user, request: $request);

        Auth::guard('web')->logout();

        $request->session()->forget(['two_factor.passed', 'two_factor.pending', 'two_factor.remember', 'auth.password_confirmed_at']);
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')
            ->with('status', 'Anda telah berhasil keluar. Sampai jumpa kembali.');
    }

    private function subnetThrottleKey(string $email, ?string $ip): string
    {
        return 'login:'.$email.'|'.ClientIp::subnetKey($ip);
    }

    private function accountThrottleKey(string $email): string
    {
        return 'login-account:'.hash('sha256', $email);
    }
}
