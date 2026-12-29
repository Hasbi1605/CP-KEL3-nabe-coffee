<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsurePasswordRecentlyConfirmed;
use App\Http\Requests\Auth\TwoFactorCodeRequest;
use App\Models\User;
use App\Services\Auth\TwoFactorService;
use App\Services\Security\SecurityAuditLogger;
use App\Support\ClientIp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TwoFactorChallengeController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    private const SUBNET_DECAY_SECONDS = 60;

    private const ACCOUNT_DECAY_SECONDS = 900;

    public function __construct(private TwoFactorService $twoFactor) {}

    public function create(Request $request): View|RedirectResponse
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user === null) {
            return redirect()->route('login');
        }

        if (! $this->twoFactor->hasConfirmedTwoFactor($user)) {
            return redirect()->route('two-factor.setup');
        }

        if ($request->session()->get('two_factor.passed') === true) {
            return redirect()->intended(AuthenticatedSessionController::redirectPathFor($user));
        }

        return view('auth.two-factor-challenge');
    }

    /**
     * @throws ValidationException
     */
    public function store(TwoFactorCodeRequest $request, SecurityAuditLogger $audit): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $subnetKey = 'two-factor:'.$user->id.'|'.ClientIp::subnetKey($request->ip());
        $accountKey = 'two-factor-account:'.$user->id;

        $code = trim((string) $request->input('code', ''));
        $recoveryCode = trim((string) $request->input('recovery_code', ''));
        $field = $code !== '' ? 'code' : 'recovery_code';

        if (
            RateLimiter::tooManyAttempts($subnetKey, self::MAX_ATTEMPTS)
            || RateLimiter::tooManyAttempts($accountKey, self::MAX_ATTEMPTS)
        ) {
            $seconds = max(RateLimiter::availableIn($subnetKey), RateLimiter::availableIn($accountKey));
            $audit->record('auth.2fa_locked_out', ['method' => $field], level: 'warning', actor: $user, request: $request);
            $this->terminatePreTwoFactorSession($request);

            return redirect()->route('login')
                ->with('error', "Terlalu banyak kode 2FA salah. Sesi dihentikan demi keamanan; coba masuk lagi dalam {$seconds} detik.");
        }

        $valid = $code !== ''
            ? $this->twoFactor->verifyAndConsumeTotp($user, $user->two_factor_secret, $code)
            : $this->twoFactor->consumeRecoveryCode($user, $recoveryCode);

        if (! $valid) {
            RateLimiter::hit($subnetKey, self::SUBNET_DECAY_SECONDS);
            $accountAttempts = RateLimiter::hit($accountKey, self::ACCOUNT_DECAY_SECONDS);
            $audit->record('auth.2fa_failed', [
                'method' => $field,
                'account_attempts' => $accountAttempts,
            ], level: 'warning', actor: $user, request: $request);

            // Hentikan sesi pra-2FA setelah 5 kegagalan per akun (lintas IP) agar brute-force TOTP terputus.
            if ($accountAttempts >= self::MAX_ATTEMPTS) {
                $seconds = RateLimiter::availableIn($accountKey);
                $audit->record('auth.2fa_session_terminated', ['method' => $field], level: 'warning', actor: $user, request: $request);
                $this->terminatePreTwoFactorSession($request);

                return redirect()->route('login')
                    ->with('error', "Terlalu banyak kode 2FA salah. Sesi dihentikan demi keamanan; coba masuk lagi dalam {$seconds} detik.");
            }

            $message = $code !== ''
                ? 'Kode autentikasi salah.'
                : 'Kode cadangan salah atau sudah dipakai.';

            throw ValidationException::withMessages([$field => $message]);
        }

        RateLimiter::clear($subnetKey);
        RateLimiter::clear($accountKey);

        $shouldRemember = (bool) $request->session()->pull('two_factor.remember', false);
        if ($shouldRemember) {
            Auth::guard('web')->login($user, true);
        }

        $request->session()->put('two_factor.passed', true);
        $request->session()->put(EnsurePasswordRecentlyConfirmed::SESSION_KEY, now()->timestamp);
        $request->session()->regenerate();

        $audit->record('auth.2fa_passed', [
            'method' => $field,
            'remembered' => $shouldRemember,
        ], actor: $user, request: $request);

        return redirect()->intended(AuthenticatedSessionController::redirectPathFor($user))
            ->with('status', 'Verifikasi 2FA berhasil. Selamat datang kembali.');
    }

    private function terminatePreTwoFactorSession(Request $request): void
    {
        Auth::guard('web')->logout();
        $request->session()->forget(['two_factor.passed', 'two_factor.pending', 'two_factor.remember', EnsurePasswordRecentlyConfirmed::SESSION_KEY]);
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
