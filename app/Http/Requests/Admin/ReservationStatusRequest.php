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
     * Yang divalidasi terutama transisi statusnya (state machine UC-11).
     * Alasan hanya dibawa saat menolak dan ikut dikirim ke pelanggan.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['reason' => ['nullable', 'string', 'max:200']];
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

                return;
            }

            if ($target === ReservationStatus::Completed && ! $reservation->canCheckIn()) {
                $validator->errors()->add('status', 'Check-in baru bisa dicatat pada hari kunjungan, '.$reservation->reservation_date->translatedFormat('j F Y').'.');
            }

            if ($this->isNoShow() && ($reservation->status !== ReservationStatus::Confirmed || ! $reservation->hasStarted())) {
                $validator->errors()->add('status', 'Tidak datang hanya bisa dicatat setelah jam reservasi yang sudah dikonfirmasi dimulai.');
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
            'admin.reservations.reject', 'admin.reservations.no-show' => ReservationStatus::Canceled,
            'admin.reservations.check-in' => ReservationStatus::Completed,
            default => null,
        };
    }

    private function isNoShow(): bool
    {
        return $this->routeIs('admin.reservations.no-show');
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.max' => 'Alasan maksimal 200 karakter.',
        ];
    }
}
