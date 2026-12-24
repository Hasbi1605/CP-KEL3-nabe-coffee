<?php

namespace App\Services\Reservation;

use App\Enums\PromotionKind;
use App\Models\Menu;
use App\Models\Promotion;
use App\Models\ReservationItem;
use App\Services\Promotion\PromotionService;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

class PreorderService
{
    /**
     * Validasi item pre-order terhadap cabang dan ketersediaan menu,
     * lalu hitung harga satuan, potongan promo, subtotal tiap item, dan total di backend.
     * Paket promo dikirim dengan kunci "promo:ID" dan dipecah menjadi isi paketnya.
     *
     * @param  array<int|string, mixed>  $rawItems
     * @param  CarbonInterface|null  $visit  waktu kunjungan; promo harus masih berlaku saat itu
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function resolveAndValidateItems(int $branchId, array $rawItems, ?CarbonInterface $visit = null): array
    {
        $isBundle = fn (mixed $value, int|string $key): bool => str_starts_with((string) $key, 'promo:');
        $bundles = array_filter($rawItems, $isBundle, ARRAY_FILTER_USE_BOTH);
        $picks = $this->normalizeRawItems(array_diff_key($rawItems, $bundles));

        if ($picks === [] && $bundles === []) {
            return [
                'items' => [],
                'total' => 0,
            ];
        }

        $promotions = new PromotionService;
        $active = $promotions->orderableNow($branchId)
            ->filter(fn (Promotion $promotion): bool => $promotion->coversVisit($visit ?? now()));

        $menus = Menu::query()
            ->whereIn('id', array_unique(array_column($picks, 'menu_id')))
            ->get()
            ->keyBy('id');

        $items = [];

        foreach ($picks as ['menu_id' => $menuId, 'variant' => $variant, 'quantity' => $quantity]) {
            $menu = $menus->get($menuId);

            if ($menu === null) {
                throw ValidationException::withMessages([
                    'preorder_items' => 'Menu yang dipilih untuk pre-order tidak ditemukan.',
                ]);
            }

            if ((int) $menu->branch_id !== $branchId) {
                throw ValidationException::withMessages([
                    'preorder_items' => "Menu \"{$menu->name}\" tidak tersedia pada cabang yang dipilih.",
                ]);
            }

            if (! $menu->is_available) {
                throw ValidationException::withMessages([
                    'preorder_items' => "Menu \"{$menu->name}\" sedang tidak tersedia untuk pre-order.",
                ]);
            }

            $unitPrice = $this->unitPrice($menu, $variant);
            $promotion = $promotions->bestDiscount($active, $menu, $unitPrice);
            $discount = ($promotion?->discountOn($unitPrice) ?? 0) * $quantity;

            $items[] = [
                'menu_id' => $menu->id,
                'name' => $menu->name,
                'variant' => $variant,
                'label' => ReservationItem::labelFor($menu->name, $variant),
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'discount' => $discount,
                'subtotal' => $unitPrice * $quantity - $discount,
                'promotion_id' => $discount > 0 ? $promotion->id : null,
                'promotion_title' => $discount > 0 ? $promotion->title : null,
                'bundle_quantity' => null,
                'image' => $menu->photo ?: null,
            ];
        }

        foreach ($bundles as $key => $rawQuantity) {
            $quantity = $this->parseQuantity($rawQuantity);

            if ($quantity > 0) {
                $promotion = $active->where('kind', PromotionKind::Bundle)
                    ->first(fn (Promotion $promotion): bool => $key === 'promo:'.$promotion->id);
                array_push($items, ...$this->bundleItems($promotions, $promotion, $branchId, $quantity));
            }
        }

        return [
            'items' => $items,
            'total' => array_sum(array_column($items, 'subtotal')),
        ];
    }

    /**
     * Satu baris untuk tiap isi paket. Potongannya dibagi sebanding harga, dan jumlahnya tepat harga paket.
     *
     * @return list<array<string, mixed>>
     */
    private function bundleItems(PromotionService $promotions, ?Promotion $promotion, int $branchId, int $quantity): array
    {
        $parts = $promotion === null ? null : $promotions->bundleParts(
            $promotion,
            Menu::query()->where('branch_id', $branchId)->where('is_available', true)
                ->whereIn('name', array_column($promotion->items ?? [], 'name'))->get(),
        );

        if ($parts === null) {
            throw ValidationException::withMessages([
                'preorder_items' => $promotion === null
                    ? 'Paket promo yang dipilih tidak berlaku untuk cabang atau tanggal kunjungan ini.'
                    : "Isi paket \"{$promotion->title}\" sedang tidak lengkap di cabang ini.",
            ]);
        }

        $normal = $promotions->normalPrice($parts);
        $discount = max(0, $normal - $promotion->price);
        $items = [];
        $priced = $given = 0;

        foreach ($parts as $part) {
            $priced += $part['quantity'] * $part['unit_price'];
            $share = ($normal > 0 ? intdiv($discount * $priced, $normal) : 0) - $given;
            $given += $share;

            $items[] = [
                'menu_id' => $part['menu']->id,
                'name' => $part['menu']->name,
                'variant' => $part['variant'],
                'label' => ReservationItem::labelFor($part['menu']->name, $part['variant']),
                'quantity' => $part['quantity'] * $quantity,
                'unit_price' => $part['unit_price'],
                'discount' => $share * $quantity,
                'subtotal' => ($part['quantity'] * $part['unit_price'] - $share) * $quantity,
                'promotion_id' => $promotion->id,
                'promotion_title' => $promotion->title,
                'bundle_quantity' => $quantity,
                'image' => $part['menu']->photo ?: null,
            ];
        }

        return $items;
    }

    /** Harga selalu diambil dari data menu; pilihan yang tidak dikenal ditolak. */
    private function unitPrice(Menu $menu, string $variant): int
    {
        return $menu->priceOf($variant) ?? throw ValidationException::withMessages([
            'preorder_items' => "Pilihan ukuran untuk \"{$menu->name}\" sudah berubah. Silakan pilih lagi.",
        ]);
    }

    /**
     * Normalisasi input pre-order baik berbentuk peta [menu_id => qty] atau ["menu_id:pilihan" => qty]
     * maupun daftar [['menu_id' => ..., 'variant' => ..., 'quantity' => ...]].
     *
     * @param  array<int|string, mixed>  $rawItems
     * @return array<string, array{menu_id: int, variant: string, quantity: int}>
     */
    private function normalizeRawItems(array $rawItems): array
    {
        $normalized = [];

        foreach ($rawItems as $key => $value) {
            if (is_array($value)) {
                $menuId = $this->parsePositiveInt($value['menu_id'] ?? null);
                $variant = is_string($value['variant'] ?? null) ? trim($value['variant']) : '';
                $rawQty = $value['quantity'] ?? 0;

                if ($menuId === null) {
                    throw ValidationException::withMessages([
                        'preorder_items' => 'Pilihan menu pre-order tidak valid.',
                    ]);
                }

                $quantity = $this->parseQuantity($rawQty);
            } else {
                if ($value === null || $value === '' || $value === 0 || $value === '0') {
                    continue;
                }

                [$id, $variant] = explode(':', (string) $key, 2) + [1 => ''];
                $menuId = $this->parsePositiveInt($id);
                if ($menuId === null) {
                    throw ValidationException::withMessages([
                        'preorder_items' => 'Pilihan menu pre-order tidak valid.',
                    ]);
                }

                $quantity = $this->parseQuantity($value);
            }

            if ($quantity === 0) {
                continue;
            }

            $pick = $menuId.':'.$variant;
            $combined = ($normalized[$pick]['quantity'] ?? 0) + $quantity;
            if ($combined > 100) {
                throw ValidationException::withMessages([
                    'preorder_items' => 'Jumlah per item pre-order maksimal 100 porsi.',
                ]);
            }

            $normalized[$pick] = ['menu_id' => $menuId, 'variant' => $variant, 'quantity' => $combined];
        }

        return $normalized;
    }

    private function parsePositiveInt(mixed $value): ?int
    {
        $parsed = filter_var($value, FILTER_VALIDATE_INT);
        if ($parsed === false || $parsed <= 0) {
            return null;
        }

        return $parsed;
    }

    private function parseQuantity(mixed $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }

        $parsed = filter_var($value, FILTER_VALIDATE_INT);
        if ($parsed === false || $parsed < 0) {
            throw ValidationException::withMessages([
                'preorder_items' => 'Jumlah item pre-order harus berupa angka bulat minimal 0.',
            ]);
        }

        if ($parsed > 100) {
            throw ValidationException::withMessages([
                'preorder_items' => 'Jumlah per item pre-order maksimal 100 porsi.',
            ]);
        }

        return $parsed;
    }
}
