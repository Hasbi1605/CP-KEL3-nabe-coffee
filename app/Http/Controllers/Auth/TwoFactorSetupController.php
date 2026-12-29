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

class TwoFactorSetupController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    private const SUBNET_DECAY_SECONDS = 60;

    private const ACCOUNT_DECAY_SECONDS = 900;

    public function __construct(private TwoFactorService $twoFactor) {}

    public function create(Request $request): View|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($this->twoFactor->hasConfirmedTwoFactor($user)) {
            return redirect()->intended(AuthenticatedSessionController::redirectPathFor($user))
                ->with('status', '2FA Anda sudah aktif.');
        }

        $pending = $request->session()->get('two_factor.pending');

        if (! is_array($pending) || empty($pending['secret'])) {
            $pending = $this->twoFactor->generateSetup();
            $request->session()->put('two_factor.pending', $pending);
        }

        return view('auth.two-factor-setup', [
            'secretKey' => $pending['secret'],
            'qrCodeSvg' => $this->twoFactor->qrCodeSvg($user, $pending['secret']),
            'qrCodeUrl' => null,
            'recoveryCodes' => $pending['recovery_codes'],
        ]);
    }

    /**
     * @throws ValidationException
     */
    public function store(TwoFactorCodeRequest $request, SecurityAuditLogger $audit): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($this->twoFactor->hasConfirmedTwoFactor($user)) {
            return redirect()->intended(AuthenticatedSessionController::redirectPathFor($user))
                ->with('status', '2FA Anda sudah aktif.');
        }

        $subnetKey = 'two-factor-setup:'.$user->id.'|'.ClientIp::subnetKey($request->ip());
        $accountKey = 'two-factor-setup-account:'.$user->id;

        if (
            RateLimiter::tooManyAttempts($subnetKey, self::MAX_ATTEMPTS)
            || RateLimiter::tooManyAttempts($accountKey, self::MAX_ATTEMPTS)
        ) {
            $seconds = max(RateLimiter::availableIn($subnetKey), RateLimiter::availableIn($accountKey));
            $audit->record('auth.2fa_setup_locked_out', [], level: 'warning', actor: $user, request: $request);
            $this->terminatePreTwoFactorSession($request);

            return redirect()->route('login')
                ->with('error', "Terlalu banyak kode aktivasi 2FA salah. Sesi dihentikan; coba masuk lagi dalam {$seconds} detik.");
        }

        $pending = $request->session()->get('two_factor.pending');

        if (! is_array($pending) || empty($pending['secret'])) {
            return redirect()->route('two-factor.setup')
                ->with('error', 'Sesi aktivasi 2FA telah berakhir. Silakan coba lagi.');
        }

        if (! $this->twoFactor->verifyAndConsumeTotp($user, $pending['secret'], trim((string) $request->input('code')))) {
            RateLimiter::hit($subnetKey, self::SUBNET_DECAY_SECONDS);
            $accountAttempts = RateLimiter::hit($accountKey, self::ACCOUNT_DECAY_SECONDS);
            $audit->record('auth.2fa_setup_failed', [
                'account_attempts' => $accountAttempts,
            ], level: 'warning', actor: $user, request: $request);

            if ($accountAttempts >= self::MAX_ATTEMPTS) {
                $seconds = RateLimiter::availableIn($accountKey);
                $this->terminatePreTwoFactorSession($request);

                return redirect()->route('login')
                    ->with('error', "Terlalu banyak kode aktivasi 2FA salah. Sesi dihentikan; coba masuk lagi dalam {$seconds} detik.");
            }

            throw ValidationException::withMessages([
                'code' => 'Kode konfirmasi salah. Pastikan waktu di perangkat Anda akurat.',
            ]);
        }

        RateLimiter::clear($subnetKey);
        RateLimiter::clear($accountKey);

        $user->forceFill([
            'two_factor_secret' => $pending['secret'],
            'two_factor_recovery_codes' => $this->twoFactor->hashRecoveryCodes((array) $pending['recovery_codes']),
            'two_factor_confirmed_at' => now(),
        ])->save();

        $shouldRemember = (bool) $request->session()->pull('two_factor.remember', false);
        if ($shouldRemember) {
            Auth::guard('web')->login($user, true);
        }

        $request->session()->forget('two_factor.pending');
        $request->session()->put('two_factor.passed', true);
        $request->session()->put(EnsurePasswordRecentlyConfirmed::SESSION_KEY, now()->timestamp);
        $request->session()->regenerate();

        $audit->record('auth.2fa_enabled', [
            'remembered' => $shouldRemember,
        ], actor: $user, request: $request);

        return redirect()->intended(AuthenticatedSessionController::redirectPathFor($user))
            ->with('status', '2FA berhasil diaktifkan. Simpan kode cadangan Anda di tempat yang aman.');
    }

    private function terminatePreTwoFactorSession(Request $request): void
    {
        Auth::guard('web')->logout();
        $request->session()->forget(['two_factor.passed', 'two_factor.pending', 'two_factor.remember', EnsurePasswordRecentlyConfirmed::SESSION_KEY]);
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
