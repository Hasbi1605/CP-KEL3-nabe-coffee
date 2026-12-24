<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\CapacitySlot;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class QuotaExtensionService
{
    public const MAX_DAYS = 92;

    private const WARNING_DAYS = 14;

    private const PATTERN_DAYS = 28;

    /**
     * Cabang yang tidak punya kuota lagi sesudah 14 hari ke depan.
     * `last_slot_date` bernilai null bila cabang belum punya kuota sama sekali.
     *
     * @return Collection<int, Branch>
     */
    public function branchesRunningOut(): Collection
    {
        $limit = today()->addDays(self::WARNING_DAYS)->toDateString();

        return Branch::query()
            ->withMax('capacitySlots as last_slot_date', 'date')
            ->orderBy('name')
            ->get()
            ->filter(fn (Branch $branch): bool => $branch->last_slot_date === null || substr($branch->last_slot_date, 0, 10) <= $limit)
            ->values();
    }

    /**
     * Salin jadwal per hari yang sama ke tanggal sesudah kuota terakhir tiap cabang.
     * Hanya tanggal kosong yang diisi, jadi kuota lama tidak tersentuh.
     *
     * @return array{created: int, without_pattern: list<string>, with_gaps: list<string>}
     */
    public function extend(?int $branchId, string $until): array
    {
        return DB::transaction(function () use ($branchId, $until): array {
            $result = ['created' => 0, 'without_pattern' => [], 'with_gaps' => []];

            // Baris cabang dikunci supaya dua klik bersamaan tidak membuat slot ganda.
            $branches = Branch::query()
                ->when($branchId !== null, fn ($query) => $query->whereKey($branchId))
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($branches as $branch) {
                $last = $branch->capacitySlots()->max('date');

                if ($last === null) {
                    $result['without_pattern'][] = $branch->name;

                    continue;
                }

                $last = Carbon::parse($last)->startOfDay();
                // Untuk tiap hari (Senin dst.) ambil sesi dari tanggal terakhir yang harinya sama.
                $patterns = $branch->capacitySlots()
                    ->whereDate('date', '>', $last->copy()->subDays(self::PATTERN_DAYS)->toDateString())
                    ->orderBy('date')
                    ->orderBy('start_time')
                    ->get()
                    ->groupBy(fn (CapacitySlot $slot): int => $slot->date->dayOfWeek)
                    ->map(fn (Collection $slots): Collection => $slots->groupBy(fn (CapacitySlot $slot): string => $slot->date->toDateString())->last());

                $first = $last->copy()->addDay()->max(today());

                foreach (CarbonPeriod::create($first, $until) as $day) {
                    if (! $patterns->has($day->dayOfWeek)) {
                        $result['with_gaps'][$branch->id] = $branch->name;

                        continue;
                    }

                    foreach ($patterns[$day->dayOfWeek] as $slot) {
                        $branch->capacitySlots()->create(
                            ['date' => $day->toDateString()] + $slot->only(['start_time', 'end_time', 'max_quota', 'estimated_walk_in'])
                        );
                        $result['created']++;
                    }
                }
            }

            $result['with_gaps'] = array_values($result['with_gaps']);

            return $result;
        });
    }
}
