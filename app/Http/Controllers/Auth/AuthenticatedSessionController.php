<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureAccountActive;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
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
    public function store(LoginRequest $request): RedirectResponse
    {
        $credentials = $request->only('email', 'password');
        $throttleKey = $this->throttleKey($request);

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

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

        if (! Auth::attemptWhen($credentials, $isActive, $request->boolean('remember'))) {
            RateLimiter::hit($throttleKey, 60);

            throw ValidationException::withMessages([
                'email' => $disabled ? EnsureAccountActive::MESSAGE : 'Email atau kata sandi salah.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();
        $request->session()->forget('two_factor.passed');

        $user = Auth::user();

        // Tugas 1.5: setelah kata sandi benar, user wajib melewati 2FA
        // sebelum dianggap lolos penuh oleh middleware `two-factor`.
        if (empty($user->two_factor_secret) || $user->two_factor_confirmed_at === null) {
            return redirect()->route('two-factor.setup');
        }

        return redirect()->route('two-factor.login');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->forget(['two_factor.passed', 'two_factor.pending']);
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')
            ->with('status', 'Anda telah berhasil keluar. Sampai jumpa kembali.');
    }

    private function throttleKey(Request $request): string
    {
        $email = mb_strtolower((string) $request->input('email', ''));

        return 'login:'.$email.'|'.$request->ip();
    }
}
