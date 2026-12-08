<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Models\CapacitySlot;
use App\Models\Reservation;
use Carbon\Carbon;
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
            ->whereIn('status', [
                ReservationStatus::Pending->value,
                ReservationStatus::Confirmed->value,
                ReservationStatus::Rescheduled->value,
            ])
            ->sum('guest_count');
    }

    /**
     * Cek ketersediaan satu slot: cabang + tanggal + jam.
     * Kembalikan: sisa kuota, status tersedia/penuh, estimasi kepadatan.
     */
    public function checkAvailability(CapacitySlot $slot): array
    {
        $bookedGuests = $this->bookedGuests($slot);

        $remaining = $slot->max_quota - $bookedGuests - $slot->estimated_walk_in;

        // Sisa kuota tidak boleh negatif
        $remaining = max(0, $remaining);

        $used = $slot->max_quota - $remaining;

        return [
            'slot_id' => $slot->id,
            'branch_id' => $slot->branch_id,
            'date' => Carbon::parse($slot->date)->format('Y-m-d'),
            'start_time' => $slot->start_time,
            'end_time' => $slot->end_time,
            'max_quota' => $slot->max_quota,
            'booked_guests' => $bookedGuests,
            'estimated_walk_in' => $slot->estimated_walk_in,
            'remaining_quota' => $remaining,
            'is_available' => $remaining > 0,
            'density' => $slot->max_quota > 0
                ? round($used / $slot->max_quota, 2)
                : 0, // 0.00–1.00, estimasi kepadatan slot
        ];
    }

    /**
     * Cek ketersediaan banyak slot dalam 1 query agregat (menghilangkan N+1
     * di daftar kuota, heatmap analitik, dan penanda kuota penuh reservasi).
     *
     * @param  Collection<int, CapacitySlot>  $slots
     * @return array<int, array<string, mixed>>
     */
    public function checkAvailabilityBatch(Collection $slots): array
    {
        if ($slots->isEmpty()) {
            return [];
        }

        $slotIds = $slots->pluck('id')->all();

        $bookedMap = Reservation::query()
            ->whereIn('capacity_slot_id', $slotIds)
            ->whereIn('status', [
                ReservationStatus::Pending->value,
                ReservationStatus::Confirmed->value,
                ReservationStatus::Rescheduled->value,
            ])
            ->select(['capacity_slot_id', DB::raw('SUM(guest_count) as total_guests')])
            ->groupBy('capacity_slot_id')
            ->pluck('total_guests', 'capacity_slot_id');

        $results = [];
        foreach ($slots as $slot) {
            $bookedGuests = (int) ($bookedMap[$slot->id] ?? 0);
            $remaining = max(0, $slot->max_quota - $bookedGuests - $slot->estimated_walk_in);
            $used = $slot->max_quota - $remaining;

            $results[$slot->id] = [
                'slot_id' => $slot->id,
                'branch_id' => $slot->branch_id,
                'date' => Carbon::parse($slot->date)->format('Y-m-d'),
                'start_time' => $slot->start_time,
                'end_time' => $slot->end_time,
                'max_quota' => $slot->max_quota,
                'booked_guests' => $bookedGuests,
                'estimated_walk_in' => $slot->estimated_walk_in,
                'remaining_quota' => $remaining,
                'is_available' => $remaining > 0,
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
