<?php

namespace App\Policies;

use App\Models\BranchClosure;
use App\Models\User;

class BranchClosurePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isOwner() || ($user->isBranchAdmin() && $user->branch_id !== null);
    }

    /**
     * Owner boleh menutup cabang mana pun; Admin Cabang hanya cabangnya sendiri.
     */
    public function create(User $user, int $branchId): bool
    {
        return $user->isOwner() || ($this->viewAny($user) && $user->branch_id === $branchId);
    }

    public function delete(User $user, BranchClosure $closure): bool
    {
        return $this->create($user, $closure->branch_id);
    }
}
