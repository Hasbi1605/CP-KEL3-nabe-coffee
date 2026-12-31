<?php

namespace App\Services\Menu;

use App\Enums\MenuCategory;
use App\Enums\PromotionKind;
use App\Models\Branch;
use App\Models\Menu;
use App\Models\Promotion;
use App\Services\Branch\BranchCatalog;
use App\Services\Promotion\PromotionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

class MenuCatalogService
{
    public function __construct(
        private readonly PromotionService $promotions,
        private readonly BranchCatalog $branchCatalog,
    ) {}

    /**
     * Ambil katalog publik: hanya menu tersedia, bisa difilter kategori,
     * rentang harga, cabang, dan kata kunci nama/tag.
     *
     * @param  array{category?: string|null, max_price?: int|string|null, branch_id?: int|string|null, search?: string|null}  $filters
     * @param  bool  $forVisits  sertakan promo yang belum mulai, untuk formulir reservasi
     * @return Collection<int, array> bentuk array untuk komponen menu-card
     */
    public function catalog(array $filters = [], bool $deduplicateAcrossBranches = false, bool $forVisits = false): Collection
    {
        // Menandai cabang yang sedang punya promo, untuk catatan di langkah pre-order.
        // Hanya promo berupa pengumuman; paket dan diskon sudah terlihat di harganya.
        $promotionBranchIds = Promotion::query()
            ->activeNow()
            ->where('kind', PromotionKind::Info)
            ->pluck('branch_id')
            ->map(fn ($id) => $id === null ? 0 : (int) $id)
            ->unique()
            ->all();
        $hasGlobalPromotion = in_array(0, $promotionBranchIds, true);

        $orderable = $forVisits ? $this->promotions->orderable() : $this->promotions->orderableNow();

        $items = $this->query($filters)
            ->orderByDesc('is_best_seller')
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(fn (Menu $menu) => $this->promotions->withSale($menu->toCatalogArray(
                $hasGlobalPromotion || in_array((int) $menu->branch_id, $promotionBranchIds, true)
            ), $menu, $orderable))
            ->values();

        if (! $deduplicateAcrossBranches || $this->nullableInt($filters['branch_id'] ?? null) !== null) {
            return $items;
        }

        // Harga/tag bisa menyaring sebagian cabang. Hanya pilihan eksplisit
        // atau menu yang benar-benar eksklusif boleh mengisi cabang reservasi.
        $groupKey = fn (array $item): string => mb_strtolower(trim($item['name'])).'|'.$item['category'];
        $availability = $items;
        if (isset($filters['max_price']) || filled($filters['search'] ?? null)) {
            $availability = $this->query(['category' => $filters['category'] ?? null])
                ->select('branch_id', 'category', 'name')
                ->orderBy('id')
                ->get()
                ->map(fn (Menu $menu) => [
                    'name' => $menu->name,
                    'category' => MenuCategory::from($menu->category)->label(),
                    'branch_id' => $menu->branch_id,
                    'branch_name' => $menu->branch?->name,
                ]);
        }
        $byMenu = $availability->groupBy($groupKey);

        // Saat "Semua cabang" dipilih, gabungkan menu bernama & berkategori sama
        // agar katalog menampilkan 1 kartu per menu unik dengan label ketersediaan cabang.
        return $items
            ->groupBy($groupKey)
            ->map(function (Collection $group, string $key) use ($byMenu): array {
                $representative = $group
                    ->sortBy([
                        fn (array $a, array $b) => ($b['best_seller'] ? 1 : 0) <=> ($a['best_seller'] ? 1 : 0),
                        fn (array $a, array $b) => ($b['image_url'] !== null ? 1 : 0) <=> ($a['image_url'] !== null ? 1 : 0),
                        fn (array $a, array $b) => $a['price'] <=> $b['price'],
                    ])
                    ->first();

                $branches = $byMenu[$key]->unique('branch_id');
                $branchNames = $branches->pluck('branch_name')->filter()->values()->all();
                $representative['branch_id'] = $branches->count() === 1 ? $branches->first()['branch_id'] : null;
                $representative['branch_names'] = $branchNames;
                $representative['best_seller'] = $group->contains(fn (array $item): bool => (bool) $item['best_seller']);
                $representative['branch_count'] = count($branchNames);
                $representative['branch_label'] = count($branchNames) > 1
                    ? 'Tersedia di '.count($branchNames).' cabang'
                    : ($branchNames[0] ?? null);

                // Harga promo hanya ditulis kalau berlaku di semua cabang yang menjualnya.
                if ($group->contains(fn (array $item): bool => $item['discounts'] === [])) {
                    unset($representative['sale']);
                    $representative['price_options'] = array_map(fn (array $option): array => Arr::except($option, 'sale'), $representative['price_options']);
                }

                return $representative;
            })
            ->sortBy([
                fn (array $a, array $b) => ($b['best_seller'] ? 1 : 0) <=> ($a['best_seller'] ? 1 : 0),
                fn (array $a, array $b) => strcasecmp($a['name'], $b['name']),
            ])
            ->values();
    }

    /**
     * @param  array{category?: string|null, max_price?: int|string|null, branch_id?: int|string|null, search?: string|null}  $filters
     */
    public function query(array $filters = []): Builder
    {
        $category = $filters['category'] ?? null;
        $maxPrice = $this->nullableInt($filters['max_price'] ?? null);
        $branchId = $this->nullableInt($filters['branch_id'] ?? null);
        $search = trim((string) ($filters['search'] ?? ''));

        return Menu::query()
            ->where('is_available', true)
            ->when($category !== null && $category !== '' && $category !== 'all', fn (Builder $q) => $q->where('category', $category))
            ->when($maxPrice !== null, fn (Builder $q) => $q->where('price', '<=', $maxPrice))
            ->when($branchId !== null, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $inner) use ($search): void {
                    $inner->where('name', 'like', '%'.$search.'%')
                        ->orWhereJsonContains('tags', $search);
                });
            })
            ->with('branch');
    }

    /**
     * @return Collection<int, Branch>
     */
    public function branches(): Collection
    {
        return $this->branchCatalog->orderedByName();
    }

    public function branchOptions(): Collection
    {
        return $this->branches()->pluck('name');
    }

    private function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '' || $value === 'all') {
            return null;
        }

        return (int) $value;
    }
}
