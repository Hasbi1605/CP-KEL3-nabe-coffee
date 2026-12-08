<?php

namespace App\Policies;

use App\Models\Reservation;
use App\Models\User;

class ReservationPolicy
{
    /**
     * Owner dan Admin Cabang boleh membuka daftar reservasi.
     * Penyaringan per cabang dilakukan di controller.
     */
    public function viewAny(User $user): bool
    {
        return $user->isOwner() || ($user->isBranchAdmin() && $user->branch_id !== null);
    }

    /**
     * Owner boleh melihat semua cabang; Admin Cabang hanya cabangnya sendiri.
     */
    public function view(User $user, Reservation $reservation): bool
    {
        return $user->isOwner() || ($user->branch_id !== null && $reservation->branch_id === $user->branch_id);
    }

    /**
     * Mengubah status mengikuti aturan yang sama dengan melihat.
     */
    public function update(User $user, Reservation $reservation): bool
    {
        return $this->view($user, $reservation);
    }
}
