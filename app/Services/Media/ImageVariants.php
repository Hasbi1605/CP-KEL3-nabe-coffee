<?php

namespace App\Services\Media;

/**
 * Ukuran kecil dari foto di public/images, disimpan sebagai WebP di subfolder lebarnya:
 * images/branches/batikan.jpg punya images/branches/w640/batikan.webp.
 */
class ImageVariants
{
    private const WIDTHS = [200, 320, 540, 640, 1000, 1280, 1600];

    /** @return array<int, string> URL per lebar; kosong untuk unggahan admin yang tidak punya ukuran kecil. */
    public static function for(?string $image): array
    {
        $path = self::path($image);

        if (! preg_match('#^(images/(?:[a-z-]+/)+)([a-z0-9_-]+)\.(?:jpg|png|webp)$#', $path, $match)) {
            return [];
        }

        $urls = [];

        foreach (self::WIDTHS as $width) {
            $variant = "{$match[1]}w{$width}/{$match[2]}.webp";

            if (is_file(public_path($variant))) {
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

        if ($originalWidth !== null && str_ends_with((string) $image, '.webp')) {
            $urls[$originalWidth] ??= asset(self::path($image));
        }

        return collect($urls)->map(fn (string $url, int $width): string => "{$url} {$width}w")->implode(', ');
    }

    private static function path(?string $image): string
    {
        $base = asset('').'/';
        $image = (string) $image;

        return ltrim(str_starts_with($image, rtrim($base, '/').'/') ? substr($image, strlen(rtrim($base, '/'))) : $image, '/');
    }
}
