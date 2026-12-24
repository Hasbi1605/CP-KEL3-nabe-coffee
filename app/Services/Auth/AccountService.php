<?php

namespace App\Services\Auth;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AccountService
{
    // Tanpa 0/O dan 1/l/I supaya tidak salah baca saat disalin tangan.
    private const PASSWORD_ALPHABET = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private const PASSWORD_LENGTH = 14;

    /**
     * @param  array{name: string, email: string, role: string, branch_id: int|string|null}  $data
     * @return array{0: User, 1: string} akun baru dan kata sandi sementaranya
     */
    public function create(array $data): array
    {
        $password = $this->temporaryPassword();
        $user = new User;
        $user->forceFill($data + ['password' => $password, 'must_change_password' => true])->save();

        return [$user, $password];
    }

    /**
     * @param  array{name: string, email: string, role: string, branch_id: int|string|null}  $data
     */
    public function update(User $actor, User $user, array $data): void
    {
        DB::transaction(function () use ($actor, $user, $data): void {
            [$target, $otherOwners] = $this->lock($user);
            $target->forceFill($data);
            $accessChanged = $target->isDirty(['role', 'branch_id']);

            if ($target->isDirty('role') && $target->role !== UserRole::Owner) {
                $this->refuseSelf($actor, $target, 'Anda tidak bisa menurunkan peran akun sendiri.');

                if ($target->disabled_at === null && $otherOwners === 0) {
                    $this->refuse('Harus ada minimal satu Owner aktif.');
                }
            }

            $target->save();

            if ($accessChanged) {
                $this->revokeAccess($target);
            }
        });
    }

    public function deactivate(User $actor, User $user): void
    {
        DB::transaction(function () use ($actor, $user): void {
            [$target, $otherOwners] = $this->lock($user);
            $this->refuseSelf($actor, $target, 'Anda tidak bisa menonaktifkan akun sendiri.');

            if ($target->isOwner() && $otherOwners === 0) {
                $this->refuse('Harus ada minimal satu Owner aktif.');
            }

            $target->forceFill(['disabled_at' => $target->disabled_at ?? now()])->save();
            $this->revokeAccess($target);
        });
    }

    public function activate(User $user): void
    {
        $user->forceFill(['disabled_at' => null])->save();
    }

    public function resetPassword(User $actor, User $user): string
    {
        return DB::transaction(function () use ($actor, $user): string {
            [$target] = $this->lock($user);
            $this->refuseSelf($actor, $target, 'Ganti kata sandi Anda sendiri di halaman Akun saya.');
            $password = $this->issueTemporaryPassword($target);
            $this->revokeAccess($target);

            return $password;
        });
    }

    public function issueTemporaryPassword(User $user): string
    {
        $password = $this->temporaryPassword();
        $user->forceFill(['password' => $password, 'must_change_password' => true])->save();

        return $password;
    }

    public function changeOwnPassword(User $user, string $password, string $keepSessionId): void
    {
        $user->forceFill(['password' => $password, 'must_change_password' => false])->save();
        $this->revokeAccess($user, $keepSessionId);
    }

    /**
     * Cabut sesi dan "ingat saya" agar perangkat lain tidak tetap masuk.
     */
    private function revokeAccess(User $user, ?string $keepSessionId = null): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->save();

        if (Schema::hasTable('sessions')) {
            DB::table('sessions')
                ->where('user_id', $user->id)
                ->when($keepSessionId !== null, fn ($query) => $query->where('id', '!=', $keepSessionId))
                ->delete();
        }
    }

    /**
     * Kunci semua Owner aktif lalu akun target (harus di dalam transaksi).
     *
     * @return array{0: User, 1: int} akun target dan jumlah Owner aktif selain dia
     */
    private function lock(User $user): array
    {
        $ownerIds = User::query()->where('role', UserRole::Owner)->whereNull('disabled_at')
            ->orderBy('id')->lockForUpdate()->pluck('id');
        $target = User::query()->lockForUpdate()->findOrFail($user->id);

        return [$target, $ownerIds->reject(fn ($id) => (int) $id === $target->id)->count()];
    }

    private function refuseSelf(User $actor, User $target, string $message): void
    {
        if ($actor->is($target)) {
            $this->refuse($message);
        }
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['account' => $message]);
    }

    private function temporaryPassword(): string
    {
        $last = strlen(self::PASSWORD_ALPHABET) - 1;

        return implode('', array_map(
            fn () => self::PASSWORD_ALPHABET[random_int(0, $last)],
            range(1, self::PASSWORD_LENGTH),
        ));
    }
}
