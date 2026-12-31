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

    /** Tag "Varian: ..." yang memuat harga per ukuran atau pilihan. */
    public static function isPriceTag(mixed $tag): bool
    {
        return is_string($tag) && str_starts_with($tag, 'Varian: ')
            && self::parsePriceOptions(trim(substr($tag, strlen('Varian: ')))) !== [];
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

    /** @var array<string, bool> */
    private static array $cutoutExistsCache = [];

    /**
     * Foto resmi punya versi tanpa latar berukuran seragam. Unggahan admin tidak, jadi hasilnya null.
     */
    public static function resolveCutoutUrl(?string $photo): ?string
    {
        if (! preg_match('#^/?images/menu-drive/([a-z0-9-]+)\.jpg$#', (string) $photo, $match)) {
            return null;
        }

        $path = "images/menu-cutout/{$match[1]}.webp";
        $exists = self::$cutoutExistsCache[$path] ??= is_file(public_path($path));

        return $exists ? asset($path) : null;
    }

    public function photoUrl(): ?string
    {
        return self::resolvePhotoUrl($this->photo);
    }

    /** Keterangan singkat dari tag selain tag varian. */
    public function description(): string
    {
        $tags = collect($this->tags ?? [])
            ->filter(fn (mixed $tag) => is_string($tag) && trim($tag) !== '')
            ->values();
        $variantTag = $tags->first(fn (string $tag) => str_starts_with($tag, 'Varian: '));
        $descriptionTags = $tags->reject(
            fn (string $tag) => $tag === $variantTag || $tag === 'Varian Chicken/Beef'
        );

        return $descriptionTags->isNotEmpty()
            ? $descriptionTags->map(fn (string $tag) => ucfirst($tag))->join(', ').'.'
            : 'Menu pilihan Nabe Coffee, disiapkan segar setiap hari.';
    }

    /**
     * @return array{id: int, branch_id: int, branch_name: string|null, name: string, category: string, description: string, price_options: list<array{label: string, price: int}>, variant: string|null, price: int, image: string|null, image_url: string|null, cutout_url: string|null, thumb_url: string|null, best_seller: bool, promo: bool}
     */
    public function toCatalogArray(bool $hasActivePromotion = false): array
    {
        $variant = $this->variantNote();
        $priceOptions = $this->priceOptions();

        return [
            'id' => $this->id,
            'branch_id' => (int) $this->branch_id,
            'branch_name' => $this->branch?->name,
            'name' => $this->name,
            'category' => MenuCategory::from($this->category)->label(),
            'description' => $this->description(),
            'price_options' => $priceOptions,
            // Keterangan di samping harga tunggal; pilihan yang lebih dari satu sudah lengkap di price_options.
            'variant' => match (count($priceOptions)) {
                0 => $variant,
                1 => $priceOptions[0]['label'] === 'Regular' ? null : $priceOptions[0]['label'],
                default => null,
            },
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
     * Pilihan ukuran, suhu, atau protein beserta harganya. Harga pilihan pertama selalu
     * mengikuti harga menu, jadi perubahan harga oleh admin langsung berlaku.
     *
     * @return list<array{label: string, price: int}>
     */
    public function priceOptions(): array
    {
        $options = self::parsePriceOptions((string) $this->variantNote());

        if ($options !== []) {
            $options[0]['price'] = (int) $this->price;
        }

        return $options;
    }

    /** Harga satu pilihan, atau null kalau pilihannya tidak ada. */
    public function priceOf(string $variant): ?int
    {
        return $variant === ''
            ? (int) $this->price
            : collect($this->priceOptions())->firstWhere('label', $variant)['price'] ?? null;
    }

    private function variantNote(): ?string
    {
        $tag = collect($this->tags ?? [])->first(fn (mixed $tag) => is_string($tag) && str_starts_with($tag, 'Varian: '));

        return $tag === null ? null : trim(substr($tag, strlen('Varian: ')));
    }

    /**
     * Pecah keterangan varian resmi menjadi pilihan dan harganya, mis. "R 27000 / L 32000"
     * atau "Hot/Ice R 22000 / 24000; Ice L 28000". Hasilnya kosong kalau polanya tidak dikenal.
     *
     * @return list<array{label: string, price: int}>
     */
    private static function parsePriceOptions(string $variant): array
    {
        $options = [];

        foreach (explode(';', $variant) as $group) {
            // "Hot/Ice R 22000 / 24000": dua suhu ditulis di depan, harganya berurutan di belakang.
            if (preg_match('#^\s*(\w+)/(\w+) R (\d{4,}) / (\d{4,})\s*$#', $group, $match)) {
                $group = "{$match[1]} {$match[3]} / {$match[2]} {$match[4]}";
            }

            foreach (explode(' / ', $group) as $part) {
                if (! preg_match('/^\s*(\D+?)\s+(\d{4,})\s*$/', $part, $match)) {
                    return [];
                }

                $options[] = [
                    'label' => preg_replace(['/\bR\b/', '/\bL\b/'], ['Regular', 'Large'], $match[1]),
                    'price' => (int) $match[2],
                ];
            }
        }

        return $options;
    }
}
