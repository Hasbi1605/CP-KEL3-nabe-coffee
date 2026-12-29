<?php

namespace App\Http\Requests\Admin;

use App\Models\Menu;
use App\Rules\MaxImagePixels;
use App\Services\Menu\MenuPriceService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MenuRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Form mengirim tag sebagai teks dipisah koma; skema resmi (1.1)
     * menyimpan tags sebagai JSON (array). Ubah dulu sebelum validasi.
     */
    protected function prepareForValidation(): void
    {
        $tags = $this->input('tags');

        if (is_string($tags)) {
            $this->merge([
                'tags' => array_values(array_filter(array_map(
                    fn (string $tag): string => trim($tag),
                    explode(',', $tags)
                ))),
            ]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * Kategori mengikuti enum resmi (1.1): coffee, non_coffee,
     * heavy_meal, snack.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'exists:branches,id'],
            'name' => ['required', 'string', 'max:255', $this->uniqueInBranch(...)],
            'category' => ['required', Rule::in(Menu::CATEGORIES)],
            'price' => ['required', 'integer', 'min:0', 'max:10000000'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'dimensions:max_width=6000,max_height=6000', new MaxImagePixels, 'max:2048'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:100'],
            'is_best_seller' => ['sometimes', 'boolean'],
            'is_available' => ['sometimes', 'boolean'],
            'apply_to' => ['nullable', 'array'],
            // Hanya menu bernama sama (sebelum diubah) di cabang lain.
            'apply_to.*' => ['integer', Rule::in($this->siblingIds())],
        ];
    }

    /** Promo dan reservasi mengenali menu dari namanya, jadi satu cabang tidak boleh punya dua yang sama. */
    private function uniqueInBranch(string $attribute, mixed $value, Closure $fail): void
    {
        $menu = $this->route('menu');
        $same = fn (string $name): bool => mb_strtolower(trim($name)) === mb_strtolower(trim((string) $value));

        if ($menu instanceof Menu && $menu->branch_id === $this->integer('branch_id') && $same($menu->name)) {
            return;
        }

        if (Menu::query()->where('branch_id', $this->integer('branch_id'))->pluck('name')->contains($same)) {
            $fail('Cabang ini sudah punya menu dengan nama itu.');
        }
    }

    /** @return list<int> */
    private function siblingIds(): array
    {
        $menu = $this->route('menu');

        return $menu instanceof Menu ? app(MenuPriceService::class)->siblings($menu)->modelKeys() : [];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'branch_id.required' => 'Cabang wajib dipilih.',
            'branch_id.exists' => 'Cabang yang dipilih tidak ditemukan.',
            'name.required' => 'Nama menu wajib diisi.',
            'name.max' => 'Nama menu maksimal 255 karakter.',
            'category.required' => 'Kategori menu wajib dipilih.',
            'category.in' => 'Kategori menu harus salah satu dari: kopi, non-kopi, makanan berat, atau camilan.',
            'price.required' => 'Harga menu wajib diisi.',
            'price.integer' => 'Harga menu harus berupa angka.',
            'price.min' => 'Harga menu tidak boleh kurang dari 0.',
            'price.max' => 'Harga menu maksimal Rp 10.000.000.',
            'photo.image' => 'Foto menu harus berupa gambar.',
            'photo.mimes' => 'Foto menu harus berformat JPG, PNG, atau WebP.',
            'photo.dimensions' => 'Resolusi foto menu maksimal 6000 × 6000 piksel.',
            'photo.uploaded' => 'Foto menu gagal diunggah. Pastikan ukurannya maksimal 2 MB.',
            'photo.max' => 'Ukuran foto menu maksimal 2 MB.',
            'tags.array' => 'Tag menu harus berupa daftar tag.',
            'tags.*.max' => 'Setiap tag menu maksimal 100 karakter.',
            'is_best_seller.boolean' => 'Penanda terlaris harus berupa ya atau tidak.',
            'is_available.boolean' => 'Penanda ketersediaan harus berupa ya atau tidak.',
            'apply_to.array' => 'Pilihan cabang tidak valid.',
            'apply_to.*.integer' => 'Pilihan cabang tidak valid.',
            'apply_to.*.in' => 'Pilihan cabang tidak cocok dengan menu ini.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'branch_id' => 'cabang',
            'name' => 'nama menu',
            'category' => 'kategori',
            'price' => 'harga',
            'photo' => 'foto menu',
            'tags' => 'tag',
            'is_best_seller' => 'terlaris',
            'is_available' => 'ketersediaan',
        ];
    }
}
