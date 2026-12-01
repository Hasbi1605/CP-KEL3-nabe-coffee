<?php

namespace App\Services\Reservation\Contracts;

interface SlotAlternativeServiceInterface
{
    /**
     * Ambil rekomendasi alternatif saat slot pilihan penuh (boundary untuk modul 4.3).
     *
     * @return array<int, array{
     *     title: string,
     *     branch_id: int,
     *     branch_name: string,
     *     date: string,
     *     time: string,
     *     label: string,
     *     remaining: int
     * }>
     */
    public function getAlternatives(int $branchId, string $date, string $startTime, int $guests): array;
}
