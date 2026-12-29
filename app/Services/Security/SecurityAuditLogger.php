<?php

namespace App\Services\Security;

use App\Models\User;
use App\Support\ClientIp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Pencatat kejadian keamanan terstruktur ke kanal harian khusus `security`
 * (storage/logs/security-YYYY-MM-DD.log, izin 0600, retensi 90 hari).
 *
 * Seluruh kunci sensitif (kata sandi, token, kode 2FA/cadangan, secret)
 * disaring otomatis sebelum ditulis agar tidak pernah bocor ke log.
 */
class SecurityAuditLogger
{
    /** @var list<string> */
    private const REDACTED_KEYS = [
        'password',
        'current_password',
        'new_password',
        'password_confirmation',
        'temporary_password',
        'secret',
        'two_factor_secret',
        'recovery_code',
        'recovery_codes',
        'two_factor_recovery_codes',
        'code',
        'token',
        'remember_token',
        'authorization',
        'cookie',
    ];

    /**
     * @param  array<string, mixed>  $context
     */
    public function record(string $event, array $context = [], string $level = 'info', ?User $actor = null, ?Request $request = null): void
    {
        try {
            $req = $request ?? (app()->bound('request') ? request() : null);
            $resolvedActor = $actor ?? ($req?->user() instanceof User ? $req->user() : null);

            $payload = array_merge([
                'event' => $event,
                'actor_id' => $resolvedActor?->id,
                'actor_email' => $resolvedActor?->email,
                'actor_role' => $resolvedActor?->role?->value,
                'ip' => $req?->ip(),
                'subnet' => ClientIp::subnetKey($req?->ip()),
                'user_agent' => $req !== null ? Str::limit((string) $req->userAgent(), 200) : null,
            ], $this->sanitize($context));

            Log::channel('security')->log($level, $event, $payload);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    private function sanitize(array $data): array
    {
        $sanitized = [];

        foreach ($data as $key => $value) {
            $lowerKey = is_string($key) ? strtolower($key) : '';

            if ($lowerKey !== '' && $this->isSensitiveKey($lowerKey)) {
                $sanitized[$key] = '[REDACTED]';

                continue;
            }

            if (is_array($value)) {
                $sanitized[$key] = $this->sanitize($value);
            } elseif (is_string($value)) {
                $sanitized[$key] = Str::limit($value, 300);
            } else {
                $sanitized[$key] = $value;
            }
        }

        return $sanitized;
    }

    private function isSensitiveKey(string $lowerKey): bool
    {
        if (in_array($lowerKey, self::REDACTED_KEYS, true)) {
            return true;
        }

        foreach (['password', 'secret', 'token', 'recovery_code'] as $needle) {
            if (str_contains($lowerKey, $needle)) {
                return true;
            }
        }

        return false;
    }
}
