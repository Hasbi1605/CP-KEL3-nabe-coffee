<?php

namespace App\Http\Requests\Reservation;

use App\Enums\ReservationStatus;
use App\Models\CapacitySlot;
use App\Models\Reservation;
use DateTimeImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class CustomerReservationRescheduleRequest extends FormRequest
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
            'capacity_slot_id' => ['nullable', 'integer', 'required_without_all:reservation_date,reservation_time'],
            'reservation_date' => ['nullable', 'date', 'after_or_equal:today', 'required_without:capacity_slot_id'],
            'reservation_time' => ['nullable', 'date_format:H:i', 'required_with:reservation_date'],
        ];
    }

    /**
     * Cari slot kuota tujuan di cabang reservasi dari `capacity_slot_id`
     * atau kombinasi `reservation_date` + `reservation_time`.
     */
    public function resolveTargetSlot(Reservation $reservation): ?CapacitySlot
    {
        $slotId = $this->input('capacity_slot_id');

        if (is_numeric($slotId) && (int) $slotId > 0) {
            return CapacitySlot::query()
                ->where('id', (int) $slotId)
                ->where('branch_id', $reservation->branch_id)
                ->whereDate('date', '>=', today()->format('Y-m-d'))
                ->first();
        }

        $date = $this->input('reservation_date');
        $time = $this->input('reservation_time');

        if (! is_string($date) || ! is_string($time)) {
            return null;
        }

        $parsedDate = DateTimeImmutable::createFromFormat('Y-m-d', $date);
        $parsedTime = DateTimeImmutable::createFromFormat('H:i', $time);

        if ($parsedDate === false || $parsedDate->format('Y-m-d') !== $date
            || $parsedTime === false || $parsedTime->format('H:i') !== $time) {
            return null;
        }

        return CapacitySlot::query()
            ->where('branch_id', $reservation->branch_id)
            ->whereDate('date', $date)
            ->where('start_time', $time.':00')
            ->first();
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $id = $this->session()->get('verified_reservation_id');
            $code = $this->session()->get('verified_reservation_code');

            if (! is_int($id) || ! is_string($code)) {
                return;
            }

            $reservation = Reservation::query()
                ->where('id', $id)
                ->where('reservation_code', $code)
                ->first();

            if ($reservation === null) {
                return;
            }

            if (! $reservation->status->canTransitionTo(ReservationStatus::Rescheduled)) {
                $validator->errors()->add(
                    'reschedule',
                    'Reservasi dengan status '.$reservation->status->label().' tidak dapat dijadwal ulang.'
                );

                return;
            }

            $targetSlot = $this->resolveTargetSlot($reservation);
            if ($targetSlot === null) {
                $validator->errors()->add(
                    'capacity_slot_id',
                    'Slot kuota untuk tanggal dan jam tersebut tidak tersedia di cabang ini.'
                );

                return;
            }

            if ($targetSlot->date->format('Y-m-d') === today()->format('Y-m-d')
                && (string) $targetSlot->start_time <= now()->format('H:i:s')) {
                $validator->errors()->add(
                    'capacity_slot_id',
                    'Slot jam yang dipilih untuk hari ini sudah terlewat. Silakan pilih jam atau tanggal lain.'
                );
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'capacity_slot_id.required_without_all' => 'Pilih slot jadwal baru terlebih dahulu.',
            'capacity_slot_id.integer' => 'Pilihan slot jadwal tidak valid.',
            'reservation_date.required_without' => 'Tanggal baru wajib diisi.',
            'reservation_date.date' => 'Tanggal baru harus berupa tanggal yang valid.',
            'reservation_date.after_or_equal' => 'Tanggal baru tidak boleh tanggal yang sudah lewat.',
            'reservation_time.required_with' => 'Jam baru wajib diisi.',
            'reservation_time.date_format' => 'Jam baru harus dalam format HH:MM, contoh 09:00.',
        ];
    }
}
