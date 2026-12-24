<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\CapacitySlot;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class SlotAlternativeService
{
    public function __construct(private readonly QuotaService $quotaService) {}

    /**
     * Tiga alternatif terurut saat slot pilihan penuh (PRD UC-2):
     * 1) jam terdekat di cabang yang sama pada tanggal yang sama;
     * 2) cabang lain terdekat menurut urutan data cabang pada jam yang sama;
     * 3) jam tersepi yang masih tersedia pada tanggal yang sama.
     *
     * Hanya slot dengan sisa kuota yang benar-benar mencukupi jumlah tamu
     * yang ditawarkan. Bila tidak ada alternatif, daftar kosong dan pesan
     * penjelasan dikembalikan untuk ditampilkan form reservasi (4.2).
     *
     * @return array{
     *     alternatives: list<array{
     *         type: string,
     *         title: string,
     *         slot_id: int,
     *         branch_id: int,
     *         branch_name: string,
     *         date: string,
     *         start_time: string,
     *         end_time: string,
     *         remaining_quota: int,
     *         density: float,
     *         label: string
     *     }>,
     *     message: string|null
     * }
     */
    public function alternativesForFullSlot(
        CapacitySlot $requestedSlot,
        int $guestCount,
        bool $sameBranchOnly = false,
        ?int $excludeSlotId = null,
    ): array {
        $guestCount = max(1, $guestCount);
        $date = Carbon::parse($requestedSlot->date)->format('Y-m-d');
        $isToday = $date === today()->format('Y-m-d');
        $nowTime = now()->format('H:i:s');

        $slots = CapacitySlot::query()
            ->with('branch')
            ->whereDate('date', $date)
            ->where('id', '!=', $requestedSlot->id)
            ->when($excludeSlotId !== null, fn ($query) => $query->where('id', '!=', $excludeSlotId))
            ->when($sameBranchOnly, fn ($query) => $query->where('branch_id', $requestedSlot->branch_id))
            ->when($isToday, fn ($query) => $query->where('start_time', '>', $nowTime))
            ->orderBy('start_time')
            ->orderBy('branch_id')
            ->get();

        $quota = $this->quotaService->checkAvailabilityBatch($slots);

        $available = $slots
            ->map(function (CapacitySlot $slot) use ($guestCount, $quota): ?array {
                $availability = $quota[$slot->id];

                if (! $availability['is_available'] || $availability['remaining_quota'] < $guestCount) {
                    return null;
                }

                return [
                    'slot' => $slot,
                    'availability' => $availability,
                ];
            })
            ->filter()
            ->values();

        $requestedStart = Carbon::parse($requestedSlot->start_time);

        $sameBranch = $available
            ->filter(fn (array $item): bool => $item['slot']->branch_id === $requestedSlot->branch_id)
            ->sortBy(fn (array $item): int => abs(
                $requestedStart->diffInMinutes(Carbon::parse($item['slot']->start_time), false)
            ))
            ->values();

        $branchOrder = Branch::query()->orderBy('id')->pluck('id')->values();
        $sameTimeOtherBranches = $available
            ->filter(fn (array $item): bool => $item['slot']->branch_id !== $requestedSlot->branch_id
                && Carbon::parse($item['slot']->start_time)->format('H:i:s') === $requestedStart->format('H:i:s'))
            ->sortBy(fn (array $item): int => $branchOrder->search($item['slot']->branch_id))
            ->values();

        $quietest = $available
            ->sortBy(fn (array $item): float => $item['availability']['density'])
            ->values();

        $selected = collect();
        $usedSlotIds = [];

        $pick = function (Collection $candidates, string $type) use (&$selected, &$usedSlotIds): void {
            $candidate = $candidates->first(
                fn (array $item): bool => ! in_array($item['slot']->id, $usedSlotIds, true)
            );

            if ($candidate === null) {
                return;
            }

            $usedSlotIds[] = $candidate['slot']->id;
            $selected->push($this->present($candidate, $type));
        };

        $pick($sameBranch, 'nearest_same_branch');
        $pick($sameTimeOtherBranches, 'nearest_other_branch');
        $pick($quietest, 'quietest_time');

        $alternatives = $selected->values()->all();

        return [
            'alternatives' => $alternatives,
            'message' => $alternatives === []
                ? 'Kuota penuh. Belum ada alternatif yang tersedia untuk jumlah tamu ini pada tanggal tersebut. Silakan pilih tanggal lain atau hubungi admin cabang.'
                : null,
        ];
    }

    /**
     * Bentuk hasil yang stabil untuk dikonsumsi form reservasi (4.2).
     *
     * @param  array{slot: CapacitySlot, availability: array<string, mixed>}  $candidate
     * @return array<string, mixed>
     */
    private function present(array $candidate, string $type): array
    {
        /** @var CapacitySlot $slot */
        $slot = $candidate['slot'];
        $availability = $candidate['availability'];
        $branchName = $slot->branch?->name ?? 'Nabe Coffee';
        $timeLabel = Carbon::parse($slot->start_time)->format('H.i');

        return [
            'type' => $type,
            'title' => match ($type) {
                'nearest_same_branch' => 'Jam terdekat di cabang yang sama',
                'nearest_other_branch' => 'Cabang lain pada jam yang sama',
                default => 'Jam tersepi yang tersedia',
            },
            'slot_id' => $slot->id,
            'branch_id' => $slot->branch_id,
            'branch_name' => $branchName,
            'date' => $availability['date'],
            'start_time' => Carbon::parse($slot->start_time)->format('H:i'),
            'end_time' => Carbon::parse($slot->end_time)->format('H:i'),
            'remaining_quota' => $availability['remaining_quota'],
            'density' => $availability['density'],
            'label' => $branchName.' · '.$timeLabel.' · sisa '.$availability['remaining_quota'].' tamu',
        ];
    }
}
