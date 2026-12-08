<?php

namespace App\Http\Requests\Admin;

use App\Enums\PaymentStatus;
use App\Models\Reservation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PaymentMarkRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $reservation = $this->route('reservation');

        return $user !== null
            && $reservation instanceof Reservation
            && $user->can('update', $reservation);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'payment_status' => ['required', Rule::enum(PaymentStatus::class)],
            'paid_amount' => ['nullable', 'integer', 'min:0'],
            'payment_notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'payment_status.required' => 'Status pembayaran wajib dipilih.',
            'payment_status.enum' => 'Status pembayaran tidak valid.',
            'paid_amount.integer' => 'Nominal yang diterima harus berupa bilangan bulat.',
            'paid_amount.min' => 'Nominal yang diterima tidak boleh negatif.',
            'payment_notes.max' => 'Catatan pembayaran maksimal 1000 karakter.',
        ];
    }

    public function targetStatus(): PaymentStatus
    {
        return PaymentStatus::from((string) $this->validated('payment_status'));
    }
}
