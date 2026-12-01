<?php

namespace App\Services\Reservation\Contracts;

interface ReservationCreatorInterface
{
    /**
     * Buat reservasi berstatus pending dan kembalikan data tiket ringkasan.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function createPending(array $data): array;
}
