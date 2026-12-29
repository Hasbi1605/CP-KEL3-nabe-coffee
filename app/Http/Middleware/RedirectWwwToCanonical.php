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

        if (is_string($appHost) && $appHost !== '' && ! str_starts_with(strtolower($appHost), 'www.')) {
            if (strtolower($request->getHost()) === 'www.'.strtolower($appHost)) {
                $requestUri = $request->getRequestUri();

                return redirect()->away($appUrl.'/'.ltrim($requestUri, '/'), 301);
            }
        }

        // Normalisasi URL duplikat (/index.php/... dan trailing slash non-root) khusus GET/HEAD.
        if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
            $rawUri = (string) ($request->server->get('REQUEST_URI') ?: $request->getRequestUri());
            $path = (string) (parse_url($rawUri, PHP_URL_PATH) ?? '/');
            $query = parse_url($rawUri, PHP_URL_QUERY);
            $normalizedPath = $path;

            if ($normalizedPath === '/index.php') {
                $normalizedPath = '/';
            } elseif (str_starts_with($normalizedPath, '/index.php/')) {
                $normalizedPath = substr($normalizedPath, strlen('/index.php')) ?: '/';
            }

            if ($normalizedPath !== '/' && str_ends_with($normalizedPath, '/')) {
                $normalizedPath = rtrim($normalizedPath, '/') ?: '/';
            }

            if ($normalizedPath !== $path) {
                $target = $normalizedPath.(is_string($query) && $query !== '' ? '?'.$query : '');

                return redirect($target, 301);
            }
        }

        return $next($request);
    }
}
