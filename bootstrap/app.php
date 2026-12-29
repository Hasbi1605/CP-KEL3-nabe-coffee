<?php

use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsureOwner;
use App\Http\Middleware\EnsurePasswordRecentlyConfirmed;
use App\Http\Middleware\EnsureTwoFactorVerified;
use App\Http\Middleware\EnsureUserRole;
use App\Http\Middleware\PreventPageCaching;
use App\Http\Middleware\RedirectWwwToCanonical;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        $middleware->append(RedirectWwwToCanonical::class);
        $middleware->web(append: [PreventPageCaching::class, EnsureAccountActive::class]);

        // Percayai reverse proxy lokal (Nginx / cloudflared) agar HTTPS & IP klien terbaca benar.
        // HEADER_X_FORWARDED_HOST sengaja tidak dipercaya agar header luar tidak bisa meracuni URL/email.
        $middleware->trustProxies(
            at: ['127.0.0.1', '::1'],
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO
        );

        // Di produksi hanya terima host resmi APP_URL (+ www.<host> untuk redirect 301)
        // serta loopback internal (webhook WA & healthcheck).
        $middleware->trustHosts(at: static function (): array {
            $hosts = ['^127\.0\.0\.1$', '^localhost$'];
            $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);

            if (is_string($appHost) && $appHost !== '') {
                $escaped = preg_quote($appHost, '/');
                $hosts[] = '^'.$escaped.'$';
                if (! str_starts_with(strtolower($appHost), 'www.')) {
                    $hosts[] = '^www\.'.$escaped.'$';
                }
            }

            return array_values(array_unique($hosts));
        }, subdomains: false);

        $middleware->alias([
            'owner' => EnsureOwner::class,
            'role' => EnsureUserRole::class,
            'two-factor' => EnsureTwoFactorVerified::class,
            'password.confirmed' => EnsurePasswordRecentlyConfirmed::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
