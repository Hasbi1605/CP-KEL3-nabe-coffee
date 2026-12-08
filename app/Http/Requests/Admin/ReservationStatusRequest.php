<?php

namespace App\Http\Requests\Admin;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ReservationStatusRequest extends FormRequest
{
    /**
     * Otorisasi dijalankan di FormRequest sebelum validasi transisi status
     * agar admin cabang lain tidak mendapat bocoran status (422) — selalu 403.
     */
    public function authorize(): bool
    {
        $user = $this->user();
        $reservation = $this->route('reservation');

        return $user !== null
            && $reservation instanceof Reservation
            && $user->can('update', $reservation);
    }

    /**
     * Aksi status tidak membawa input dari form; yang divalidasi adalah
     * transisi statusnya (state machine UC-11).
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $reservation = $this->route('reservation');
            $target = $this->targetStatus();

            if (! $reservation instanceof Reservation || $target === null) {
                return;
            }

            if (! $reservation->status->canTransitionTo($target)) {
                $validator->errors()->add(
                    'status',
                    'Status reservasi tidak dapat diubah dari '.$reservation->status->label().' ke '.$target->label().'.'
                );
            }
        });
    }

    /**
     * Status tujuan berdasarkan nama route aksi yang dipanggil.
     */
    public function targetStatus(): ?ReservationStatus
    {
        return match ($this->route()->getName()) {
            'admin.reservations.accept' => ReservationStatus::Confirmed,
            'admin.reservations.reject' => ReservationStatus::Canceled,
            'admin.reservations.check-in' => ReservationStatus::Completed,
            default => null,
        };
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.in' => 'Status reservasi tidak valid.',
        ];
    }
}
