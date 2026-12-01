<?php

namespace App\Services\Reservation;

use App\Models\CapacitySlot;
use App\Services\Reservation\Contracts\SlotAlternativeServiceInterface;
use App\Services\SlotAlternativeService;

class SlotAlternativeServiceAdapter implements SlotAlternativeServiceInterface
{
    public function __construct(
        private readonly SlotAlternativeService $alternativeService,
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

        if ($selectedSlot === null) {
            return [];
        }

        $result = $this->alternativeService->alternativesForFullSlot($selectedSlot, $guests);

        return collect($result['alternatives'])
            ->map(fn (array $alternative): array => [
                'title' => $alternative['title'],
                'branch_id' => (int) $alternative['branch_id'],
                'branch_name' => $alternative['branch_name'],
                'date' => $alternative['date'],
                'time' => $alternative['start_time'],
                'label' => str_replace(':', '.', $alternative['start_time']).' - '.str_replace(':', '.', $alternative['end_time']),
                'remaining' => (int) $alternative['remaining_quota'],
            ])
            ->values()
            ->all();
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
