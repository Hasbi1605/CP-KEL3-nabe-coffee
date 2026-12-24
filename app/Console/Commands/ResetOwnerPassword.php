<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Auth\AccountService;
use App\Services\Auth\TwoFactorService;
use Illuminate\Console\Command;

class ResetOwnerPassword extends Command
{
    protected $signature = 'app:reset-owner {email} {--force : Jalankan tanpa bertanya}';

    protected $description = 'Jalan terakhir bila Owner terkunci: sandi sementara baru, akun aktif, 2FA direset';

    public function handle(AccountService $accounts, TwoFactorService $twoFactor): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $owner = User::query()->where('email', $email)->where('role', UserRole::Owner)->first();

        if ($owner === null) {
            $this->error('Tidak ada akun Owner dengan email itu.');

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm("Reset kata sandi dan 2FA untuk {$owner->email}?")) {
            $this->info('Dibatalkan.');

            return self::FAILURE;
        }

        $password = $accounts->issueTemporaryPassword($owner);
        $owner->forceFill(['disabled_at' => null])->save();
        // Sekaligus mencabut sesi dan "ingat saya".
        $twoFactor->resetForUser($owner);

        $this->line("Kata sandi sementara: {$password}");
        $this->line('Wajib diganti saat login. 2FA harus diaktifkan ulang.');

        return self::SUCCESS;
    }
}
