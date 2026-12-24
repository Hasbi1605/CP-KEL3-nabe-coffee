<?php

namespace App\Services\Menu;

use App\Models\Menu;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Menu pilihan di beranda. Dipilih lewat nama karena tiap cabang punya barisnya sendiri. */
class FeaturedMenuService
{
    public function __construct(private readonly HomepageContentService $content) {}

    /**
     * Menu pilihan yang masih tersedia, urut sesuai pilihan.
     *
     * `image` berupa path atau URL; `framed` menandai foto biasa yang masih punya latar.
     *
     * @return Collection<int, array{name: string, description: string, price: int, flavor: string, image: ?string, size: ?int, framed: bool}>
     */
    public function drinks(): Collection
    {
        $chosen = $this->content->featured();
        $menus = Menu::query()
            ->where('is_available', true)
            ->whereIn('name', array_column($chosen, 'name'))
            ->orderBy('id')
            ->get()
            ->groupBy(fn (Menu $menu): string => mb_strtolower($menu->name));

        return collect($chosen)
            ->map(function (array $item) use ($menus): ?array {
                $rows = $menus->get(mb_strtolower($item['name']));

                if ($rows === null) {
                    return null;
                }

                $menu = $rows->first(fn (Menu $row): bool => filled($row->photo)) ?? $rows->first();

                return [
                    'name' => $item['name'],
                    'description' => $item['description'] !== '' ? $item['description'] : $menu->description(),
                    'price' => (int) $rows->min('price'),
                    ...$this->picture($item['name'], $menu),
                ];
            })
            ->filter()
            ->values();
    }

    /** @return Collection<int, string> nama menu yang tersedia, tanpa pengulangan antar cabang */
    public function options(): Collection
    {
        return Menu::query()
            ->where('is_available', true)
            ->orderBy('name')
            ->pluck('name')
            ->unique(fn (string $name): string => mb_strtolower($name))
            ->values();
    }

    /**
     * Nama pilihan yang sudah tidak tersedia di cabang mana pun.
     *
     * @return list<string>
     */
    public function missing(): array
    {
        $available = $this->options()->map(fn (string $name): string => mb_strtolower($name));

        return collect($this->content->featured())
            ->pluck('name')
            ->reject(fn (string $name): bool => $available->contains(mb_strtolower($name)))
            ->values()
            ->all();
    }

    /** Ikutkan perubahan nama menu, kecuali nama lamanya masih dipakai menu lain. */
    public function renamed(string $old, string $new): void
    {
        if (! Menu::query()->where('name', $old)->exists()) {
            $this->content->renameFeatured($old, $new);
        }
    }

    /**
     * Gambar khusus beranda bila ada, selain itu foto menunya sendiri.
     *
     * @return array{flavor: string, image: ?string, size: ?int, framed: bool}
     */
    private function picture(string $name, Menu $menu): array
    {
        // Nama berkas foto resmi membuat gambar khususnya tetap terpakai setelah menu diganti nama.
        preg_match('#^/?images/menu-drive/([a-z0-9-]+)\.jpg$#', (string) $menu->photo, $official);

        foreach (array_filter([Str::slug($name), $official[1] ?? null]) as $file) {
            if (is_file(public_path("images/signature/{$file}.webp"))) {
                return ['flavor' => $file, 'image' => "images/signature/{$file}.webp", 'size' => 900, 'framed' => false];
            }
        }

        $cutout = Menu::resolveCutoutUrl($menu->photo);

        return [
            'flavor' => Str::slug($name),
            'image' => $cutout ?? $menu->photoUrl(),
            'size' => $cutout !== null ? 800 : null,
            'framed' => $cutout === null,
        ];
    }
}
