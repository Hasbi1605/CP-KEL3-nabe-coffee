<?php

namespace App\Services\WhatsApp\Bot;

use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Services\QuotaService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Sisa kursi per sesi, supaya admin bisa langsung menjawab "masih ada tempat?" dari grup. */
class QuotaBoard
{
    public function __construct(private readonly QuotaService $quota) {}

    public function show(Carbon $date, ?Branch $branch, Carbon $now): string
    {
        $header = BotText::header(
            'SISA KUOTA',
            ($branch !== null ? BotText::branch($branch->name) : 'Semua cabang').' · '.BotText::day($date, $now),
            '🪑',
        );

        if ($date->toDateString() < $now->toDateString()) {
            return "{$header}\nTanggalnya sudah lewat.";
        }

        $isToday = $date->toDateString() === $now->toDateString();
        $slots = CapacitySlot::query()
            ->whereDate('date', $date->toDateString())
            ->when($branch, fn ($query) => $query->where('branch_id', $branch->id))
            ->when($isToday, fn ($query) => $query->where('start_time', '>', $now->format('H:i:s')))
            ->orderBy('start_time')
            ->get();

        if ($slots->isEmpty()) {
            return "{$header}\n".($isToday ? 'Tidak ada sesi lagi hari ini.' : 'Belum ada kuota untuk tanggal ini.');
        }

        $availability = $this->quota->checkAvailabilityBatch($slots);
        $branches = $branch !== null ? collect([$branch]) : Branch::query()->orderBy('id')->get();

        return "{$header}\n\n".$branches->map(fn (Branch $place): string => '📍 *'.BotText::branch($place->name)."*\n"
            .$this->sessions($slots->where('branch_id', $place->id)->values(), $availability))->implode("\n\n")
            ."\n\n".BotText::hint('Tanggal lain: *kuota '.$now->copy()->addDays(2)->locale('id')->translatedFormat('j M').'*');
    }

    /**
     * @param  Collection<int, CapacitySlot>  $slots
     * @param  array<int, array<string, mixed>>  $availability
     */
    private function sessions(Collection $slots, array $availability): string
    {
        if ($slots->isEmpty()) {
            return 'Tidak ada sesi.';
        }

        $closed = $availability[$slots->first()->id];
        if ($slots->every(fn (CapacitySlot $slot): bool => $availability[$slot->id]['is_closed'])) {
            return 'Tutup'.(filled($closed['closure_reason']) ? ': '.BotText::clean($closed['closure_reason'], 80) : '');
        }

        return BotText::tree($slots->map(function (CapacitySlot $slot) use ($availability): string {
            $left = (int) $availability[$slot->id]['remaining_quota'];

            if ($availability[$slot->id]['is_closed']) {
                return $slot->timeLabel().' · tutup';
            }

            return $slot->timeLabel().' · '.($left > 0 ? "sisa *{$left}* dari {$slot->max_quota} kursi" : '*penuh*');
        })->all());
    }
}
