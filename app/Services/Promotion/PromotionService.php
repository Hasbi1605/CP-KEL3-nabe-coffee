<?php

namespace App\Services\Promotion;

use App\Enums\PromotionKind;
use App\Models\Branch;
use App\Models\Menu;
use App\Models\Promotion;
use App\Models\ReservationItem;
use Illuminate\Support\Collection;

/** Harga dan ketersediaan promo yang bisa dipesan lewat pre-order. */
class PromotionService
{
    /** @return Collection<int, Promotion> */
    public function orderableNow(?int $branchId = null): Collection
    {
        return Promotion::query()->activeNow()
            ->whereIn('kind', [PromotionKind::Bundle, PromotionKind::Discount])
            ->when($branchId !== null, fn ($query) => $query->forBranch($branchId))
            ->orderBy('id')
            ->get();
    }

    /**
     * Diskon terbesar yang berlaku untuk satu porsi. Diskon tidak digabung.
     *
     * @param  Collection<int, Promotion>  $promotions
     */
    public function bestDiscount(Collection $promotions, Menu $menu, int $price): ?Promotion
    {
        return $promotions
            ->filter(fn (Promotion $promotion): bool => $promotion->discounts($menu))
            ->sortByDesc(fn (Promotion $promotion): int => $promotion->discountOn($price))
            ->first();
    }

    /**
     * Isi paket memakai menu dan harga cabang itu. Null kalau ada isi yang tidak dijual di sana.
     *
     * @param  Collection<int, Menu>  $menus  menu tersedia di satu cabang
     * @return list<array{menu: Menu, variant: string, quantity: int, unit_price: int}>|null
     */
    public function bundleParts(Promotion $promotion, Collection $menus): ?array
    {
        $parts = [];

        foreach ($promotion->items ?? [] as $item) {
            $menu = $menus->firstWhere('name', $item['name']);
            $price = $menu?->priceOf($item['variant']);

            if ($price === null) {
                return null;
            }

            $parts[] = ['menu' => $menu, 'variant' => $item['variant'], 'quantity' => (int) $item['quantity'], 'unit_price' => $price];
        }

        return $parts === [] ? null : $parts;
    }

    /** @param  list<array{quantity: int, unit_price: int}>  $parts */
    public function normalPrice(array $parts): int
    {
        return array_sum(array_map(fn (array $part): int => $part['quantity'] * $part['unit_price'], $parts));
    }

    /**
     * Ketersediaan promo di tiap cabang yang dicakupnya, untuk halaman admin.
     *
     * @return list<array{branch: Branch, available: bool, normal: int|null, missing: list<string>}>
     */
    public function availability(Promotion $promotion): array
    {
        return Branch::query()
            ->when($promotion->branch_id !== null, fn ($query) => $query->whereKey($promotion->branch_id))
            ->with(['menus' => fn ($query) => $query->where('is_available', true)])
            ->orderBy('id')->get()
            ->map(function (Branch $branch) use ($promotion): array {
                if ($promotion->kind === PromotionKind::Discount) {
                    return [
                        'branch' => $branch,
                        'available' => $branch->menus->contains(fn (Menu $menu): bool => $promotion->discounts($menu)),
                        'normal' => null,
                        'missing' => [],
                    ];
                }

                $parts = $this->bundleParts($promotion, $branch->menus);

                return [
                    'branch' => $branch,
                    'available' => $parts !== null,
                    'normal' => $parts === null ? null : $this->normalPrice($parts),
                    'missing' => collect($promotion->items ?? [])
                        ->filter(fn (array $item): bool => $branch->menus->firstWhere('name', $item['name'])?->priceOf($item['variant']) === null)
                        ->map(fn (array $item): string => ReservationItem::labelFor($item['name'], $item['variant']))
                        ->values()->all(),
                ];
            })->all();
    }

    /**
     * Cabang yang bisa menjual tiap promo saat ini.
     *
     * @param  Collection<int, Promotion>  $promotions
     * @return array<int, list<Branch>>
     */
    public function branchesFor(Collection $promotions): array
    {
        return $promotions
            ->filter(fn (Promotion $promotion): bool => $promotion->isOrderable())
            ->mapWithKeys(fn (Promotion $promotion): array => [
                $promotion->id => array_column(array_filter($this->availability($promotion), fn (array $row): bool => $row['available']), 'branch'),
            ])->all();
    }

    /**
     * Tambahkan harga promo ke data katalog. `discounts` dipakai formulir reservasi
     * untuk menghitung ulang sesuai tanggal kunjungan.
     *
     * @param  Collection<int, Promotion>  $promotions
     * @return array<string, mixed>
     */
    public function withSale(array $item, Menu $menu, Collection $promotions): array
    {
        $promotions = $promotions->filter(fn (Promotion $promotion): bool => $promotion->discounts($menu));
        $sale = fn (int $price): int => $price - (int) $promotions->max(fn (Promotion $promotion): int => $promotion->discountOn($price));

        return [
            ...$item,
            'sale' => $sale($item['price']),
            'price_options' => array_map(fn (array $option): array => [...$option, 'sale' => $sale($option['price'])], $item['price_options']),
            'discounts' => $promotions->map(fn (Promotion $promotion): array => [
                'type' => $promotion->discount_type,
                'value' => $promotion->discount_value,
                'until' => $promotion->ends_at->format('Y-m-d\TH:i'),
            ])->values()->all(),
        ];
    }

    /**
     * Paket yang bisa dipesan, dalam bentuk yang sama dengan Menu::toCatalogArray()
     * supaya daftar pre-order menampilkannya seperti menu biasa.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function bundleCatalog(): Collection
    {
        $bundles = $this->orderableNow()->where('kind', PromotionKind::Bundle);

        if ($bundles->isEmpty()) {
            return collect();
        }

        $menusByBranch = Menu::query()->where('is_available', true)
            ->whereIn('name', $bundles->flatMap(fn (Promotion $promotion): array => array_column($promotion->items ?? [], 'name'))->unique())
            ->get()->groupBy('branch_id');

        return $menusByBranch->flatMap(fn (Collection $menus, int $branchId): Collection => $bundles
            ->filter(fn (Promotion $promotion): bool => $promotion->branch_id === null || $promotion->branch_id === $branchId)
            ->map(function (Promotion $promotion) use ($menus, $branchId): ?array {
                $parts = $this->bundleParts($promotion, $menus);

                if ($parts === null) {
                    return null;
                }

                $photo = collect($parts)->map(fn (array $part): array => $part['menu']->toCatalogArray())
                    ->first(fn (array $menu): bool => $menu['image_url'] !== null) ?? ['image' => null, 'image_url' => null, 'thumb_url' => null];
                $normal = $this->normalPrice($parts);
                $sale = min($normal, $promotion->price);

                return [
                    'id' => 'promo:'.$promotion->id,
                    'branch_id' => $branchId,
                    'name' => $promotion->title,
                    'category' => 'Promo',
                    'price' => $normal,
                    'sale' => $sale,
                    'price_options' => [],
                    'variant' => self::describe($parts),
                    'image' => $photo['image'],
                    'image_url' => $photo['image_url'],
                    'thumb_url' => $photo['thumb_url'],
                    'best_seller' => false,
                    'promo' => false,
                    'bundle' => true,
                    'until' => $promotion->ends_at->format('Y-m-d\TH:i'),
                    'discounts' => [['type' => 'amount', 'value' => $normal - $sale, 'until' => $promotion->ends_at->format('Y-m-d\TH:i')]],
                ];
            })->filter())->values();
    }

    /** @param  list<array{menu: Menu, variant: string, quantity: int}>  $parts */
    public static function describe(array $parts): string
    {
        return implode(' + ', array_map(
            fn (array $part): string => ($part['quantity'] > 1 ? $part['quantity'].'× ' : '').trim($part['menu']->name.' '.$part['variant']),
            $parts,
        ));
    }
}
