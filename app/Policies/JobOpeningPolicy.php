<?php

namespace App\Policies;

use App\Models\JobOpening;
use App\Models\User;

class JobOpeningPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isOwner() || ($user->isBranchAdmin() && $user->branch_id !== null);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    /** Aturannya sama dengan JobOpening::scopeVisibleTo(). */
    public function view(User $user, JobOpening $opening): bool
    {
        return $user->isOwner() || (
            $user->isBranchAdmin() && $user->branch_id !== null && $opening->branch_id === $user->branch_id
        );
    }

    public function update(User $user, JobOpening $opening): bool
    {
        return $this->view($user, $opening);
    }

    public function delete(User $user, JobOpening $opening): bool
    {
        return $this->view($user, $opening);
    }
}
