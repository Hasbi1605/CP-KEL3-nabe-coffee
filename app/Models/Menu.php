<?php

namespace App\Models;

use App\Enums\MenuCategory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Menu extends Model
{
    use HasFactory;

    /** Nilai kategori sesuai enum di migration resmi (1.1). */
    public const CATEGORIES = ['coffee', 'non_coffee', 'heavy_meal', 'snack'];

    public const CATEGORY_LABELS = [
        'coffee' => 'Kopi',
        'non_coffee' => 'Non-Kopi',
        'heavy_meal' => 'Makanan Berat',
        'snack' => 'Camilan',
    ];

    protected $fillable = [
        'branch_id', 'name', 'category', 'price',
        'photo', 'tags', 'is_best_seller', 'is_available',
    ];

    protected $casts = [
        'tags' => 'array',
        'is_best_seller' => 'boolean',
        'is_available' => 'boolean',
    ];

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function reservationItems()
    {
        return $this->hasMany(ReservationItem::class);
    }

    public static function resolvePhotoUrl(?string $photo): ?string
    {
        if ($photo === null || trim($photo) === '') {
            return null;
        }

        if (str_starts_with($photo, 'http://') || str_starts_with($photo, 'https://')) {
            return $photo;
        }

        $trimmed = ltrim($photo, '/');

        if (str_starts_with($trimmed, 'images/') || str_starts_with($trimmed, 'storage/')) {
            return asset($trimmed);
        }

        return asset('storage/'.$trimmed);
    }

    public function photoUrl(): ?string
    {
        return self::resolvePhotoUrl($this->photo);
    }

    /**
     * @return array{id: int, branch_id: int, branch_name: string|null, name: string, category: string, description: string, price: int, image: string|null, image_url: string|null, best_seller: bool, promo: bool}
     */
    public function toCatalogArray(bool $hasActivePromotion = false): array
    {
        $tags = collect($this->tags ?? []);
        $description = $tags->isNotEmpty()
            ? $tags->map(fn (string $tag) => ucfirst($tag))->join(', ').'.'
            : 'Menu pilihan Nabe Coffee, disiapkan segar setiap hari.';

        return [
            'id' => $this->id,
            'branch_id' => (int) $this->branch_id,
            'branch_name' => $this->branch?->name,
            'name' => $this->name,
            'category' => MenuCategory::from($this->category)->label(),
            'description' => $description,
            'price' => (int) $this->price,
            'image' => $this->photo ?: null,
            'image_url' => $this->photoUrl(),
            'best_seller' => (bool) $this->is_best_seller,
            'promo' => $hasActivePromotion,
        ];
    }
}
