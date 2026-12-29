<?php

namespace App\Http\Requests\Admin;

use App\Enums\MenuCategory;
use App\Enums\PromotionKind;
use App\Models\Menu;
use App\Models\Promotion;
use App\Models\ReservationItem;
use App\Rules\MaxImagePixels;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PromotionRequest extends FormRequest
{
    /** @var array<string, array{name: string, variant: string, price: int|null, prices: array<int, int>}>|null */
    private ?array $choices = null;

    public function authorize(): bool
    {
        return $this->user()?->isOwner() === true;
    }

    /** Baris isi paket yang kosong diabaikan. Formulir lama tanpa jenis dianggap info. */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'kind' => $this->input('kind', PromotionKind::Info->value),
            'items' => array_values(array_filter(
                (array) $this->input('items', []),
                fn (mixed $item): bool => is_array($item) && filled($item['menu'] ?? null),
            )),
        ]);
    }

    /**
     * Pilihan isi paket: nama menu beserta ukurannya, dengan harga termurah antar cabang
     * (`price`) dan harga di tiap cabang (`prices`).
     * Isi lama tetap boleh disimpan walau menunya sudah tidak dijual.
     *
     * @return array<string, array{name: string, variant: string, price: int|null, prices: array<int, int>}>
     */
    public static function menuChoices(?Promotion $promotion = null): array
    {
        $choices = [];

        foreach (Menu::query()->orderBy('name')->orderBy('price')->get() as $menu) {
            $options = $menu->priceOptions();

            foreach (count($options) > 1 ? $options : [['label' => '', 'price' => (int) $menu->price]] as $option) {
                $label = ReservationItem::labelFor($menu->name, $option['label']);
                $choices[$label] ??= ['name' => $menu->name, 'variant' => $option['label'], 'price' => $option['price'], 'prices' => []];
                $choices[$label]['prices'][$menu->branch_id] ??= $option['price'];
            }
        }

        foreach ($promotion?->kind === PromotionKind::Bundle ? $promotion->items : [] as $item) {
            $choices[ReservationItem::labelFor($item['name'], $item['variant'])] ??= ['name' => $item['name'], 'variant' => $item['variant'], 'price' => null, 'prices' => []];
        }

        return $choices;
    }

    /** @return array<string, array{name: string, variant: string, price: int|null, prices: array<int, int>}> */
    private function bundleChoices(): array
    {
        $promotion = $this->route('promotion');

        return $this->choices ??= self::menuChoices($promotion instanceof Promotion ? $promotion : null);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || $this->input('kind') !== PromotionKind::Bundle->value) {
                return;
            }

            $prices = array_map(function (array $item): ?int {
                $choice = $this->bundleChoices()[$item['menu']];
                $price = $choice['prices'][$this->integer('branch_id')] ?? $choice['price'];

                return $price === null ? null : $price * (int) $item['quantity'];
            }, $this->input('items'));

            if (! in_array(null, $prices, true) && (int) $this->input('price') >= array_sum($prices)) {
                $validator->errors()->add('price', 'Harga paket harus lebih murah dari harga normalnya, Rp'.number_format(array_sum($prices), 0, ',', '.').'.');
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'kind' => ['required', Rule::enum(PromotionKind::class)],
            'price' => ['exclude_unless:kind,bundle', 'required', 'integer', 'min:1', 'max:10000000'],
            'items' => ['exclude_unless:kind,bundle', 'required', 'array', 'max:8'],
            'items.*.menu' => ['required', 'string', Rule::in(array_keys($this->bundleChoices()))],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:20'],
            'discount_type' => ['exclude_unless:kind,discount', 'required', 'in:percent,amount'],
            'discount_value' => ['exclude_unless:kind,discount', 'required', 'integer', 'min:1', $this->input('discount_type') === 'percent' ? 'max:100' : 'max:10000000'],
            'applies_to' => ['exclude_unless:kind,discount', 'required', Rule::in(['all', 'menus', ...array_column(MenuCategory::cases(), 'value')])],
            'menus' => ['exclude_unless:applies_to,menus', 'exclude_unless:kind,discount', 'required', 'array'],
            'menus.*' => ['string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after_or_equal:starts_at'],
            'terms' => ['nullable', 'string', 'max:2000'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'banner' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'dimensions:max_width=6000,max_height=6000', new MaxImagePixels, 'max:2048'],
            'remove_banner' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'price.required' => 'Harga paket wajib diisi.',
            'price.*' => 'Harga paket harus berupa angka, minimal Rp1.',
            'items.required' => 'Pilih minimal satu menu untuk isi paket.',
            'items.max' => 'Isi paket maksimal 8 menu.',
            'items.*.menu.*' => 'Pilih menu yang tersedia untuk isi paket.',
            'items.*.quantity.*' => 'Jumlah tiap isi paket antara 1 dan 20.',
            'discount_type.*' => 'Pilih potongan persen atau rupiah.',
            'discount_value.required' => 'Besar potongan wajib diisi.',
            'discount_value.max' => 'Potongan terlalu besar.',
            'discount_value.*' => 'Besar potongan harus berupa angka, minimal 1.',
            'applies_to.*' => 'Pilih menu yang mendapat diskon.',
            'menus.required' => 'Centang minimal satu menu yang mendapat diskon.',
            'title.required' => 'Judul promo wajib diisi.',
            'title.string' => 'Judul promo harus berupa teks.',
            'title.max' => 'Judul promo maksimal 255 karakter.',
            'description.string' => 'Deskripsi promo harus berupa teks.',
            'description.max' => 'Deskripsi promo maksimal 2000 karakter.',
            'starts_at.required' => 'Tanggal mulai promo wajib diisi.',
            'starts_at.date' => 'Tanggal mulai promo tidak valid.',
            'ends_at.required' => 'Tanggal selesai promo wajib diisi.',
            'ends_at.date' => 'Tanggal selesai promo tidak valid.',
            'ends_at.after_or_equal' => 'Tanggal selesai harus setelah atau sama dengan tanggal mulai.',
            'terms.string' => 'Syarat dan ketentuan harus berupa teks.',
            'terms.max' => 'Syarat dan ketentuan maksimal 2000 karakter.',
            'branch_id.integer' => 'Cabang tidak valid.',
            'branch_id.exists' => 'Cabang tidak ditemukan.',
            'banner.image' => 'Banner harus berupa gambar.',
            'banner.mimes' => 'Banner harus JPG, PNG, atau WebP.',
            'banner.dimensions' => 'Resolusi banner maksimal 6000 × 6000 piksel.',
            'banner.uploaded' => 'Banner gagal diunggah. Pastikan ukurannya maksimal 2 MB.',
            'banner.max' => 'Banner maksimal 2 MB.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function promotionData(): array
    {
        $data = $this->only(['title', 'description', 'starts_at', 'ends_at', 'terms', 'branch_id']);
        $data['branch_id'] = $data['branch_id'] ?? null;
        if ($data['branch_id'] === '') {
            $data['branch_id'] = null;
        }

        // Kolom milik jenis promo lain dikosongkan saat jenisnya diganti.
        $validated = $this->validated();
        $data['kind'] = $validated['kind'];
        foreach (['price', 'discount_type', 'discount_value', 'applies_to'] as $column) {
            $data[$column] = $validated[$column] ?? null;
        }
        $data['items'] = match (true) {
            isset($validated['menus']) => array_map(fn (string $name): array => ['name' => $name], $validated['menus']),
            $data['kind'] === PromotionKind::Bundle->value => $this->bundleItems($validated['items']),
            default => null,
        };

        return $data;
    }

    /**
     * Menu yang ditulis dua kali digabung jumlahnya.
     *
     * @param  list<array{menu: string, quantity: int|string}>  $rows
     * @return list<array{name: string, variant: string, quantity: int}>
     */
    private function bundleItems(array $rows): array
    {
        $items = [];

        foreach ($rows as ['menu' => $label, 'quantity' => $quantity]) {
            $choice = $this->bundleChoices()[$label];
            $items[$label] ??= ['name' => $choice['name'], 'variant' => $choice['variant'], 'quantity' => 0];
            $items[$label]['quantity'] += (int) $quantity;
        }

        return array_values($items);
    }
}
