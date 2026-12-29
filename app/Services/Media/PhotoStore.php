<?php

namespace App\Services\Media;

use GdImage;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\File\File;

/**
 * Menyimpan foto unggahan admin sebagai WebP, lengkap dengan ukuran kecil untuk HP.
 * Metadata foto (termasuk lokasi pengambilan) ikut hilang karena gambarnya ditulis ulang.
 */
class PhotoStore
{
    /** Batas sisi terpanjang foto. */
    public const MAX_WIDTH = 1600;

    private const SMALL_WIDTH = 640;

    /** Foto di atas 24 megapiksel tidak dibuka supaya memori server tidak habis. */
    private const MAX_PIXELS = 24_000_000;

    /** @return string|false path di disk public, atau false bila gagal diproses/ditulis */
    public static function store(File $file, string $folder): string|false
    {
        $image = self::read($file);

        // Jangan pernah menulis berkas mentah tanpa re-encode WebP: menolak gambar rusak,
        // polyglot, maupun gambar raksasa (>24 MP) secara aman (fail-closed).
        if ($image === null) {
            return false;
        }

        $name = Str::random(40).'.webp';
        $path = self::write($image, $folder, $name);

        if ($path !== false && imagesx($image) > self::SMALL_WIDTH) {
            self::write(self::fit($image, self::SMALL_WIDTH), $folder.'/w'.self::SMALL_WIDTH, $name);
        }

        return $path;
    }

    /** Hapus foto unggahan beserta ukuran kecilnya. */
    public static function delete(string $path): void
    {
        Storage::disk('public')->delete([$path, dirname($path).'/w'.self::SMALL_WIDTH.'/'.basename($path)]);
    }

    /** Hapus hanya berkas unggahan admin. Foto bawaan repo (images/...) dan alamat luar dibiarkan. */
    public static function deleteUpload(?string $path): void
    {
        $path = preg_replace('#^/?(storage/)?#', '', (string) $path);

        if ($path !== '' && ! str_starts_with($path, 'images/') && ! str_contains($path, '://') && ! str_contains($path, '..')) {
            self::delete($path);
        }
    }

    private static function read(File $file): ?GdImage
    {
        $path = $file->getPathname();
        $size = function_exists('imagewebp') ? @getimagesize($path) : false;

        if ($size === false || $size[0] * $size[1] > self::MAX_PIXELS) {
            return null;
        }

        $image = @imagecreatefromstring((string) file_get_contents($path));

        if ($image === false) {
            return null;
        }

        imagepalettetotruecolor($image);
        $image = self::fit($image, self::MAX_WIDTH);

        // Foto HP sering disimpan miring dengan catatan arah di metadatanya.
        $orientation = $size[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')
            ? (@exif_read_data($path)['Orientation'] ?? 1)
            : 1;
        $angle = [3 => 180, 6 => -90, 8 => 90][$orientation] ?? 0;

        return $angle === 0 ? $image : (imagerotate($image, $angle, 0) ?: $image);
    }

    private static function fit(GdImage $image, int $maxWidth): GdImage
    {
        // Foto tegak dibatasi tingginya juga supaya tidak ikut membesar.
        $width = max(1, (int) round(min($maxWidth, imagesx($image), imagesx($image) * self::MAX_WIDTH / imagesy($image))));
        $height = max(1, (int) round(imagesy($image) * $width / imagesx($image)));
        $result = imagecreatetruecolor($width, $height);
        imagealphablending($result, false);
        imagesavealpha($result, true);
        imagecopyresampled($result, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));

        return $result;
    }

    private static function write(GdImage $image, string $folder, string $name): string|false
    {
        $temporary = tempnam(sys_get_temp_dir(), 'foto');

        try {
            return imagewebp($image, $temporary, 80)
                ? Storage::disk('public')->putFileAs($folder, new File($temporary), $name)
                : false;
        } finally {
            @unlink($temporary);
        }
    }
}
