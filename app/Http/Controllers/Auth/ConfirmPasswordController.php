<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsurePasswordRecentlyConfirmed;
use App\Services\Security\SecurityAuditLogger;
use App\Support\ClientIp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ConfirmPasswordController extends Controller
{
    public function show(Request $request): View
    {
        if (! $request->session()->has(EnsurePasswordRecentlyConfirmed::RETURN_KEY)) {
            $request->session()->put(
                EnsurePasswordRecentlyConfirmed::RETURN_KEY,
                EnsurePasswordRecentlyConfirmed::safeAdminReturnPath($request),
            );
        }

        return view('auth.confirm-password');
    }

    /**
     * @throws ValidationException
     */
    public function store(Request $request, SecurityAuditLogger $audit): RedirectResponse
    {
        $user = $request->user();
        $subnetKey = 'confirm-password:'.$user->id.'|'.ClientIp::subnetKey($request->ip());
        $accountKey = 'confirm-password-account:'.$user->id;

        $subnetLimited = RateLimiter::tooManyAttempts($subnetKey, 5);
        $accountLimited = RateLimiter::tooManyAttempts($accountKey, 10);

        if ($subnetLimited || $accountLimited) {
            $seconds = max(
                $subnetLimited ? RateLimiter::availableIn($subnetKey) : 0,
                $accountLimited ? RateLimiter::availableIn($accountKey) : 0,
            );
            $audit->record('auth.step_up_throttled', [], level: 'warning', actor: $user, request: $request);

            throw ValidationException::withMessages([
                'current_password' => "Terlalu banyak percobaan konfirmasi kata sandi. Coba lagi dalam {$seconds} detik.",
            ]);
        }

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
        ], [
            'current_password.required' => 'Kata sandi saat ini wajib diisi.',
        ]);

        if (! Hash::check((string) $validated['current_password'], (string) $user->password)) {
            RateLimiter::hit($subnetKey, 60);
            RateLimiter::hit($accountKey, 900);
            $audit->record('auth.step_up_failed', [], level: 'warning', actor: $user, request: $request);

            throw ValidationException::withMessages([
                'current_password' => 'Kata sandi saat ini salah.',
            ]);
        }

        RateLimiter::clear($subnetKey);
        RateLimiter::clear($accountKey);

        $request->session()->put(EnsurePasswordRecentlyConfirmed::SESSION_KEY, now()->timestamp);
        $audit->record('auth.step_up_confirmed', [], actor: $user, request: $request);

        $returnTo = (string) $request->session()->pull(
            EnsurePasswordRecentlyConfirmed::RETURN_KEY,
            route('admin.dashboard', absolute: false),
        );

        // Pastikan tujuan selalu path internal /admin yang aman.
        if (! str_starts_with($returnTo, '/admin') || str_starts_with($returnTo, '//')) {
            $returnTo = route('admin.dashboard', absolute: false);
        }

        return redirect()->to($returnTo)
            ->with('status', 'Kata sandi terkonfirmasi. Anda dapat melanjutkan aksi sensitif dalam 10 menit ke depan.');
    }
}
