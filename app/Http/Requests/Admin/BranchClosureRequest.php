<?php

namespace App\Http\Requests\Admin;

use App\Models\BranchClosure;
use Carbon\Carbon;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class BranchClosureRequest extends FormRequest
{
    public const MAX_DAYS = 60;

    public function authorize(): bool
    {
        return $this->user()->can('create', [BranchClosure::class, $this->integer('branch_id')]);
    }

    protected function prepareForValidation(): void
    {
        // Form Admin Cabang tidak punya pilihan cabang.
        if ($this->user()->isBranchAdmin() && ! $this->filled('branch_id')) {
            $this->merge(['branch_id' => $this->user()->branch_id]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $from = $this->input('date_from');
        $last = is_string($from) && Carbon::canBeCreatedFromFormat($from, 'Y-m-d')
            ? Carbon::parse($from)->addDays(self::MAX_DAYS - 1)->toDateString()
            : null;

        return [
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'date_from' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'date_to' => array_filter(['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:date_from', $last ? 'before_or_equal:'.$last : null]),
            'reason' => ['nullable', 'string', 'max:150'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'branch_id.required' => 'Pilih cabang yang ditutup.',
            'branch_id.exists' => 'Cabang tidak ditemukan.',
            'date_from.required' => 'Isi tanggal mulai tutup.',
            'date_from.date_format' => 'Tanggal mulai tidak valid.',
            'date_from.after_or_equal' => 'Tanggal mulai tidak boleh sudah lewat.',
            'date_to.required' => 'Isi tanggal terakhir tutup.',
            'date_to.date_format' => 'Tanggal terakhir tidak valid.',
            'date_to.after_or_equal' => 'Tanggal terakhir tidak boleh sebelum tanggal mulai.',
            'date_to.before_or_equal' => 'Sekali tutup paling lama '.self::MAX_DAYS.' hari.',
            'reason.max' => 'Alasan maksimal 150 karakter.',
        ];
    }
}
