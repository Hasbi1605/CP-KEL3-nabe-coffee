<?php

namespace App\Services\Menu;

use App\Models\Menu;
use Illuminate\Database\Eloquent\Collection;

/** Menu yang sama disimpan sebagai baris terpisah per cabang; layanan ini menyamakan harganya. */
class MenuPriceService
{
    /** @return Collection<int, Menu> menu bernama sama di cabang lain */
    public function siblings(Menu $menu): Collection
    {
        return Menu::query()
            ->with('branch')
            ->where('name', $menu->name)
            ->where('branch_id', '!=', $menu->branch_id)
            ->orderBy('branch_id')
            ->orderBy('id')
            ->get();
    }

    /**
     * Salin harga, termasuk harga per ukuran di tag "Varian: ...", ke menu yang dipilih.
     *
     * @param  list<int|string>  $menuIds  sudah divalidasi sebagai menu bernama sama
     * @return int jumlah cabang yang diperbarui
     */
    public function apply(Menu $source, array $menuIds): int
    {
        $priceTags = collect($source->tags)->filter(Menu::isPriceTag(...))->values();
        $targets = Menu::query()->whereKey($menuIds)->lockForUpdate()->get();

        foreach ($targets as $target) {
            // Kalau sumbernya punya harga per ukuran, semua tag varian lama diganti.
            $tags = collect($target->tags)->reject(fn (mixed $tag): bool => $priceTags->isEmpty()
                ? Menu::isPriceTag($tag)
                : is_string($tag) && str_starts_with($tag, 'Varian: '));

            $target->update([
                'price' => $source->price,
                'tags' => $tags->concat($priceTags)->values()->all(),
            ]);
        }

        return $targets->pluck('branch_id')->unique()->count();
    }
}
