<?php

namespace App\Services\Reservation;

use App\Enums\ReservationStatus;
use App\Models\BranchClosure;
use App\Models\Menu;
use App\Models\Reservation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Reservasi aktif yang pelanggannya perlu dihubungi admin. Tidak ada yang dibatalkan otomatis.
 */
class AffectedReservations
{
    /**
     * @return Collection<int, Reservation>
     */
    public static function forMenu(Menu $menu): Collection
    {
        return self::upcoming()
            ->whereHas('items', fn (Builder $query) => $query->where('menu_id', $menu->id))
            ->get();
    }

    /**
     * Satu query untuk semua penutupan sekaligus.
     *
     * @param  Collection<int, BranchClosure>  $closures
     * @return array<int, Collection<int, Reservation>> closure_id => reservasi
     */
    public static function forClosures(Collection $closures): array
    {
        if ($closures->isEmpty()) {
            return [];
        }

        $reservations = self::upcoming()
            ->whereIn('branch_id', $closures->pluck('branch_id')->unique()->values()->all())
            ->whereDate('reservation_date', '>=', $closures->min('date_from'))
            ->whereDate('reservation_date', '<=', $closures->max('date_to'))
            ->get();

        return $closures->mapWithKeys(fn (BranchClosure $closure): array => [
            $closure->id => $reservations->filter(
                fn (Reservation $reservation): bool => $closure->covers((int) $reservation->branch_id, $reservation->reservation_date->toDateString())
            )->values(),
        ])->all();
    }

    /**
     * Reservasi pada sesi kuota tertentu.
     *
     * @param  Collection<int, int>  $slotIds
     * @return Collection<int, Reservation>
     */
    public static function forSlots(Collection $slotIds): Collection
    {
        return self::upcoming()->whereIn('capacity_slot_id', $slotIds->all())->get();
    }

    /**
     * Bentuk yang disimpan di flash session dan ditampilkan layout admin.
     *
     * @param  Collection<int, Reservation>  $reservations
     * @return array{message: string, links: list<array{url: string, label: string}>, more: int}
     */
    public static function notice(string $message, Collection $reservations, ?int $limit = null): array
    {
        $shown = $limit === null ? $reservations : $reservations->take($limit);

        return [
            'message' => $message,
            'links' => $shown->map(fn (Reservation $reservation): array => [
                'url' => route('admin.reservations.show', $reservation),
                'label' => $reservation->reservation_code.', '.$reservation->reservation_date->translatedFormat('j M Y'),
            ])->values()->all(),
            'more' => $reservations->count() - $shown->count(),
        ];
    }

    private static function upcoming(): Builder
    {
        return Reservation::query()
            ->whereIn('status', ReservationStatus::active())
            ->whereDate('reservation_date', '>=', today())
            ->orderBy('reservation_date')
            ->orderBy('id');
    }
}
