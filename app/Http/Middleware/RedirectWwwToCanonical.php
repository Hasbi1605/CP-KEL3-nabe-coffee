<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mengarahkan host www.<domain> secara permanen (301) ke host kanonis APP_URL
 * agar cookie sesi & CSRF tidak terpecah antara www dan apex domain.
 */
class RedirectWwwToCanonical
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $appUrl = rtrim(trim((string) config('app.url', '')), '/');
        $appHost = parse_url($appUrl, PHP_URL_HOST);

        if (! is_string($appHost) || $appHost === '' || str_starts_with(strtolower($appHost), 'www.')) {
            return $next($request);
        }

        if (strtolower($request->getHost()) === 'www.'.strtolower($appHost)) {
            $requestUri = $request->getRequestUri();

            return redirect()->away($appUrl.'/'.ltrim($requestUri, '/'), 301);
        }

        return $next($request);
    }
}
