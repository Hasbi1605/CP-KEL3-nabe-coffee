<?php

namespace App\Services\Reservation\Contracts;

interface ReservationCreatorInterface
{
    /**
     * Buat reservasi berstatus pending dan kembalikan data tiket ringkasan.
     *
     * @param  array<string, mixed>  $data
     * @param  bool  $notifyAfterResponse  kirim kabar ke cabang dan pelanggan setelah halaman tiket dibalas
     * @return array<string, mixed>
     */
    public function createPending(array $data, bool $notifyAfterResponse = false): array;
}
