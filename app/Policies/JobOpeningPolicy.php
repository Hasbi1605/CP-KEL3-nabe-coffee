<?php

namespace App\Policies;

use App\Models\JobOpening;
use App\Models\User;

/** Karier dikelola terpusat: lowongan dan lamaran hanya untuk Owner. */
class JobOpeningPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isOwner();
    }

    public function create(User $user): bool
    {
        return $user->isOwner();
    }

    /** Aturannya sama dengan JobOpening::scopeVisibleTo(). */
    public function view(User $user, JobOpening $opening): bool
    {
        return $user->isOwner();
    }

    public function update(User $user, JobOpening $opening): bool
    {
        return $user->isOwner();
    }

    public function delete(User $user, JobOpening $opening): bool
    {
        return $user->isOwner();
    }
}
