<?php

namespace App\Services\Media;

use Illuminate\Support\Facades\Storage;

/**
 * Ukuran kecil dari foto di public/images dan unggahan admin (PhotoStore), disimpan sebagai
 * WebP di subfolder lebarnya:
 * images/branches/batikan.jpg punya images/branches/w640/batikan.webp.
 */
class ImageVariants
{
    private const WIDTHS = [200, 320, 540, 640, 1000, 1280, 1600];

    /** @var array<string, bool> Cache lookup is_file khusus aset statis repo (images/...). */
    private static array $staticFileCache = [];

    /** @return array<int, string> URL per lebar; kosong bila foto tidak punya ukuran kecil. */
    public static function for(?string $image): array
    {
        $path = self::path($image);

        if (! preg_match('#^(images/(?:[a-z-]+/)+|storage/(?:branches|menus|promotions)/)([A-Za-z0-9_-]+)\.(?:jpg|png|webp)$#', $path, $match)) {
            return [];
        }

        $urls = [];

        foreach (self::WIDTHS as $width) {
            $variant = "{$match[1]}w{$width}/{$match[2]}.webp";

            if (self::exists($variant)) {
                $urls[$width] = asset($variant);
            }
        }

        return $urls;
    }

    /** Ukuran terkecil yang masih selebar $width, atau foto aslinya. */
    public static function url(?string $image, int $width): ?string
    {
        foreach (self::for($image) as $size => $url) {
            if ($size >= $width) {
                return $url;
            }
        }

        return $image;
    }

    /** Foto asli WebP ikut ditawarkan sebagai ukuran terbesar bila lebarnya diketahui. */
    public static function srcset(?string $image, ?int $originalWidth = null): ?string
    {
        $urls = self::for($image);

        if ($urls === []) {
            return null;
        }

        if (str_starts_with(self::path($image), 'storage/')) {
            $originalWidth = PhotoStore::MAX_WIDTH;
        }

        if ($originalWidth !== null && str_ends_with((string) $image, '.webp')) {
            $urls[$originalWidth] ??= asset(self::path($image));
        }

        return collect($urls)->map(fn (string $url, int $width): string => "{$url} {$width}w")->implode(', ');
    }

    private static function exists(string $path): bool
    {
        if (str_starts_with($path, 'storage/')) {
            return Storage::disk('public')->exists(substr($path, strlen('storage/')));
        }

        return self::$staticFileCache[$path] ??= is_file(public_path($path));
    }

    private static function path(?string $image): string
    {
        $base = asset('').'/';
        $image = (string) $image;

        return ltrim(str_starts_with($image, rtrim($base, '/').'/') ? substr($image, strlen(rtrim($base, '/'))) : $image, '/');
    }
}
