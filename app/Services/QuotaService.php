<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Models\BranchClosure;
use App\Models\CapacitySlot;
use App\Models\Reservation;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class QuotaService
{
    /**
     * Jumlah tamu yang sudah ter-book pada satu slot (status pending,
     * confirmed, dan rescheduled). Status rescheduled tetap aktif —
     * reservasi hanya berpindah slot dan menunggu konfirmasi jadwal
     * baru — sehingga tamunya tetap memakan kuota slot tujuan.
     * Dipakai service reservasi pelanggan (4.2) untuk menghitung sisa
     * kuota tanpa mengulang query yang sama.
     */
    public function bookedGuests(CapacitySlot $slot): int
    {
        return (int) Reservation::where('capacity_slot_id', $slot->id)
            ->whereIn('status', ReservationStatus::active())
            ->sum('guest_count');
    }

    /**
     * Cek ketersediaan satu slot: cabang + tanggal + jam.
     * Kembalikan: sisa kuota, status tersedia/penuh/tutup, estimasi kepadatan.
     */
    public function checkAvailability(CapacitySlot $slot): array
    {
        return $this->checkAvailabilityBatch(collect([$slot]))[$slot->id];
    }

    /**
     * Cek ketersediaan banyak slot dengan 3 query (tamu terbooked,
     * penutupan cabang, dan jam buka cabang), berapa pun jumlah slotnya.
     *
     * @param  Collection<int, CapacitySlot>  $slots
     * @return array<int, array<string, mixed>>
     */
    public function checkAvailabilityBatch(Collection $slots): array
    {
        if ($slots->isEmpty()) {
            return [];
        }

        $bookedMap = Reservation::query()
            ->whereIn('capacity_slot_id', $slots->pluck('id')->all())
            ->whereIn('status', ReservationStatus::active())
            ->select(['capacity_slot_id', DB::raw('SUM(guest_count) as total_guests')])
            ->groupBy('capacity_slot_id')
            ->pluck('total_guests', 'capacity_slot_id');

        $dates = $slots->mapWithKeys(fn (CapacitySlot $slot): array => [$slot->id => Carbon::parse($slot->date)->format('Y-m-d')]);

        $closures = BranchClosure::query()
            ->whereIn('branch_id', $slots->pluck('branch_id')->unique()->values()->all())
            ->whereDate('date_from', '<=', $dates->max())
            ->whereDate('date_to', '>=', $dates->min())
            ->get();

        (new EloquentCollection($slots->all()))->loadMissing('branch');

        $results = [];
        foreach ($slots as $slot) {
            $date = $dates[$slot->id];
            $closure = $closures->first(fn (BranchClosure $closure): bool => $closure->covers((int) $slot->branch_id, $date));
            $isOutsideHours = $slot->isOutsideOpeningHours();
            $isClosed = $closure !== null || $isOutsideHours;
            $bookedGuests = (int) ($bookedMap[$slot->id] ?? 0);

            // Sisa kuota tidak boleh negatif
            $remaining = max(0, $slot->max_quota - $bookedGuests - $slot->estimated_walk_in);
            $used = $slot->max_quota - $remaining;

            if ($isClosed) {
                $remaining = 0;
            }

            $results[$slot->id] = [
                'slot_id' => $slot->id,
                'branch_id' => $slot->branch_id,
                'date' => $date,
                'start_time' => $slot->start_time,
                'end_time' => $slot->end_time,
                'max_quota' => $slot->max_quota,
                'booked_guests' => $bookedGuests,
                'estimated_walk_in' => $slot->estimated_walk_in,
                'remaining_quota' => $remaining,
                'is_available' => $remaining > 0,
                'is_closed' => $isClosed,
                'closure_reason' => $closure === null && $isOutsideHours ? 'Di luar jam buka' : $closure?->reason,
                // 0.00–1.00, estimasi kepadatan slot; penutupan tidak dihitung sebagai keramaian.
                'density' => $slot->max_quota > 0 ? round($used / $slot->max_quota, 2) : 0,
            ];
        }

        return $results;
    }

    /**
     * Cari slot berdasarkan cabang + tanggal + jam, lalu cek kuotanya.
     * Dipakai 4.2 (form reservasi) sebelum menyimpan reservasi baru.
     *
     * whereDate dipakai (bukan where) karena kolom `date` dikirim model
     * sebagai datetime (`2026-12-02 00:00:00`) pada SQLite — perbandingan
     * string eksak terhadap '2026-12-02' akan gagal dan slot yang ada
     * dianggap tidak ditemukan. Diperbaiki saat integrasi 7.4.
     */
    public function checkBySlot(int $branchId, string $date, string $startTime): ?array
    {
        $slot = CapacitySlot::where('branch_id', $branchId)
            ->whereDate('date', $date)
            ->where('start_time', $startTime)
            ->first();

        return $slot ? $this->checkAvailability($slot) : null;
    }
}
