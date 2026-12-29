<?php

namespace App\Rules;

use App\Services\Security\TurnstileService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ValidTurnstile implements ValidationRule
{
    /**
     * Pastikan aturan tetap dijalankan walau kolom cf-turnstile-response kosong/tidak dikirim.
     */
    public bool $implicit = true;

    public function __construct(
        private readonly ?string $ip = null,
        private readonly ?string $action = null,
        private readonly ?string $hostname = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $service = app(TurnstileService::class);

        if (! $service->isEnabled()) {
            return;
        }

        $token = is_string($value) ? $value : null;

        if (! $service->verify($token, $this->ip, $this->action, $this->hostname)) {
            $fail('Verifikasi keamanan gagal atau kedaluwarsa. Muat ulang halaman lalu coba lagi.');
        }
    }
}
