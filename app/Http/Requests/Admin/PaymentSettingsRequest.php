<?php

namespace App\Http\Requests\Admin;

use App\Services\Payment\PaymentSettingsService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
        $dpType = (string) $this->input('dp_type', 'percent');
        $dpRequired = $this->boolean('dp_required');
        $minValue = $dpRequired ? 'min:1' : 'min:0';

        return [
            'dp_required' => ['nullable', 'boolean'],
            'dp_type' => ['required', 'in:percent,fixed'],
            'dp_percent' => [Rule::requiredIf($dpType === 'percent'), 'nullable', 'integer', $minValue, 'max:100'],
            'dp_fixed_amount' => [Rule::requiredIf($dpType === 'fixed'), 'nullable', 'integer', $minValue, 'max:10000000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'dp_required.boolean' => 'Status wajib DP harus berupa ya atau tidak.',
            'dp_type.required' => 'Jenis acuan DP wajib dipilih.',
            'dp_type.in' => 'Jenis acuan DP harus berupa persen atau nominal.',
            'dp_percent.required' => 'Persentase DP wajib diisi.',
            'dp_percent.integer' => 'Persentase DP harus berupa bilangan bulat.',
            'dp_percent.min' => 'Persentase DP harus minimal :min% saat DP diwajibkan.',
            'dp_percent.max' => 'Persentase DP tidak boleh lebih dari 100.',
            'dp_fixed_amount.required' => 'Nominal DP wajib diisi.',
            'dp_fixed_amount.integer' => 'Nominal DP harus berupa bilangan bulat.',
            'dp_fixed_amount.max' => 'Nominal DP maksimal Rp10.000.000.',
            'dp_fixed_amount.min' => 'Nominal DP harus lebih dari Rp0 saat DP diwajibkan.',
        ];
    }

    /**
     * @return array{dp_required: bool, dp_type: string, dp_percent: int, dp_fixed_amount: int}
     */
    public function settings(): array
    {
        $existing = app(PaymentSettingsService::class)->all();
        $dpPercent = $this->validated('dp_percent');
        $dpFixedAmount = $this->validated('dp_fixed_amount');

        return [
            'dp_required' => $this->boolean('dp_required'),
            'dp_type' => (string) $this->validated('dp_type'),
            'dp_percent' => $dpPercent !== null ? (int) $dpPercent : (int) $existing['dp_percent'],
            'dp_fixed_amount' => $dpFixedAmount !== null ? (int) $dpFixedAmount : (int) $existing['dp_fixed_amount'],
        ];
    }
}
