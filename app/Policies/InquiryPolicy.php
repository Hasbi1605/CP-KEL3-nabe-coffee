<?php

namespace App\Policies;

use App\Enums\InquiryType;
use App\Models\Inquiry;
use App\Models\User;

class InquiryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isOwner() || ($user->isBranchAdmin() && $user->branch_id !== null);
    }

    /** Aturannya sama dengan Inquiry::scopeVisibleTo(). */
    public function view(User $user, Inquiry $inquiry): bool
    {
        return $user->isOwner() || (
            $user->isBranchAdmin()
            && $inquiry->type === InquiryType::Proposal
            && $user->branch_id !== null
            && $inquiry->branch_id === $user->branch_id
        );
    }

    public function update(User $user, Inquiry $inquiry): bool
    {
        return $this->view($user, $inquiry);
    }

    /** Berisi data pribadi pengaju, jadi hanya Owner yang boleh menghapus. */
    public function delete(User $user, Inquiry $inquiry): bool
    {
        return $user->isOwner();
    }
}
