<?php

namespace App\Policies;

use App\Models\JobApplication;
use App\Models\User;

class JobApplicationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isOwner() || ($user->isBranchAdmin() && $user->branch_id !== null);
    }

    public function view(User $user, JobApplication $application): bool
    {
        return $application->opening !== null && $user->can('view', $application->opening);
    }

    public function update(User $user, JobApplication $application): bool
    {
        return $this->view($user, $application);
    }

    /** Berisi data pribadi pelamar, jadi hanya Owner yang boleh menghapus. */
    public function delete(User $user, JobApplication $application): bool
    {
        return $user->isOwner();
    }
}
