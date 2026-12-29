<?php

namespace App\Services\Security;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Verifikasi server-side Cloudflare Turnstile (mode Managed).
 *
 * - Nonaktif secara bersih bila TURNSTILE_ENABLED=false (pengembangan lokal / uji otomatis).
 * - Fail-closed bila TURNSTILE_ENABLED=true tetapi TURNSTILE_SECRET_KEY kosong.
 * - Memeriksa success, hostname, action (bila diminta), dan menolak replay token.
 */
class TurnstileService
{
    private const REPLAY_TTL_MINUTES = 10;

    public function isEnabled(): bool
    {
        return (bool) config('services.turnstile.enabled', false);
    }

    public function siteKey(): string
    {
        return trim((string) config('services.turnstile.site_key', ''));
    }

    public function verify(
        ?string $token,
        ?string $ip = null,
        ?string $expectedAction = null,
        ?string $expectedHostname = null,
    ): bool {
        if (! $this->isEnabled()) {
            return true;
        }

        $secret = trim((string) config('services.turnstile.secret_key', ''));
        if ($secret === '') {
            Log::error('Turnstile diaktifkan tetapi TURNSTILE_SECRET_KEY belum diatur; permintaan ditolak (fail-closed).');

            return false;
        }

        $cleanToken = trim((string) $token);
        if ($cleanToken === '' || strlen($cleanToken) > 2048) {
            return false;
        }

        $replayKey = 'turnstile:used:'.hash('sha256', $cleanToken);
        if (Cache::has($replayKey)) {
            return false;
        }

        $verifyUrl = (string) config('services.turnstile.verify_url', 'https://challenges.cloudflare.com/turnstile/v0/siteverify');
        $timeout = max(1.0, (float) config('services.turnstile.timeout', 4.0));

        $payload = [
            'secret' => $secret,
            'response' => $cleanToken,
        ];

        if (is_string($ip) && trim($ip) !== '') {
            $payload['remoteip'] = trim($ip);
        }

        try {
            $response = Http::asForm()
                ->timeout($timeout)
                ->post($verifyUrl, $payload);
        } catch (Throwable $e) {
            Log::warning('Verifikasi Turnstile gagal menghubungi Cloudflare.', [
                'exception' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $response->successful()) {
            return false;
        }

        $body = $response->json();
        if (! is_array($body) || ($body['success'] ?? false) !== true) {
            return false;
        }

        $expectedHost = strtolower(trim((string) ($expectedHostname ?? parse_url((string) config('app.url', ''), PHP_URL_HOST))));
        if ($expectedHost !== '') {
            $actualHost = strtolower(trim((string) ($body['hostname'] ?? '')));
            if ($actualHost === '' || $actualHost !== $expectedHost) {
                return false;
            }
        }

        if ($expectedAction !== null && $expectedAction !== '') {
            $actualAction = trim((string) ($body['action'] ?? ''));
            if ($actualAction !== $expectedAction) {
                return false;
            }
        }

        // Klaim token secara atomik agar permintaan paralel tidak bisa memakai token yang sama.
        if (! Cache::add($replayKey, true, now()->addMinutes(self::REPLAY_TTL_MINUTES))) {
            return false;
        }

        return true;
    }
}
