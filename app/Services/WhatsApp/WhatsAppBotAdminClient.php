<?php

namespace App\Services\WhatsApp;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Klien internal Laravel -> whatsapp-service (loopback) khusus panel Owner.
 * Timeout dibuat pendek agar worker PHP tidak pernah tertahan bila service Node mati.
 */
class WhatsAppBotAdminClient
{
    private const CONNECT_TIMEOUT_SECONDS = 1.5;

    private const READ_TIMEOUT_SECONDS = 2.0;

    private const RECONNECT_TIMEOUT_SECONDS = 5.0;

    private const RESET_TIMEOUT_SECONDS = 8.0;

    /**
     * @return array{
     *   reachable: bool,
     *   enabled: bool,
     *   connected: bool,
     *   state: string,
     *   has_qr: bool,
     *   qr_updated_at: string|null,
     *   phone: string|null,
     *   admin_group_jid: string|null,
     *   last_error: string|null,
     *   error: string|null
     * }
     */
    public function status(): array
    {
        if (! $this->hasSecret()) {
            return $this->unreachable('Secret gateway WhatsApp (WHATSAPP_GATEWAY_SECRET) belum diisi di server.');
        }

        try {
            $response = $this->http()->get($this->url('/status'));
        } catch (ConnectionException) {
            return $this->unreachable('Service Bot WhatsApp tidak berjalan atau belum dapat dihubungi.');
        }

        if (! $response->successful() || $response->json('ok') !== true) {
            return $this->unreachable($this->friendlyHttpError($response->status(), $response->json('error')));
        }

        return [
            'reachable' => true,
            'enabled' => (bool) $response->json('enabled', false),
            'connected' => (bool) $response->json('connected', false),
            'state' => (string) $response->json('state', 'disconnected'),
            'has_qr' => (bool) $response->json('hasQr', false),
            'qr_updated_at' => is_string($response->json('qrUpdatedAt')) ? $response->json('qrUpdatedAt') : null,
            'phone' => is_string($response->json('phone')) ? $response->json('phone') : null,
            'admin_group_jid' => is_string($response->json('adminGroupJid')) ? $response->json('adminGroupJid') : null,
            'last_error' => is_string($response->json('lastError')) ? $response->json('lastError') : null,
            'error' => null,
        ];
    }

    /**
     * @return array{reachable: bool, state: string, qr: string|null, updated_at: string|null, error: string|null}
     */
    public function qr(): array
    {
        if (! $this->hasSecret()) {
            return ['reachable' => false, 'state' => 'unreachable', 'qr' => null, 'updated_at' => null, 'error' => 'Secret gateway belum diisi.'];
        }

        try {
            $response = $this->http()->get($this->url('/qr'));
        } catch (ConnectionException) {
            return ['reachable' => false, 'state' => 'unreachable', 'qr' => null, 'updated_at' => null, 'error' => 'Service Bot WhatsApp tidak berjalan.'];
        }

        if (! $response->successful() || $response->json('ok') !== true) {
            return [
                'reachable' => false,
                'state' => 'unreachable',
                'qr' => null,
                'updated_at' => null,
                'error' => $this->friendlyHttpError($response->status(), $response->json('error')),
            ];
        }

        $rawQr = $response->json('qr');

        return [
            'reachable' => true,
            'state' => (string) $response->json('state', 'disconnected'),
            'qr' => is_string($rawQr) && trim($rawQr) !== '' ? $rawQr : null,
            'updated_at' => is_string($response->json('updatedAt')) ? $response->json('updatedAt') : null,
            'error' => null,
        ];
    }

    /**
     * @return array{ok: bool, groups: list<array{jid: string, subject: string}>, error: string|null}
     */
    public function groups(): array
    {
        if (! $this->hasSecret()) {
            return ['ok' => false, 'groups' => [], 'error' => 'Secret gateway belum diisi.'];
        }

        try {
            $response = $this->http(3.0)->get($this->url('/groups'));
        } catch (ConnectionException) {
            return ['ok' => false, 'groups' => [], 'error' => 'Service Bot WhatsApp tidak berjalan.'];
        }

        if (! $response->successful() || $response->json('ok') !== true) {
            return [
                'ok' => false,
                'groups' => [],
                'error' => $this->friendlyHttpError($response->status(), $response->json('error')),
            ];
        }

        $rawGroups = $response->json('groups');
        $groups = [];
        if (is_array($rawGroups)) {
            foreach ($rawGroups as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $jid = trim((string) ($item['jid'] ?? ''));
                if ($jid === '' || preg_match(WhatsAppBotSettingsService::GROUP_JID_PATTERN, $jid) !== 1) {
                    continue;
                }
                $groups[] = [
                    'jid' => $jid,
                    'subject' => trim((string) ($item['subject'] ?? '')) ?: '(Grup tanpa nama)',
                ];
            }
        }

        return ['ok' => true, 'groups' => $groups, 'error' => null];
    }

    /**
     * @return array{ok: bool, error: string|null}
     */
    public function reconnect(): array
    {
        return $this->postAction('/reconnect', self::RECONNECT_TIMEOUT_SECONDS);
    }

    /**
     * @return array{ok: bool, logged_out: bool, error: string|null}
     */
    public function resetSession(): array
    {
        if (! $this->hasSecret()) {
            return ['ok' => false, 'logged_out' => false, 'error' => 'Secret gateway belum diisi.'];
        }

        try {
            $response = $this->http(self::RESET_TIMEOUT_SECONDS)->post($this->url('/reset-session'));
        } catch (ConnectionException) {
            return ['ok' => false, 'logged_out' => false, 'error' => 'Service Bot WhatsApp tidak berjalan atau belum merespons.'];
        }

        if (! $response->successful() || $response->json('ok') !== true) {
            return [
                'ok' => false,
                'logged_out' => false,
                'error' => $this->friendlyHttpError($response->status(), $response->json('error')),
            ];
        }

        return [
            'ok' => true,
            'logged_out' => (bool) $response->json('loggedOut', true),
            'error' => null,
        ];
    }

    /**
     * @return array{ok: bool, error: string|null}
     */
    public function syncAdminGroup(?string $jid): array
    {
        if (! $this->hasSecret()) {
            return ['ok' => false, 'error' => 'Secret gateway belum diisi.'];
        }

        try {
            $response = $this->http()->put($this->url('/admin-group'), [
                'admin_group_jid' => $jid !== null && trim($jid) !== '' ? trim($jid) : null,
            ]);
        } catch (ConnectionException) {
            return ['ok' => false, 'error' => 'Service Bot WhatsApp sedang tidak berjalan.'];
        }

        if (! $response->successful() || $response->json('ok') !== true) {
            return ['ok' => false, 'error' => $this->friendlyHttpError($response->status(), $response->json('error'))];
        }

        return ['ok' => true, 'error' => null];
    }

    /**
     * Render string QR Baileys menjadi SVG lokal menggunakan bacon-qr-code (tanpa layanan luar).
     */
    public function renderQrSvg(string $qrString): string
    {
        $renderer = new ImageRenderer(new RendererStyle(240, 2), new SvgImageBackEnd);

        return (new Writer($renderer))->writeString($qrString);
    }

    /**
     * @return array{ok: bool, error: string|null}
     */
    private function postAction(string $path, float $timeout): array
    {
        if (! $this->hasSecret()) {
            return ['ok' => false, 'error' => 'Secret gateway belum diisi.'];
        }

        try {
            $response = $this->http($timeout)->post($this->url($path));
        } catch (ConnectionException) {
            return ['ok' => false, 'error' => 'Service Bot WhatsApp tidak berjalan atau belum merespons.'];
        }

        if (! $response->successful() || $response->json('ok') !== true) {
            return ['ok' => false, 'error' => $this->friendlyHttpError($response->status(), $response->json('error'))];
        }

        return ['ok' => true, 'error' => null];
    }

    private function http(float $timeout = self::READ_TIMEOUT_SECONDS): PendingRequest
    {
        return Http::connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
            ->timeout($timeout)
            ->acceptJson()
            ->withHeader('X-WhatsApp-Secret', (string) config('services.whatsapp.secret', ''));
    }

    private function hasSecret(): bool
    {
        return trim((string) config('services.whatsapp.secret', '')) !== '';
    }

    private function url(string $path): string
    {
        return rtrim((string) config('services.whatsapp.gateway_url', 'http://127.0.0.1:3001'), '/').$path;
    }

    /**
     * @return array{
     *   reachable: bool,
     *   enabled: bool,
     *   connected: bool,
     *   state: string,
     *   has_qr: bool,
     *   qr_updated_at: string|null,
     *   phone: string|null,
     *   admin_group_jid: string|null,
     *   last_error: string|null,
     *   error: string|null
     * }
     */
    private function unreachable(string $message): array
    {
        return [
            'reachable' => false,
            'enabled' => false,
            'connected' => false,
            'state' => 'unreachable',
            'has_qr' => false,
            'qr_updated_at' => null,
            'phone' => null,
            'admin_group_jid' => null,
            'last_error' => null,
            'error' => $message,
        ];
    }

    private function friendlyHttpError(int $status, mixed $code): string
    {
        $errorCode = is_string($code) ? $code : '';

        return match ($errorCode) {
            'unauthorized' => 'Secret gateway WhatsApp tidak cocok antara Laravel dan service Node.',
            'secret_not_configured' => 'Service Bot WhatsApp belum memiliki WHATSAPP_SECRET.',
            'gateway_disabled' => 'Mode Baileys masih nonaktif di service Node (BAILEYS_ENABLED=false).',
            'gateway_not_connected' => 'Bot WhatsApp belum terhubung.',
            'operation_in_progress' => 'Operasi koneksi lain sedang berjalan. Tunggu beberapa detik lalu coba lagi.',
            'personal_recipient_forbidden' => 'Nomor pribadi ditolak. Hanya grup WhatsApp (@g.us) yang diizinkan.',
            'invalid_group_jid' => 'Format JID grup WhatsApp tidak valid.',
            default => "Service Bot WhatsApp mengembalikan error (HTTP {$status}).",
        };
    }
}
