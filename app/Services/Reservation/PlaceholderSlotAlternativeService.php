<?php

namespace App\Services\Reservation;

use App\Services\Reservation\Contracts\SlotAlternativeServiceInterface;

class PlaceholderSlotAlternativeService implements SlotAlternativeServiceInterface
{
    public function getAlternatives(int $branchId, string $date, string $startTime, int $guests): array
    {
        // Boundary untuk modul 4.3 (algoritma 3 alternatif saat kuota penuh).
        // Sengaja dikembalikan kosong agar 4.3 dapat di-bind tanpa mengubah controller atau Blade.
        return [];
    }
}
