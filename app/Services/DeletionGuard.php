<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Menu;

/**
 * Penjaga penghapusan data parent (issue #59).
 *
 * Penghapusan parent yang masih memiliki data turunan ditolak dari
 * server, bukan hanya dengan menyembunyikan tombol di UI. Setiap
 * method mengembalikan daftar data turunan sebagai "jumlah label"
 * (mis. "8 menu"); daftar kosong berarti parent boleh dihapus.
 */
class DeletionGuard
{
    /** @return list<string> */
    public static function branchBlockers(Branch $branch): array
    {
        return self::nonZero([
            'menu' => $branch->menus()->count(),
            'slot kuota' => $branch->capacitySlots()->count(),
            'reservasi' => $branch->reservations()->count(),
            'promo' => $branch->promotions()->count(),
            'akun pengguna' => $branch->users()->count(),
        ]);
    }

    /** @return list<string> */
    public static function menuBlockers(Menu $menu): array
    {
        return self::nonZero([
            'item reservasi' => $menu->reservationItems()->count(),
        ]);
    }

    /** @return list<string> */
    public static function slotBlockers(CapacitySlot $slot): array
    {
        return self::nonZero([
            'reservasi' => $slot->reservations()->count(),
        ]);
    }

    public static function branchMessage(array $blockers): string
    {
        return 'Cabang tidak dapat dihapus karena masih memiliki '.self::joinList($blockers)
            .'. Hapus atau pindahkan data tersebut terlebih dahulu.';
    }

    public static function menuMessage(array $blockers): string
    {
        return 'Menu tidak dapat dihapus karena masih dipakai pada '.self::joinList($blockers)
            .'. Nonaktifkan menu melalui kolom Tersedia bila menu tidak lagi dijual.';
    }

    public static function slotMessage(array $blockers): string
    {
        return 'Kuota tidak dapat dihapus karena masih tercatat pada '.self::joinList($blockers)
            .' (termasuk riwayat). Buat slot baru atau sesuaikan kapasitasnya bila diperlukan.';
    }

    /**
     * @param  array<string, int>  $counts
     * @return list<string>
     */
    private static function nonZero(array $counts): array
    {
        $blockers = [];

        foreach ($counts as $label => $count) {
            if ($count > 0) {
                $blockers[] = "{$count} {$label}";
            }
        }

        return $blockers;
    }

    /** Gabung daftar menjadi "A", "A dan B", atau "A, B, dan C". */
    private static function joinList(array $items): string
    {
        $count = count($items);

        if ($count === 0) {
            return '';
        }

        if ($count === 1) {
            return $items[0];
        }

        if ($count === 2) {
            return $items[0].' dan '.$items[1];
        }

        return implode(', ', array_slice($items, 0, -1)).', dan '.end($items);
    }
}
