<?php

namespace App\Http\Requests\Reservation;

use App\Rules\ValidTurnstile;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ReservationLookupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reservation_code' => ['required', 'string', 'max:50'],
            'phone' => ['required', 'string', 'min:8', 'max:25'],
            'cf-turnstile-response' => [new ValidTurnstile($this->ip(), 'status_lookup')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reservation_code.required' => 'Kode wajib diisi.',
            'reservation_code.string' => 'Format kode tidak valid.',
            'reservation_code.max' => 'Kode maksimal 50 karakter.',
            'phone.required' => 'Nomor WhatsApp wajib diisi.',
            'phone.string' => 'Format nomor WhatsApp tidak valid.',
            'phone.min' => 'Nomor WhatsApp minimal 8 digit.',
            'phone.max' => 'Nomor WhatsApp maksimal 25 karakter.',
        ];
    }
}
