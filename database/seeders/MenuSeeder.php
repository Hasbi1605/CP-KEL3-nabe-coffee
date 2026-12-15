<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Menu;
use Illuminate\Database\Seeder;

class MenuSeeder extends Seeder
{
    /**
     * Keputusan cakupan cabang (Issue #82):
     * Karena kolom `menus.branch_id` wajib terisi dan katalog `/menu` serta
     * pre-order `/reservasi` memfilter menu per `branch_id`, seluruh 80 menu
     * resmi disemai untuk setiap cabang yang terdaftar (4 cabang × 80 = 320).
     */
    public function run(): void
    {
        $officialMenus = self::officialMenus();

        foreach (Branch::all() as $branch) {
            foreach ($officialMenus as $item) {
                // Memakai firstOrCreate agar perubahan harga/ketersediaan/foto
                // oleh Owner tidak tertimpa saat seeder dijalankan ulang.
                $menu = Menu::firstOrCreate(
                    [
                        'branch_id' => $branch->id,
                        'name' => $item['name'],
                    ],
                    [
                        'category' => $item['category'],
                        'price' => $item['price'],
                        'photo' => $item['photo'],
                        'tags' => $item['tags'],
                        'is_best_seller' => false,
                        'is_available' => true,
                    ],
                );

                // Foto resmi Batch 2 (issue #110) dan keterangan varian baru
                // harus sampai ke record lama yang fotonya masih kosong,
                // tanpa menimpa unggahan manual Owner (mis. `menus/...`)
                // maupun tag kustom yang sudah ditambahkan admin.
                $updates = [];

                if ($menu->photo === null && $item['photo'] !== null) {
                    $updates['photo'] = $item['photo'];
                }

                $mergedTags = array_values(array_unique([
                    ...($menu->tags ?? []),
                    ...$item['tags'],
                ]));

                if ($mergedTags !== ($menu->tags ?? [])) {
                    $updates['tags'] = $mergedTags;
                }

                if ($updates !== []) {
                    $menu->update($updates);
                }
            }
        }
    }

    /**
     * @return list<array{
     *     no: int,
     *     source_category: string,
     *     category: string,
     *     name: string,
     *     source_description: ?string,
     *     price_label: string,
     *     price: int,
     *     photo: ?string,
     *     tags: list<string>,
     * }>
     */
    public static function officialMenus(): array
    {
        return require __DIR__.'/data/official_menus.php';
    }
}
