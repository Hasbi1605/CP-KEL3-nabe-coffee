<?php

namespace App\View\Composers;

use App\Enums\ApplicationStatus;
use App\Enums\InquiryStatus;
use App\Models\Inquiry;
use App\Models\JobApplication;
use App\Models\Reservation;
use App\Models\User;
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
            'navCounts' => $this->navCounts($user),
        ]);
    }

    /**
     * Angka di menu samping: pekerjaan yang masih menunggu, sesuai cabang akun.
     *
     * @return array<string, int>
     */
    private function navCounts(?User $user): array
    {
        if ($user === null || (! $user->isOwner() && $user->branch_id === null)) {
            return [];
        }

        return [
            'reservasi' => Reservation::query()->needsAction()
                ->when(! $user->isOwner(), fn ($query) => $query->where('branch_id', $user->branch_id))
                ->count(),
            'kerjasama' => Inquiry::query()->visibleTo($user)->where('status', InquiryStatus::New)->count(),
            'karier' => JobApplication::query()->visibleTo($user)->where('status', ApplicationStatus::New)->count(),
        ];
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
