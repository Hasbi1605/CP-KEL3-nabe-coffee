<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class PaymentSettingsRequest extends FormRequest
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
            'dp_required' => ['nullable', 'boolean'],
            'dp_type' => ['required', 'in:percent,fixed'],
            'dp_percent' => ['required', 'integer', 'min:0', 'max:100'],
            'dp_fixed_amount' => ['required', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'dp_type.required' => 'Jenis acuan DP wajib dipilih.',
            'dp_type.in' => 'Jenis acuan DP harus berupa persen atau nominal.',
            'dp_percent.required' => 'Persentase DP wajib diisi.',
            'dp_percent.integer' => 'Persentase DP harus berupa bilangan bulat.',
            'dp_percent.min' => 'Persentase DP tidak boleh kurang dari 0.',
            'dp_percent.max' => 'Persentase DP tidak boleh lebih dari 100.',
            'dp_fixed_amount.required' => 'Nominal DP wajib diisi.',
            'dp_fixed_amount.integer' => 'Nominal DP harus berupa bilangan bulat.',
            'dp_fixed_amount.min' => 'Nominal DP tidak boleh negatif.',
        ];
    }

    /**
     * @return array{dp_required: bool, dp_type: string, dp_percent: int, dp_fixed_amount: int}
     */
    public function settings(): array
    {
        return [
            'dp_required' => $this->boolean('dp_required'),
            'dp_type' => (string) $this->validated('dp_type'),
            'dp_percent' => (int) $this->validated('dp_percent'),
            'dp_fixed_amount' => (int) $this->validated('dp_fixed_amount'),
        ];
    }
}
