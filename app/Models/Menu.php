<?php

namespace App\Models;

use App\Enums\MenuCategory;
use App\Services\Media\ImageVariants;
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

    /**
     * Foto resmi punya versi tanpa latar berukuran seragam. Unggahan admin tidak, jadi hasilnya null.
     */
    public static function resolveCutoutUrl(?string $photo): ?string
    {
        if (! preg_match('#^/?images/menu-drive/([a-z0-9-]+)\.jpg$#', (string) $photo, $match)) {
            return null;
        }

        $path = "images/menu-cutout/{$match[1]}.webp";

        return is_file(public_path($path)) ? asset($path) : null;
    }

    public function photoUrl(): ?string
    {
        return self::resolvePhotoUrl($this->photo);
    }

    /**
     * @return array{id: int, branch_id: int, branch_name: string|null, name: string, category: string, description: string, variant: string|null, price: int, image: string|null, image_url: string|null, cutout_url: string|null, thumb_url: string|null, best_seller: bool, promo: bool}
     */
    public function toCatalogArray(bool $hasActivePromotion = false): array
    {
        $tags = collect($this->tags ?? [])
            ->filter(fn (mixed $tag) => is_string($tag) && trim($tag) !== '')
            ->values();
        $variantTag = $tags->first(
            fn (string $tag) => str_starts_with($tag, 'Varian: ')
        );
        $variant = $variantTag !== null
            ? self::formatVariantLabel(substr($variantTag, strlen('Varian: ')))
            : null;
        $descriptionTags = $tags->reject(
            fn (string $tag) => $tag === $variantTag || $tag === 'Varian Chicken/Beef'
        );
        $description = $descriptionTags->isNotEmpty()
            ? $descriptionTags->map(fn (string $tag) => ucfirst($tag))->join(', ').'.'
            : 'Menu pilihan Nabe Coffee, disiapkan segar setiap hari.';

        return [
            'id' => $this->id,
            'branch_id' => (int) $this->branch_id,
            'branch_name' => $this->branch?->name,
            'name' => $this->name,
            'category' => MenuCategory::from($this->category)->label(),
            'description' => $description,
            'variant' => $variant,
            'price' => (int) $this->price,
            'image' => $this->photo ?: null,
            'image_url' => $this->photoUrl(),
            'cutout_url' => $cutout = self::resolveCutoutUrl($this->photo),
            'thumb_url' => ImageVariants::url($cutout ?? $this->photoUrl(), 200),
            'best_seller' => (bool) $this->is_best_seller,
            'promo' => $hasActivePromotion,
        ];
    }

    /**
     * Format label varian resmi (mis. "R 27000 / L 32000" atau
     * "Hot/Ice R 22000 / 24000; Ice L 28000") menjadi teks harga yang
     * mudah dibaca tanpa mengubah makna ukuran/suhu/proteinnya.
     */
    private static function formatVariantLabel(string $variant): string
    {
        return preg_replace_callback(
            '/\b(\d{4,})\b/',
            fn (array $matches) => 'Rp'.number_format((int) $matches[1], 0, ',', '.'),
            trim($variant),
        ) ?? trim($variant);
    }
}
