<?php

namespace App\Services\Reservation;

use App\Models\CapacitySlot;
use App\Services\QuotaService;
use App\Services\Reservation\Contracts\SlotAvailabilityServiceInterface;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

class SlotAvailabilityService implements SlotAvailabilityServiceInterface
{
    public function __construct(
        private readonly QuotaService $quotaService,
    ) {}

    public function getSlotsForDate(int $branchId, string $date, int $guests = 1): array
    {
        $guests = max(1, $guests);

        if (! Schema::hasTable('capacity_slots')) {
            return [];
        }

        try {
            $parsedDate = Carbon::parse($date)->startOfDay();
        } catch (\Throwable) {
            return [];
        }

        if ($parsedDate->lt(today())) {
            return [];
        }

        $normalizedDate = $parsedDate->toDateString();
        $isToday = $parsedDate->isToday();
        $nowTime = now()->format('H:i:s');

        $slots = CapacitySlot::query()
            ->where('branch_id', $branchId)
            ->whereDate('date', $normalizedDate)
            ->when($isToday, fn ($query) => $query->where('start_time', '>', $nowTime))
            ->orderBy('start_time')
            ->get();

        if ($slots->isEmpty()) {
            return [];
        }

        return $slots->map(function (CapacitySlot $slot) use ($guests): array {
            $maxQuota = max(0, (int) $slot->max_quota);

            // Delegasi ke QuotaService 4.1 (PRD BR-2): sisa = kuota admin
            // - tamu terbooked (pending + confirmed + rescheduled) - estimasi walk-in.
            $remaining = (int) $this->quotaService->checkAvailability($slot)['remaining_quota'];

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
            'is_configured' => $slots !== [],
        ];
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
