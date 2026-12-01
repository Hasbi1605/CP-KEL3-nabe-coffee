<?php

namespace App\Services\Reservation;

use App\Models\Menu;
use Illuminate\Validation\ValidationException;

class PreorderService
{
    /**
     * Validasi item pre-order terhadap cabang dan ketersediaan menu,
     * lalu hitung harga satuan, subtotal tiap item, dan total di backend.
     *
     * @param  array<int|string, mixed>  $rawItems
     * @return array{items: list<array{menu_id: int, name: string, quantity: int, unit_price: int, subtotal: int, image: string}>, total: int}
     */
    public function resolveAndValidateItems(int $branchId, array $rawItems): array
    {
        $quantitiesByMenuId = $this->normalizeRawItems($rawItems);

        if ($quantitiesByMenuId === []) {
            return [
                'items' => [],
                'total' => 0,
            ];
        }

        $menus = Menu::query()
            ->whereIn('id', array_keys($quantitiesByMenuId))
            ->get()
            ->keyBy('id');

        $items = [];
        $total = 0;

        foreach ($quantitiesByMenuId as $menuId => $quantity) {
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

            $unitPrice = (int) $menu->price;
            $subtotal = $unitPrice * $quantity;
            $total += $subtotal;

            $items[] = [
                'menu_id' => $menu->id,
                'name' => $menu->name,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'subtotal' => $subtotal,
                'image' => $menu->photo ?: 'images/menu/1461023058943-07fcbe16d735.jpg',
            ];
        }

        return [
            'items' => $items,
            'total' => $total,
        ];
    }

    /**
     * Normalisasi input pre-order baik berbentuk peta [menu_id => qty]
     * maupun daftar [['menu_id' => ..., 'quantity' => ...]].
     *
     * @param  array<int|string, mixed>  $rawItems
     * @return array<int, int>
     */
    private function normalizeRawItems(array $rawItems): array
    {
        $normalized = [];

        foreach ($rawItems as $key => $value) {
            if (is_array($value)) {
                $menuId = $this->parsePositiveInt($value['menu_id'] ?? null);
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

                $menuId = $this->parsePositiveInt($key);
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

            $combined = ($normalized[$menuId] ?? 0) + $quantity;
            if ($combined > 100) {
                throw ValidationException::withMessages([
                    'preorder_items' => 'Jumlah per item pre-order maksimal 100 porsi.',
                ]);
            }

            $normalized[$menuId] = $combined;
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
