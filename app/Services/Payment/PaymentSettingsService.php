<?php

namespace App\Services\Payment;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PaymentSettingsService
{
    private const FILE = 'cms/payment-settings.json';

    private const DEFAULTS = ['dp_required' => false, 'dp_type' => 'percent', 'dp_percent' => 30, 'dp_fixed_amount' => 50000];

    public function all(): array
    {
        $disk = Storage::disk('local');
        $data = $disk->exists(self::FILE) ? json_decode((string) $disk->get(self::FILE), true) : null;
        $values = is_array($data) ? array_intersect_key($data, self::DEFAULTS) : [];
        $merged = array_merge(self::DEFAULTS, $values);

        return $this->validator($merged)->fails() ? self::DEFAULTS : $merged;
    }

    public function get(string $key): mixed
    {
        return $this->all()[$key] ?? null;
    }

    public function update(array $content): array
    {
        try {
            return Cache::lock('cms:payment-settings', 5)->block(3, function () use ($content): array {
                $clean = array_merge($this->all(), array_intersect_key($content, self::DEFAULTS));
                $this->validator($clean)->validate();
                $clean['dp_required'] = (bool) $clean['dp_required'];
                $clean['dp_percent'] = (int) $clean['dp_percent'];
                $clean['dp_fixed_amount'] = (int) $clean['dp_fixed_amount'];
                $disk = Storage::disk('local');
                $temporary = self::FILE.'.'.Str::uuid().'.tmp';

                if (! $disk->put($temporary, json_encode($clean, JSON_PRETTY_PRINT)) || ! $disk->move($temporary, self::FILE)) {
                    $disk->delete($temporary);
                    throw ValidationException::withMessages(['settings' => 'Pengaturan pembayaran gagal disimpan.']);
                }

                return $clean;
            });
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['settings' => 'Pengaturan pembayaran sedang diperbarui. Silakan coba lagi sebentar.']);
        }
    }

    public function dpAmount(int $total): int
    {
        $settings = $this->all();
        $total = max(0, $total);

        if (! $settings['dp_required']) {
            return 0;
        }

        return min($total, $settings['dp_type'] === 'percent'
            ? (int) round($total * $settings['dp_percent'] / 100)
            : (int) $settings['dp_fixed_amount']);
    }

    private function validator(array $data): \Illuminate\Validation\Validator
    {
        return Validator::make($data, [
            'dp_required' => ['required', 'boolean'],
            'dp_type' => ['required', 'in:percent,fixed'],
            'dp_percent' => ['required', 'integer', 'min:0', 'max:100'],
            'dp_fixed_amount' => ['required', 'integer', 'min:0'],
        ], [
            'dp_required.*' => 'Pilihan wajib DP tidak valid.',
            'dp_type.*' => 'Jenis DP harus berupa persen atau nominal.',
            'dp_percent.*' => 'Persentase DP harus berupa bilangan bulat antara 0 dan 100.',
            'dp_fixed_amount.*' => 'Nominal DP harus berupa bilangan bulat yang tidak negatif.',
        ]);
    }
}
