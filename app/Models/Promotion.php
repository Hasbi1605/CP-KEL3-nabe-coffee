<?php

namespace App\Models;

use App\Enums\MenuCategory;
use App\Enums\PromotionKind;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Promotion extends Model
{
    use HasFactory;

    protected $fillable = [
        'title', 'kind', 'description', 'starts_at', 'ends_at',
        'terms', 'banner', 'branch_id',
        'price', 'discount_type', 'discount_value', 'applies_to', 'items',
    ];

    protected $casts = [
        'kind' => PromotionKind::class,
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'price' => 'integer',
        'discount_value' => 'integer',
        'items' => 'array',
    ];

    protected $attributes = ['kind' => 'info'];

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Promo yang sedang berjalan saat ini. branch_id null artinya
     * berlaku untuk semua cabang.
     */
    public function scopeActiveNow($query)
    {
        $now = now();

        return $query->where('starts_at', '<=', $now)
            ->where('ends_at', '>=', $now);
    }

    public function scopeForBranch($query, ?int $branchId)
    {
        return $query->where(function ($q) use ($branchId): void {
            $q->whereNull('branch_id');

            if ($branchId !== null) {
                $q->orWhere('branch_id', $branchId);
            }
        });
    }

    /** Promo yang mengubah harga pre-order, bukan sekadar pengumuman. */
    public function isOrderable(): bool
    {
        return $this->kind !== PromotionKind::Info;
    }

    /** Harga promo dipakai untuk kunjungan di dalam periodenya. */
    public function coversVisit(CarbonInterface $visit): bool
    {
        return $visit->betweenIncluded($this->starts_at, $this->ends_at);
    }

    public function discounts(Menu $menu): bool
    {
        if ($this->kind !== PromotionKind::Discount || ($this->branch_id !== null && $this->branch_id !== $menu->branch_id)) {
            return false;
        }

        return match ($this->applies_to) {
            'all' => true,
            'menus' => in_array($menu->name, array_column($this->items ?? [], 'name'), true),
            default => $this->applies_to === $menu->category,
        };
    }

    /** Menu yang disebut promo ini. Pengumuman biasa tidak menunjuk menu mana pun. */
    public function includes(Menu $menu): bool
    {
        return match ($this->kind) {
            PromotionKind::Discount => $this->discounts($menu),
            PromotionKind::Bundle => ($this->branch_id === null || $this->branch_id === $menu->branch_id)
                && in_array($menu->name, array_column($this->items ?? [], 'name'), true),
            PromotionKind::Info => false,
        };
    }

    /** Potongan untuk satu porsi, tidak pernah melebihi harganya. */
    public function discountOn(int $price): int
    {
        $discount = $this->discount_type === 'percent'
            ? (int) round($price * $this->discount_value / 100)
            : (int) $this->discount_value;

        return min($price, $discount);
    }

    /** Mis. "Diskon 20%, semua Kopi". */
    public function discountLabel(): string
    {
        $value = $this->discount_type === 'percent'
            ? $this->discount_value.'%'
            : 'Rp'.number_format((int) $this->discount_value, 0, ',', '.');

        return "Diskon {$value}, ".match ($this->applies_to) {
            'all' => 'semua menu',
            'menus' => implode(', ', array_column($this->items ?? [], 'name')),
            default => 'semua '.(MenuCategory::tryFrom((string) $this->applies_to)?->label() ?? 'menu'),
        };
    }
}
