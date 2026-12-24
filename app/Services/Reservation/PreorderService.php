<?php

namespace App\Services\Reservation;

use App\Models\Menu;
use App\Models\ReservationItem;
use Illuminate\Validation\ValidationException;

class PreorderService
{
    /**
     * Validasi item pre-order terhadap cabang dan ketersediaan menu,
     * lalu hitung harga satuan, subtotal tiap item, dan total di backend.
     *
     * @param  array<int|string, mixed>  $rawItems
     * @return array{items: list<array{menu_id: int, name: string, variant: string, label: string, quantity: int, unit_price: int, subtotal: int, image: string|null}>, total: int}
     */
    public function resolveAndValidateItems(int $branchId, array $rawItems): array
    {
        $picks = $this->normalizeRawItems($rawItems);

        if ($picks === []) {
            return [
                'items' => [],
                'total' => 0,
            ];
        }

        $menus = Menu::query()
            ->whereIn('id', array_unique(array_column($picks, 'menu_id')))
            ->get()
            ->keyBy('id');

        $items = [];
        $total = 0;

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
            $subtotal = $unitPrice * $quantity;
            $total += $subtotal;

            $items[] = [
                'menu_id' => $menu->id,
                'name' => $menu->name,
                'variant' => $variant,
                'label' => ReservationItem::labelFor($menu->name, $variant),
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'subtotal' => $subtotal,
                'image' => $menu->photo ?: null,
            ];
        }

        return [
            'items' => $items,
            'total' => $total,
        ];
    }

    /** Harga selalu diambil dari data menu; pilihan yang tidak dikenal ditolak. */
    private function unitPrice(Menu $menu, string $variant): int
    {
        if ($variant === '') {
            return (int) $menu->price;
        }

        foreach ($menu->priceOptions() as $option) {
            if ($option['label'] === $variant) {
                return $option['price'];
            }
        }

        throw ValidationException::withMessages([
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
