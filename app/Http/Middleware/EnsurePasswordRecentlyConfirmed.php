<?php

namespace App\Http\Middleware;

use App\Services\Security\SecurityAuditLogger;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

/**
 * Step-up authentication untuk aksi sensitif Owner (kelola akun, reset sandi/2FA,
 * ubah grup/reset sesi bot WA). Mewajibkan konfirmasi kata sandi dalam 10 menit
 * terakhir agar sesi yang ditinggal terbuka tidak dapat langsung disalahgunakan.
 */
class EnsurePasswordRecentlyConfirmed
{
    public const SESSION_KEY = 'auth.password_confirmed_at';

    public const RETURN_KEY = 'auth.password_confirm_return_to';

    public const WINDOW_SECONDS = 600;

    public static function isFresh(Request $request): bool
    {
        $confirmedAt = $request->session()->get(self::SESSION_KEY);

        if (! is_int($confirmedAt)) {
            return false;
        }

        $elapsed = now()->timestamp - $confirmedAt;

        return $elapsed >= 0 && $elapsed <= self::WINDOW_SECONDS;
    }

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null) {
            return redirect()->route('login');
        }

        if (self::isFresh($request)) {
            return $next($request);
        }

        // Dukung pula pengiriman `current_password` langsung pada form aksi sensitif.
        $inlinePassword = $request->input('current_password');
        if (is_string($inlinePassword) && $inlinePassword !== '' && Hash::check($inlinePassword, (string) $user->password)) {
            $request->session()->put(self::SESSION_KEY, now()->timestamp);
            app(SecurityAuditLogger::class)->record('auth.step_up_confirmed_inline', [
                'route' => $request->route()?->getName(),
            ], actor: $user, request: $request);

            return $next($request);
        }

        app(SecurityAuditLogger::class)->record('auth.step_up_required', [
            'route' => $request->route()?->getName(),
            'method' => $request->method(),
        ], level: 'warning', actor: $user, request: $request);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Konfirmasi kata sandi diperlukan sebelum melanjutkan aksi ini.',
            ], 423);
        }

        $returnTo = self::safeAdminReturnPath($request);
        $request->session()->put(self::RETURN_KEY, $returnTo);

        return redirect()
            ->route('admin.password.confirm')
            ->with('status', 'Konfirmasi kata sandi Anda terlebih dahulu untuk melanjutkan aksi sensitif ini.');
    }

    public static function safeAdminReturnPath(Request $request): string
    {
        $previous = url()->previous();
        $parsedHost = parse_url($previous, PHP_URL_HOST);
        $parsedPath = parse_url($previous, PHP_URL_PATH);
        $parsedQuery = parse_url($previous, PHP_URL_QUERY);

        if (
            is_string($parsedHost)
            && strtolower($parsedHost) === strtolower($request->getHost())
            && is_string($parsedPath)
            && str_starts_with($parsedPath, '/admin')
            && ! str_starts_with($parsedPath, '//')
            && $parsedPath !== '/admin/confirm-password'
        ) {
            return $parsedPath.(is_string($parsedQuery) && $parsedQuery !== '' ? '?'.$parsedQuery : '');
        }

        return route('admin.dashboard', absolute: false);
    }
}
