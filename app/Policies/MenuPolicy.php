<?php

namespace App\Policies;

use App\Models\Menu;
use App\Models\User;

class MenuPolicy
{
    /**
     * Owner dan Admin Cabang boleh membuka daftar menu.
     * Penyaringan per cabang dilakukan di controller.
     */
    public function viewAny(User $user): bool
    {
        return $user->isOwner() || ($user->isBranchAdmin() && $user->branch_id !== null);
    }

    /**
     * Menambah, mengubah, dan menghapus menu hanya untuk Owner.
     */
    public function manage(User $user): bool
    {
        return $user->isOwner();
    }

    public function toggleAvailability(User $user, Menu $menu): bool
    {
        return $user->isOwner() || ($this->viewAny($user) && $user->branch_id === (int) $menu->branch_id);
    }
}
