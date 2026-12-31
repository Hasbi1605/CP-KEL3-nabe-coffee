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
        return $this->orderable($branchId)->filter(fn (Promotion $promotion): bool => $promotion->starts_at->lte(now()))->values();
    }

    /**
     * Termasuk promo yang belum mulai, karena reservasi bisa dibuat untuk tanggal di dalam periodenya nanti.
     *
     * @return Collection<int, Promotion>
     */
    public function orderable(?int $branchId = null): Collection
    {
        return Promotion::query()->where('ends_at', '>=', now())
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
        $branches = Branch::query()
            ->when($promotion->branch_id !== null, fn ($query) => $query->whereKey($promotion->branch_id))
            ->with(['menus' => fn ($query) => $query->where('is_available', true)])
            ->orderBy('id')->get();

        return $this->availabilityFor($promotion, $branches);
    }

    /**
     * Cabang yang bisa menjual tiap promo saat ini.
     *
     * @param  Collection<int, Promotion>  $promotions
     * @return array<int, list<Branch>>
     */
    public function branchesFor(Collection $promotions): array
    {
        $orderable = $promotions->filter(fn (Promotion $promotion): bool => $promotion->isOrderable());

        if ($orderable->isEmpty()) {
            return [];
        }

        // Muat cabang beserta menu aktifnya sekali saja untuk semua promo orderable.
        $branches = Branch::query()
            ->with(['menus' => fn ($query) => $query->where('is_available', true)])
            ->orderBy('id')
            ->get();

        return $orderable
            ->mapWithKeys(function (Promotion $promotion) use ($branches): array {
                $scoped = $promotion->branch_id === null
                    ? $branches
                    : $branches->where('id', $promotion->branch_id)->values();

                return [
                    $promotion->id => array_column(
                        array_filter($this->availabilityFor($promotion, $scoped), fn (array $row): bool => $row['available']),
                        'branch'
                    ),
                ];
            })->all();
    }

    /**
     * @param  Collection<int, Branch>  $branches
     * @return list<array{branch: Branch, available: bool, normal: int|null, missing: list<string>}>
     */
    private function availabilityFor(Promotion $promotion, Collection $branches): array
    {
        return $branches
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
     * Tambahkan harga promo ke data katalog. `discounts` dipakai formulir reservasi
     * untuk menghitung ulang sesuai tanggal kunjungan.
     *
     * @param  Collection<int, Promotion>  $promotions
     * @return array<string, mixed>
     */
    public function withSale(array $item, Menu $menu, Collection $promotions): array
    {
        $promotions = $promotions->filter(fn (Promotion $promotion): bool => $promotion->discounts($menu));
        $running = $promotions->filter(fn (Promotion $promotion): bool => $promotion->starts_at->lte(now()));
        $sale = fn (int $price): int => $price - (int) $running->max(fn (Promotion $promotion): int => $promotion->discountOn($price));

        return [
            ...$item,
            'sale' => $sale($item['price']),
            'price_options' => array_map(fn (array $option): array => [...$option, 'sale' => $sale($option['price'])], $item['price_options']),
            'discounts' => $promotions->map(fn (Promotion $promotion): array => [
                'type' => $promotion->discount_type,
                'value' => $promotion->discount_value,
                'from' => $promotion->starts_at->format('Y-m-d\TH:i'),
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
        $bundles = $this->orderable()->where('kind', PromotionKind::Bundle);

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
                    'from' => $promotion->starts_at->format('Y-m-d\TH:i'),
                    'until' => $promotion->ends_at->format('Y-m-d\TH:i'),
                    'discounts' => [['type' => 'amount', 'value' => $normal - $sale, 'from' => $promotion->starts_at->format('Y-m-d\TH:i'), 'until' => $promotion->ends_at->format('Y-m-d\TH:i')]],
                ];
            })->filter())->values();
    }

    /**
     * Promo menyimpan nama menu, jadi ikut diganti saat menunya berganti nama. Kalau cabang lain
     * dalam promo yang sama masih memakai nama lama, diskon mencakup kedua nama.
     *
     * @return list<string> judul paket yang masih memakai nama lama karena satu paket hanya punya satu nama per isi
     */
    public function renameMenu(string $old, Menu $menu): array
    {
        // Dibandingkan di PHP karena MySQL menganggap "Latte" dan "latte" sama.
        $branches = Menu::query()->where('name', $old)->get(['name', 'branch_id'])->where('name', $old)->pluck('branch_id');
        $left = [];

        foreach (Promotion::query()->whereNotNull('items')->lockForUpdate()->get() as $promotion) {
            $names = array_column($promotion->items, 'name');

            if (! in_array($old, $names, true) || ($promotion->branch_id !== null && $promotion->branch_id !== $menu->branch_id)) {
                continue;
            }

            $stillUsed = $promotion->branch_id === null ? $branches->isNotEmpty() : $branches->contains($promotion->branch_id);

            if ($promotion->kind === PromotionKind::Discount) {
                $names = $stillUsed ? [...$names, $menu->name] : array_map(fn (string $name): string => $name === $old ? $menu->name : $name, $names);
                $promotion->update(['items' => array_map(fn (string $name): array => ['name' => $name], array_values(array_unique($names)))]);
            } elseif ($stillUsed) {
                $left[] = $promotion->title;
            } else {
                $promotion->update(['items' => array_map(fn (array $item): array => $item['name'] === $old ? [...$item, 'name' => $menu->name] : $item, $promotion->items)]);
            }
        }

        return $left;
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
