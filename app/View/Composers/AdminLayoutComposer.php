<?php

namespace App\View\Composers;

use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AdminLayoutComposer
{
    public function compose(View $view): void
    {
        $user = Auth::user();

        if ($user !== null) {
            $isOwner = $user->isOwner();

            if (! $isOwner) {
                $user->loadMissing('branch');
            }

            $role = $isOwner ? 'owner' : 'branch';
            $userName = trim((string) $user->name) ?: 'Pengguna';
            $branchName = $isOwner
                ? 'Semua cabang'
                : ($user->branch?->name ?? 'Cabang belum terhubung');
        } else {
            $role = 'branch';
            $userName = 'Pengguna';
            $branchName = '-';
        }

        $view->with([
            'role' => $role,
            'userName' => $userName,
            'branchName' => $branchName,
            'initials' => $this->initialsFor($userName),
        ]);
    }

    private function initialsFor(string $name): string
    {
        $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY);

        if ($words === false || $words === []) {
            return 'PG';
        }

        if (count($words) >= 2) {
            return mb_strtoupper(
                mb_substr($words[0], 0, 1).mb_substr($words[1], 0, 1)
            );
        }

        return mb_strtoupper(mb_substr($words[0], 0, 2));
    }
}

