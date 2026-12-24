<?php

namespace App\Http\Requests\Admin;

use App\Services\Menu\FeaturedMenuService;
use App\Services\Menu\HomepageContentService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HomepageContentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isOwner() === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'content' => ['nullable', 'array'],
            'content.outlet_info_title' => ['nullable', 'string', 'max:255'],
            'content.outlet_info_text' => ['nullable', 'string', 'max:2000'],
            'content.promo_title' => ['nullable', 'string', 'max:255'],
            'content.promo_text' => ['nullable', 'string', 'max:2000'],
            // Hanya alamat profil Instagram, boleh dengan parameter bagikan.
            'content.instagram_url' => ['nullable', 'string', 'max:255', 'regex:#^https://(www\.)?instagram\.com/[A-Za-z0-9._]{1,30}/?(\?[^\s]*)?$#'],
            'content.main_branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'content.featured' => ['nullable', 'array', 'max:'.HomepageContentService::FEATURED_LIMIT],
            'content.featured.*.name' => ['nullable', 'string', 'distinct:ignore_case', Rule::in($this->allowedMenuNames())],
            'content.featured.*.description' => ['nullable', 'string', 'max:120'],
        ];
    }

    /**
     * Menu yang tersedia, ditambah yang sudah terpilih supaya tidak hilang saat stoknya habis sementara.
     *
     * @return list<string>
     */
    private function allowedMenuNames(): array
    {
        return app(FeaturedMenuService::class)->options()
            ->merge(array_column(app(HomepageContentService::class)->featured(), 'name'))
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'content.outlet_info_title.max' => 'Judul info outlet maksimal 255 karakter.',
            'content.outlet_info_text.max' => 'Teks info outlet maksimal 2000 karakter.',
            'content.promo_title.max' => 'Judul promo maksimal 255 karakter.',
            'content.promo_text.max' => 'Teks promo maksimal 2000 karakter.',
            'content.instagram_url.*' => 'Isi alamat profil Instagram, contoh: https://www.instagram.com/nabecoffee.id/',
            'content.main_branch_id.*' => 'Cabang utama yang dipilih tidak ditemukan.',
            'content.featured.*' => 'Pilih paling banyak 4 menu.',
            'content.featured.*.name.distinct' => 'Menu ini sudah dipilih di urutan lain.',
            'content.featured.*.name.in' => 'Menu ini tidak tersedia.',
            'content.featured.*.description.max' => 'Keterangan menu maksimal 120 karakter.',
        ];
    }
}
