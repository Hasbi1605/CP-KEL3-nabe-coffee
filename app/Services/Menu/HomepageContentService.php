<?php

namespace App\Services\Menu;

use App\Models\Branch;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use WeakMap;

/** Isi halaman publik yang diatur Owner, disimpan sebagai satu berkas JSON. */
class HomepageContentService
{
    private const FILE = 'cms/homepage-content.json';

    /**
     * @var array<string, string>
     */
    private const DEFAULTS = [
        'outlet_info_title' => 'INFO CABANG NABE COFFEE.',
        'outlet_info_text' => 'Empat cabang Nabe Coffee siap menyambut hari baikmu. Cek alamat, jam operasional, dan peta tiap cabang di bawah ini.',
        'promo_title' => 'PENAWARAN HARI BAIKMU.',
        'promo_text' => 'Promo aktif dari Nabe Coffee untuk menemani kopi dan camilan favoritmu.',
        'instagram_url' => 'https://www.instagram.com/nabecoffee.id/',
    ];

    /** Menu yang tampil di beranda sebelum Owner memilih sendiri. */
    private const DEFAULT_FEATURED = [
        ['name' => 'Eskopsu Nabe', 'description' => 'Kopi susu khas Nabe dengan rasa lembut dan manis.'],
        ['name' => 'Eskopsu Honey', 'description' => 'Kopi susu dengan manisnya madu.'],
        ['name' => 'Eskopsu Aren', 'description' => 'Kopi susu dengan aroma khas gula aren.'],
        ['name' => 'Eskopsu Salted Caramel', 'description' => 'Kopi susu dengan paduan karamel manis dan asin.'],
    ];

    public const FEATURED_LIMIT = 4;

    /** @var WeakMap<Request, array<string, mixed>> */
    private WeakMap $byRequest;

    public function __construct()
    {
        $this->byRequest = new WeakMap;
    }

    /**
     * @return array<string, string>
     */
    public function all(): array
    {
        return array_merge(self::DEFAULTS, array_filter($this->stored(), fn ($value) => is_string($value)));
    }

    public function get(string $key): string
    {
        return $this->all()[$key] ?? '';
    }

    /** @return list<array{name: string, description: string}> */
    public function featured(): array
    {
        $featured = $this->stored()['featured'] ?? null;

        return is_array($featured) ? $this->cleanFeatured($featured) : self::DEFAULT_FEATURED;
    }

    /** @return array{url: string, handle: string} */
    public function instagram(): array
    {
        $url = $this->get('instagram_url');

        return ['url' => $url, 'handle' => '@'.Str::before(trim((string) parse_url($url, PHP_URL_PATH), '/'), '/')];
    }

    /**
     * Cabang yang kontaknya tampil di bagian bawah situs.
     *
     * @param  Collection<int, Branch>  $branches  urut berdasarkan id
     */
    public function mainBranch(Collection $branches): ?Branch
    {
        $id = (int) $this->get('main_branch_id');

        // Sebelum dipilih, cabang utama adalah Soragan.
        $chosen = $id > 0
            ? $branches->firstWhere('id', $id)
            : $branches->first(fn (Branch $branch): bool => str_contains(strtolower((string) $branch->name), 'soragan'));

        return $chosen ?? $branches->first();
    }

    /**
     * @param  array<string, mixed>  $content
     */
    public function update(array $content): void
    {
        try {
            Cache::lock('cms:homepage-content', 5)->block(3, function () use ($content): void {
                $this->clearRequestCache();
                $stored = $this->stored();
                $clean = [];

                foreach (self::DEFAULTS as $key => $default) {
                    $value = $content[$key] ?? null;
                    $clean[$key] = is_string($value) && trim($value) !== '' ? trim($value) : $default;
                }

                // Pilihan menu dan cabang utama hanya berubah bila ikut dikirim.
                $mainBranch = array_key_exists('main_branch_id', $content) ? $content['main_branch_id'] : ($stored['main_branch_id'] ?? null);

                if (filled($mainBranch)) {
                    $clean['main_branch_id'] = (string) $mainBranch;
                }

                $featured = array_key_exists('featured', $content) ? (array) $content['featured'] : ($stored['featured'] ?? null);

                if (is_array($featured)) {
                    $clean['featured'] = $this->cleanFeatured($featured);
                }

                if (! $this->write($clean)) {
                    throw ValidationException::withMessages(['content' => 'Teks halaman utama gagal disimpan. Silakan coba lagi.']);
                }
            });
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['content' => 'Pengaturan halaman utama sedang diperbarui. Silakan coba lagi sebentar.']);
        }
    }

    /** Ikutkan nama baru menu ke daftar beranda. */
    public function renameFeatured(string $old, string $new): void
    {
        try {
            Cache::lock('cms:homepage-content', 5)->block(3, function () use ($old, $new): void {
                $this->clearRequestCache();
                $featured = $this->featured();
                $matches = fn (array $item): bool => mb_strtolower($item['name']) === mb_strtolower($old);

                if (! collect($featured)->contains($matches)) {
                    return;
                }

                $renamed = array_map(fn (array $item): array => $matches($item) ? [...$item, 'name' => $new] : $item, $featured);

                $this->write([...$this->stored(), 'featured' => $this->cleanFeatured($renamed)]);
            });
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['name' => 'Daftar menu beranda sedang diperbarui. Silakan coba lagi sebentar.']);
        }
    }

    /** @return array<string, mixed> */
    private function stored(): array
    {
        $request = app()->bound('request') ? app('request') : null;

        if ($request instanceof Request && isset($this->byRequest[$request])) {
            return $this->byRequest[$request];
        }

        if (! Storage::disk('local')->exists(self::FILE)) {
            $data = [];
        } else {
            $decoded = json_decode((string) Storage::disk('local')->get(self::FILE), true);
            $data = is_array($decoded) ? $decoded : [];
        }

        if ($request instanceof Request) {
            $this->byRequest[$request] = $data;
        }

        return $data;
    }

    private function clearRequestCache(): void
    {
        $request = app()->bound('request') ? app('request') : null;

        if ($request instanceof Request) {
            unset($this->byRequest[$request]);
        }
    }

    /**
     * Buang baris kosong dan nama ganda, lalu batasi jumlahnya.
     *
     * @return list<array{name: string, description: string}>
     */
    private function cleanFeatured(array $rows): array
    {
        return collect($rows)
            ->map(fn (mixed $row): array => [
                'name' => trim((string) (is_array($row) ? ($row['name'] ?? '') : '')),
                'description' => trim((string) (is_array($row) ? ($row['description'] ?? '') : '')),
            ])
            ->filter(fn (array $row): bool => $row['name'] !== '')
            ->unique(fn (array $row): string => mb_strtolower($row['name']))
            ->take(self::FEATURED_LIMIT)
            ->values()
            ->all();
    }

    /** Tulis lewat berkas sementara supaya isi lama tidak rusak bila gagal. */
    private function write(array $content): bool
    {
        $disk = Storage::disk('local');
        $temporary = self::FILE.'.'.Str::uuid().'.tmp';

        if (! $disk->put($temporary, json_encode($content, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) || ! $disk->move($temporary, self::FILE)) {
            $disk->delete($temporary);

            return false;
        }

        $this->clearRequestCache();

        return true;
    }
}
