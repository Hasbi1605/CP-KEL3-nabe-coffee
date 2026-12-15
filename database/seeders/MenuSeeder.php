<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Menu;
use Illuminate\Database\Seeder;

class MenuSeeder extends Seeder
{
    /**
     * Menu yang dihapus dari daftar resmi pada revisi 15 Des 2026
     * (issue #116) karena sudah tidak dijual. Nama-namanya dipertahankan
     * di sini agar seeder dapat membersihkan record lama di database yang
     * sudah terisi, tanpa menyentuh menu kustom buatan admin.
     *
     * @var list<string>
     */
    private const RETIRED_MENU_NAMES = [
        'Additional Syrup',
        "Chick'n Shrimp Rolls",
        'Gyoza',
        'Bright & Bitter',
        'Dancing Queen',
        'In Bloom',
        'Indigo',
        'Javantee',
        'Laguna',
        'Kumo Latte',
        'Little Joy',
        'Mango Juice',
        'Midnight Berry',
        'Ocean Pineapple',
        'Pandan Fumi',
        'Peachpop',
        'Sakuberry',
        'Soursop Juice',
        'Tofu Crispy',
        // Keputusan PM poin 22 (issue #116): Red Velvet (Flavored Latte)
        // dihapus; Red Velvet (Frappe) dipertahankan.
        'Red Velvet (Flavored Latte)',
    ];

    /**
     * Foto resmi lama yang diganti foto resmi baru (ralat PM poin 22,
     * issue #116): foto Red Velvet yang benar adalah
     * `red-velvet-latte.jpg`, bukan `red-velvet-frape.jpg`. Record lama
     * yang masih memakai foto lama diperbarui saat re-seed; unggahan
     * manual Owner (`menus/...`) tidak pernah cocok dengan kunci peta
     * ini sehingga tidak tertimpa.
     *
     * @var array<string, string>
     */
    private const REPLACED_OFFICIAL_PHOTOS = [
        'images/menu-drive/red-velvet-frape.jpg' => 'images/menu-drive/red-velvet-latte.jpg',
    ];

    /**
     * Keputusan cakupan cabang (Issue #82, diperbarui Issue #116):
     * Karena kolom `menus.branch_id` wajib terisi dan katalog `/menu` serta
     * pre-order `/reservasi` memfilter menu per `branch_id`, menu resmi
     * disemai untuk setiap cabang yang termasuk cakupannya. Menu tanpa
     * field `branches` tersedia di semua cabang; menu dengan field
     * `branches` hanya disemai di cabang yang terdaftar (mis. Croffle,
     * Katsudon, dan Lemongrass Tea hanya di Soragan; Yakimeshi hanya di
     * Soragan & Demangan). Total record awal: 56 menu semua cabang × 4
     * + 3 menu khusus Soragan + Yakimeshi × 2 = 229.
     */
    public function run(): void
    {
        $officialMenus = self::officialMenus();
        $branches = Branch::all();

        foreach ($branches as $branch) {
            foreach ($officialMenus as $item) {
                if (! $this->isAvailableAtBranch($item, $branch)) {
                    continue;
                }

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
                } elseif ($menu->photo !== null
                    && (self::REPLACED_OFFICIAL_PHOTOS[$menu->photo] ?? null) === $item['photo']) {
                    // Foto resmi lama yang sudah diganti (ralat PM poin 22):
                    // perbarui ke foto resmi baru. Unggahan manual Owner
                    // (`menus/...`) tidak cocok dengan peta penggantian
                    // sehingga tetap dipertahankan.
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

        $this->retireOutOfScopeMenus($officialMenus, $branches);
    }

    /**
     * @param  array{branches?: list<string>}  $item
     */
    private function isAvailableAtBranch(array $item, Branch $branch): bool
    {
        return ! isset($item['branches']) || in_array($branch->name, $item['branches'], true);
    }

    /**
     * Bersihkan record menu resmi yang tidak lagi berlaku: menu yang
     * dihapus dari daftar resmi (issue #116) dan menu khusus cabang yang
     * berada di cabang di luar cakupan barunya.
     *
     * `reservation_items.menu_id` memakai cascadeOnDelete, jadi record
     * yang sudah pernah dipakai pre-order tidak boleh dihapus — cukup
     * dinonaktifkan (`is_available = false`) agar hilang dari katalog
     * publik dan pre-order tanpa merusak histori reservasi. Record yang
     * belum pernah dipakai aman dihapus.
     *
     * @param  list<array{name: string, branches?: list<string>}>  $officialMenus
     * @param  iterable<int, Branch>  $branches
     */
    private function retireOutOfScopeMenus(array $officialMenus, iterable $branches): void
    {
        $branchNamesById = collect($branches)->pluck('name', 'id');

        $restrictedScopes = collect($officialMenus)
            ->filter(fn (array $item): bool => isset($item['branches']))
            ->mapWithKeys(fn (array $item): array => [$item['name'] => $item['branches']]);

        Menu::query()
            ->where(function ($query) use ($restrictedScopes): void {
                $query->whereIn('name', self::RETIRED_MENU_NAMES)
                    ->orWhereIn('name', $restrictedScopes->keys()->all());
            })
            ->each(function (Menu $menu) use ($branchNamesById, $restrictedScopes): void {
                $scope = $restrictedScopes->get($menu->name);
                $branchName = $branchNamesById->get($menu->branch_id);

                // Menu khusus cabang yang masih berada di cabang cakupannya
                // tetap berlaku; yang di luar cakupan dan menu pensiun
                // dibersihkan.
                if ($scope !== null && $branchName !== null && in_array($branchName, $scope, true)) {
                    return;
                }

                if ($menu->reservationItems()->exists()) {
                    if ($menu->is_available) {
                        $menu->update(['is_available' => false]);
                    }
                } else {
                    $menu->delete();
                }
            });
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
     *     branches?: list<string>,
     * }>
     */
    public static function officialMenus(): array
    {
        return require __DIR__.'/data/official_menus.php';
    }
}
