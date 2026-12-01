<?php

namespace App\Services\Reservation;

use App\Models\CapacitySlot;
use App\Services\Reservation\Contracts\SlotAvailabilityServiceInterface;
use Illuminate\Support\Facades\Schema;

class SlotAvailabilityService implements SlotAvailabilityServiceInterface
{
    /**
     * Jam standar Nabe Coffee apabila admin belum mengonfigurasi slot pada tanggal tersebut.
     *
     * @var array<int, string>
     */
    private const DEFAULT_TIMES = ['09:00', '11:00', '14:00', '16:00', '19:00', '20:00'];

    private const FALLBACK_QUOTA = 20;

    public function getSlotsForDate(int $branchId, string $date, int $guests = 1): array
    {
        $guests = max(1, $guests);

        if (! Schema::hasTable('capacity_slots')) {
            return $this->buildFallbackSlots($guests);
        }

        $slots = CapacitySlot::query()
            ->where('branch_id', $branchId)
            ->whereDate('date', $date)
            ->orderBy('start_time')
            ->get();

        if ($slots->isEmpty()) {
            return $this->buildFallbackSlots($guests);
        }

        return $slots->map(function (CapacitySlot $slot) use ($guests): array {
            $maxQuota = max(0, (int) $slot->max_quota);
            $walkIn = max(0, (int) $slot->estimated_walk_in);
            $remaining = max(0, $maxQuota - $walkIn);
            $time = $this->normalizeTime((string) $slot->start_time);

            return [
                'time' => $time,
                'label' => str_replace(':', '.', $time),
                'max_quota' => $maxQuota,
                'remaining' => $remaining,
                'density' => $this->resolveDensity($maxQuota, $remaining),
                'is_available' => $remaining >= $guests,
                'is_configured' => true,
            ];
        })->values()->all();
    }

    public function checkSlotAvailability(int $branchId, string $date, string $startTime, int $guests): array
    {
        $normalizedTime = $this->normalizeTime($startTime);
        $slots = $this->getSlotsForDate($branchId, $date, $guests);

        foreach ($slots as $slot) {
            if ($slot['time'] === $normalizedTime) {
                return $slot;
            }
        }

        return [
            'time' => $normalizedTime,
            'label' => str_replace(':', '.', $normalizedTime),
            'max_quota' => 0,
            'remaining' => 0,
            'density' => 'Penuh',
            'is_available' => false,
            'is_configured' => true,
        ];
    }

    /**
     * @return array<int, array{
     *     time: string,
     *     label: string,
     *     max_quota: int,
     *     remaining: int,
     *     density: string,
     *     is_available: bool,
     *     is_configured: bool
     * }>
     */
    private function buildFallbackSlots(int $guests): array
    {
        return array_map(function (string $time) use ($guests): array {
            $remaining = self::FALLBACK_QUOTA;

            return [
                'time' => $time,
                'label' => str_replace(':', '.', $time),
                'max_quota' => self::FALLBACK_QUOTA,
                'remaining' => $remaining,
                'density' => $this->resolveDensity(self::FALLBACK_QUOTA, $remaining),
                'is_available' => $remaining >= $guests,
                'is_configured' => false,
            ];
        }, self::DEFAULT_TIMES);
    }

    private function resolveDensity(int $maxQuota, int $remaining): string
    {
        if ($remaining <= 0 || $maxQuota <= 0) {
            return 'Penuh';
        }

        $usedRatio = ($maxQuota - $remaining) / $maxQuota;

        if ($usedRatio > 0.7) {
            return 'Ramai';
        }

        if ($usedRatio > 0.4) {
            return 'Sedang';
        }

        return 'Sepi';
    }

    private function normalizeTime(string $time): string
    {
        $clean = str_replace('.', ':', trim($time));

        if (preg_match('/^(\d{2}:\d{2})/', $clean, $matches)) {
            return $matches[1];
        }

        return $clean;
    }
}
