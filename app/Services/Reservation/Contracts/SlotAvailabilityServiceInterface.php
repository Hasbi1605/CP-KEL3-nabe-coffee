<?php

namespace App\Services\Reservation\Contracts;

interface SlotAvailabilityServiceInterface
{
    /**
     * Ambil daftar slot waktu beserta sisa kuota dan kepadatan untuk cabang & tanggal tertentu.
     *
     * @return array<int, array{
     *     time: string,
     *     label: string,
     *     max_quota: int,
     *     remaining: int,
     *     density: string,
     *     is_available: bool,
     *     is_closed: bool,
     *     is_configured: bool
     * }>
     */
    public function getSlotsForDate(int $branchId, string $date, int $guests = 1): array;

    /**
     * Periksa ketersediaan satu slot waktu tertentu.
     *
     * @return array{
     *     time: string,
     *     label: string,
     *     max_quota: int,
     *     remaining: int,
     *     density: string,
     *     is_available: bool,
     *     is_closed: bool,
     *     is_configured: bool
     * }
     */
    public function checkSlotAvailability(int $branchId, string $date, string $startTime, int $guests): array;
}
