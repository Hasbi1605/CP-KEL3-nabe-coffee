<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Promotion;
use Illuminate\Database\Seeder;

class PromotionSeeder extends Seeder
{
    /**
     * Saat mitra belum memberikan data promo resmi, seed utama tidak boleh
     * membuat promo dummy atau memanggil Promotion::factory() agar
     * storefront menampilkan empty state resmi.
     */
    public function run(): void
    {
        foreach (self::officialPromotions() as $item) {
            $branchId = isset($item['branch_name'])
                ? Branch::query()->where('name', $item['branch_name'])->value('id')
                : null;

            Promotion::updateOrCreate(
                [
                    'title' => $item['title'],
                    'branch_id' => $branchId,
                ],
                [
                    'description' => $item['description'],
                    'starts_at' => $item['starts_at'],
                    'ends_at' => $item['ends_at'],
                    'terms' => $item['terms'],
                    'banner' => $item['banner'],
                ],
            );
        }
    }

    /**
     * Daftar promo resmi dari mitra/PM. Kosong sampai promo resmi diterima.
     *
     * @return list<array{
     *     title: string,
     *     description: ?string,
     *     starts_at: string,
     *     ends_at: string,
     *     terms: ?string,
     *     banner: ?string,
     *     branch_name: ?string,
     * }>
     */
    public static function officialPromotions(): array
    {
        return [];
    }
}
