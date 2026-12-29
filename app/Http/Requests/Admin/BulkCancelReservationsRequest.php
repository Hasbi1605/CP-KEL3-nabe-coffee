<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class BulkCancelReservationsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('notify_customers')) {
            $this->merge([
                'notify_customers' => $this->boolean('notify_customers'),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'mode' => ['required', 'string', 'in:selected,recent_pending'],
            'ids' => ['required_if:mode,selected', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer', 'distinct'],
            'since_minutes' => ['required_if:mode,recent_pending', 'nullable', 'integer', 'min:5', 'max:1440'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'reason' => ['required', 'string', 'min:5', 'max:300'],
            'notify_customers' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'mode.required' => 'Pilih jenis pembatalan massal terlebih dahulu.',
            'mode.in' => 'Jenis pembatalan massal tidak valid.',
            'ids.required_if' => 'Pilih minimal satu reservasi yang akan dibatalkan.',
            'ids.min' => 'Pilih minimal satu reservasi yang akan dibatalkan.',
            'ids.max' => 'Maksimal 200 reservasi per pembatalan massal.',
            'since_minutes.required_if' => 'Pilih rentang waktu lonjakan yang akan dibersihkan.',
            'since_minutes.min' => 'Rentang waktu minimal 5 menit.',
            'since_minutes.max' => 'Rentang waktu maksimal 24 jam (1440 menit).',
            'reason.required' => 'Alasan pembatalan massal wajib diisi.',
            'reason.min' => 'Alasan pembatalan minimal 5 karakter.',
            'reason.max' => 'Alasan pembatalan maksimal 300 karakter.',
        ];
    }
}
