<?php

namespace App\Services\Auth;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PragmaRX\Google2FALaravel\Facade as Google2FA;

class TwoFactorService
{
    public const RECOVERY_CODE_COUNT = 8;

    /**
     * @return array{secret: string, recovery_codes: list<string>}
     */
    public function generateSetup(): array
    {
        return [
            'secret' => Google2FA::generateSecretKey(),
            'recovery_codes' => $this->generateRecoveryCodes(),
        ];
    }

    /**
     * @return list<string>
     */
    public function generateRecoveryCodes(): array
    {
        return Collection::times(self::RECOVERY_CODE_COUNT, fn () => Str::upper(Str::random(4)).'-'.Str::upper(Str::random(4)))
            ->all();
    }

    public function qrCodeSvg(User $user, string $secret): string
    {
        $url = Google2FA::getQRCodeUrl(config('app.name', 'Nabe Coffee'), $user->email, $secret);
        $renderer = new ImageRenderer(new RendererStyle(192, 0), new SvgImageBackEnd);

        return (new Writer($renderer))->writeString($url);
    }

    public function verifyTotp(?string $secret, string $code): bool
    {
        if ($secret === null || $secret === '' || ! preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        return Google2FA::verifyKey($secret, $code);
    }

    /**
     * Verifikasi TOTP sekaligus mencegah replay kode yang sama dalam window 90 detik.
     */
    public function verifyAndConsumeTotp(User $user, ?string $secret, string $code): bool
    {
        $normalizedCode = trim($code);

        if (! $this->verifyTotp($secret, $normalizedCode)) {
            return false;
        }

        $replayKey = 'two-factor-replay:'.$user->id.':'.hash('sha256', $secret.':'.$normalizedCode);

        return Cache::add($replayKey, true, 90);
    }

    public function getCurrentTotp(?string $secret): ?string
    {
        if ($secret === null || $secret === '') {
            return null;
        }

        return Google2FA::getCurrentOtp($secret);
    }

    /**
     * Pakai satu recovery code; kode yang sudah dipakai dibuang.
     */
    public function consumeRecoveryCode(User $user, string $code): bool
    {
        return $user->getConnection()->transaction(function () use ($user, $code): bool {
            // Reload under a row lock so stale requests cannot reuse consumed codes.
            $currentUser = $user->newQuery()->lockForUpdate()->findOrFail($user->getKey());
            $codes = collect($currentUser->two_factor_recovery_codes ?? []);
            $normalized = Str::upper(trim($code));
            $index = $codes->search(fn (string $saved) => hash_equals(Str::upper($saved), $normalized));

            if ($index === false) {
                return false;
            }

            $codes->forget($index);
            $currentUser->forceFill(['two_factor_recovery_codes' => $codes->values()->all()])->save();

            return true;
        });
    }

    public function resetForUser(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'remember_token' => Str::random(60),
        ])->save();

        // Cabut seluruh sesi aktif target agar perangkat lama tidak tetap
        // masuk setelah 2FA di-reset oleh Owner.
        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }
    }

    public function hasConfirmedTwoFactor(User $user): bool
    {
        return ! empty($user->two_factor_secret) && $user->two_factor_confirmed_at !== null;
    }
}
