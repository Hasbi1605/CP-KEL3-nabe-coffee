<?php

namespace App\Http\Requests\Admin;

use App\Services\QuotaExtensionService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ExtendQuotaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isOwner();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'until' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.today()->addDays(QuotaExtensionService::MAX_DAYS)->toDateString()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'branch_id.exists' => 'Cabang tidak ditemukan.',
            'until.required' => 'Isi tanggal akhir.',
            'until.date_format' => 'Tanggal akhir tidak valid.',
            'until.after_or_equal' => 'Tanggal akhir tidak boleh sudah lewat.',
            'until.before_or_equal' => 'Kuota hanya bisa diperpanjang sampai '.QuotaExtensionService::MAX_DAYS.' hari ke depan.',
        ];
    }
}
