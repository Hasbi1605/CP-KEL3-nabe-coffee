<?php

namespace App\Console\Commands;

use App\Models\Menu;
use App\Models\Promotion;
use App\Services\Media\PhotoStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\File\File;

/** Ubah foto menu dan banner promo yang diunggah sebelum konversi otomatis ada. Aman diulang. */
class ConvertPhotosCommand extends Command
{
    protected $signature = 'photos:webp';

    protected $description = 'Ubah foto unggahan admin yang lama menjadi WebP (tugas 3.4)';

    public function handle(): int
    {
        $disk = Storage::disk('public');
        $converted = 0;

        foreach ([[Menu::class, 'photo', 'menus'], [Promotion::class, 'banner', 'promotions']] as [$model, $column, $folder]) {
            $paths = $model::query()->whereNotNull($column)->distinct()->pluck($column)
                ->filter(fn (string $path): bool => str_starts_with($path, $folder.'/') && ! str_ends_with($path, '.webp') && $disk->exists($path));

            foreach ($paths as $old) {
                $new = PhotoStore::store(new File($disk->path($old)), $folder);

                if ($new === false || ! str_ends_with($new, '.webp')) {
                    if ($new !== false) {
                        PhotoStore::delete($new);
                    }
                    $this->warn("Dilewati, tidak bisa diubah: {$old}");

                    continue;
                }

                $before = $disk->size($old);
                $model::query()->where($column, $old)->update([$column => $new]);
                $disk->delete($old);
                $converted++;
                $this->line(sprintf('%s: %d KB menjadi %d KB', $old, $before / 1024, $disk->size($new) / 1024));
            }
        }

        $this->info("{$converted} foto diubah menjadi WebP.");

        return self::SUCCESS;
    }
}
