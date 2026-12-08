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
     * Alternatif dari service 4.3 (`alternativesForFullSlot`) dipetakan ke
     * bentuk ringkas yang dipakai form reservasi: maks. 3 pilihan dengan
     * sisa kuota yang masih cukup untuk jumlah tamu. Bila tidak ada
     * alternatif pada hari yang dipilih (atau seluruh slot hari ini sudah
     * lewat), cari slot yang tersedia pada 7 hari berikutnya.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAlternatives(int $branchId, string $date, string $startTime, int $guests): array
    {
        $guests = max(1, $guests);

        $selectedSlot = null;
        if (trim($startTime) !== '') {
            $selectedSlot = CapacitySlot::query()
                ->where('branch_id', $branchId)
                ->whereDate('date', $date)
                ->where('start_time', $this->normalizeStartTime($startTime))
                ->first();
        }

        $result = [];

        if ($selectedSlot !== null) {
            $payload = $this->alternativeService->alternativesForFullSlot($selectedSlot, $guests);
            $candidateIds = collect($payload['alternatives'] ?? [])
                ->filter(fn (array $item): bool => ($item['remaining_quota'] ?? 0) >= $guests)
                ->pluck('slot_id')
                ->filter()
                ->values()
                ->all();

            $candidatesById = $candidateIds !== []
                ? CapacitySlot::query()->with('branch')->whereIn('id', $candidateIds)->get()->keyBy('id')
                : collect();

            foreach ($payload['alternatives'] ?? [] as $item) {
                if (($item['remaining_quota'] ?? 0) < $guests) {
                    continue;
                }

                $candidate = $candidatesById->get($item['slot_id'] ?? null);

                if ($candidate === null) {
                    continue;
                }

                $result[] = $this->toAlternativeArray(
                    $candidate,
                    (string) ($item['title'] ?? 'Alternatif tersedia'),
                    (int) ($item['remaining_quota'] ?? 0)
                );

                if (count($result) >= 3) {
                    return $result;
                }
            }
        }

        if ($result !== []) {
            return $result;
        }

        // Fallback lintas-hari: cari slot pertama yang masih cukup pada
        // hari-hari berikutnya (hingga 7 hari ke depan) agar tidak mengarang data.
        $baseNextDate = Carbon::parse($date)->addDay();
        $today = today();
        $startNextDate = $baseNextDate->greaterThan($today) ? $baseNextDate->toDateString() : $today->toDateString();
        $endNextDate = Carbon::parse($startNextDate)->addDays(6)->toDateString();
        $todayString = $today->toDateString();
        $nowTime = now()->format('H:i:s');

        $upcomingSlots = CapacitySlot::query()
            ->with('branch')
            ->where('branch_id', $branchId)
            ->whereDate('date', '>=', $startNextDate)
            ->whereDate('date', '<=', $endNextDate)
            ->orderBy('date')
            ->orderBy('start_time')
            ->get();

        $pickedDates = [];
        $secondarySlots = [];
        foreach ($upcomingSlots as $slot) {
            $slotDate = Carbon::parse($slot->date)->toDateString();

            if ($slotDate === $todayString && (string) $slot->start_time <= $nowTime) {
                continue;
            }

            if (isset($pickedDates[$slotDate])) {
                $secondarySlots[] = $slot;

                continue;
            }

            $remaining = $this->remainingFor($slot);
            if ($remaining < $guests) {
                continue;
            }

            $pickedDates[$slotDate] = true;
            $result[] = $this->toAlternativeArray($slot, 'Hari lain di cabang yang sama', $remaining);

            if (count($result) >= 3) {
                break;
            }
        }

        // Jika kurang dari 3 tanggal mendatang yang tersedia, lengkapi hingga 3
        // pilihan dari jam lain pada tanggal mendatang yang sama.
        if (count($result) < 3) {
            foreach ($secondarySlots as $slot) {
                $remaining = $this->remainingFor($slot);
                if ($remaining < $guests) {
                    continue;
                }

                $result[] = $this->toAlternativeArray($slot, 'Hari lain di cabang yang sama', $remaining);

                if (count($result) >= 3) {
                    break;
                }
            }
        }

        return $result;
    }

    private function remainingFor(CapacitySlot $slot): int
    {
        // Konsisten dengan SlotAvailabilityService (PRD BR-2):
        // sisa = kuota admin - tamu terbooked (pending + confirmed + rescheduled) - estimasi walk-in.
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
    private function toAlternativeArray(CapacitySlot $slot, string $title, ?int $remaining = null): array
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
            'remaining' => $remaining ?? $this->remainingFor($slot),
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
