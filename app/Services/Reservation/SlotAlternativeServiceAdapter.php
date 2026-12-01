<?php

namespace App\Services\Reservation;

use App\Models\CapacitySlot;
use App\Services\QuotaService;
use App\Services\Reservation\Contracts\SlotAlternativeServiceInterface;
use App\Services\SlotAlternativeService;
use Carbon\Carbon;

class SlotAlternativeServiceAdapter implements SlotAlternativeServiceInterface
{
    public function __construct(
        private readonly SlotAlternativeService $alternativeService,
        private readonly QuotaService $quotaService,
    ) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getAlternatives(int $branchId, string $date, string $startTime, int $guests): array
    {
        $guests = max(1, $guests);

        $selectedSlot = CapacitySlot::query()
            ->where('branch_id', $branchId)
            ->whereDate('date', $date)
            ->where('start_time', $this->normalizeStartTime($startTime))
            ->first();

        $candidates = $selectedSlot !== null
            ? $this->alternativeService->getAlternativesForSlot($selectedSlot, $guests)
            : $this->alternativeService->getAlternatives($branchId, $date, $guests);

        $result = [];

        foreach ($candidates as $slot) {
            if ($this->remainingFor($slot) < $guests) {
                continue;
            }

            $result[] = $this->toAlternativeArray($slot, 'Jam lain di cabang yang sama');

            if (count($result) >= 3) {
                return $result;
            }
        }

        foreach ($this->alternativeService->getAlternativeDays($branchId, $date, $guests, 3) as $day) {
            foreach ($day['slots'] as $slotData) {
                $slot = CapacitySlot::query()->find($slotData['id']);

                if ($slot === null || $this->remainingFor($slot) < $guests) {
                    continue;
                }

                $result[] = $this->toAlternativeArray($slot, 'Hari lain di cabang yang sama');
                break;
            }

            if (count($result) >= 3) {
                break;
            }
        }

        return $result;
    }

    private function remainingFor(CapacitySlot $slot): int
    {
        // Konsisten dengan SlotAvailabilityService (PRD BR-2):
        // sisa = kuota admin - tamu terbooked (pending + confirmed) - estimasi walk-in.
        return max(
            0,
            (int) $slot->max_quota
                - $this->quotaService->bookedGuests($slot)
                - max(0, (int) $slot->estimated_walk_in)
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function toAlternativeArray(CapacitySlot $slot, string $title): array
    {
        $time = substr((string) $slot->start_time, 0, 5);
        $endTime = substr((string) $slot->end_time, 0, 5);

        return [
            'title' => $title,
            'branch_id' => (int) $slot->branch_id,
            'branch_name' => $slot->branch?->name ?? 'Nabe Coffee',
            'date' => Carbon::parse($slot->date)->toDateString(),
            'time' => $time,
            'label' => str_replace(':', '.', $time).' - '.str_replace(':', '.', $endTime),
            'remaining' => $this->remainingFor($slot),
        ];
    }

    private function normalizeStartTime(string $time): string
    {
        $clean = str_replace('.', ':', trim($time));

        if (preg_match('/^(\d{2}:\d{2})$/', $clean)) {
            return $clean.':00';
        }

        return $clean;
    }
}
