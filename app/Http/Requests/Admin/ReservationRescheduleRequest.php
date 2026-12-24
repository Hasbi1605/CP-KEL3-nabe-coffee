<?php

namespace App\Http\Requests\Admin;

use App\Enums\ReservationStatus;
use App\Models\CapacitySlot;
use App\Models\Reservation;
use App\Services\QuotaService;
use Carbon\Carbon;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ReservationRescheduleRequest extends FormRequest
{
    /**
     * Otorisasi dijalankan di FormRequest sebelum validasi transisi/slot
     * agar admin cabang lain tidak mendapat bocoran data (422) — selalu 403.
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
     * Format tanggal dan jam divalidasi dulu di rules(), sebelum
     * withValidator memeriksa transisi status dan keberadaan slot —
     * supaya nilai yang salah format menghasilkan error validasi,
     * bukan HTTP 500.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reservation_date' => ['required', 'date', 'after_or_equal:today'],
            'reservation_time' => ['required', 'date_format:H:i'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $reservation = $this->route('reservation');

            if (! $reservation instanceof Reservation) {
                return;
            }

            if (! $reservation->status->canTransitionTo(ReservationStatus::Rescheduled)) {
                $validator->errors()->add(
                    'status',
                    'Status reservasi tidak dapat diubah dari '.$reservation->status->label().' ke Dijadwal Ulang.'
                );
            }

            // Jadwal ulang memindahkan reservasi ke slot kuota yang
            // nyata di cabang itu (skema 4.1): tanggal reservasi
            // mengikuti tanggal slot, jadi slot-nya harus ada dulu.
            $targetSlot = $this->targetSlot();

            if ($targetSlot === null) {
                $validator->errors()->add(
                    'reservation_time',
                    'Tidak ada kuota untuk tanggal dan jam tersebut di cabang ini.'
                );

                return;
            }

            if ($targetSlot->id === $reservation->capacity_slot_id) {
                $validator->errors()->add(
                    'reservation_time',
                    'Pilih slot tanggal atau jam yang berbeda dari jadwal saat ini.'
                );

                return;
            }

            $slotDate = $targetSlot->date instanceof \DateTimeInterface
                ? $targetSlot->date->format('Y-m-d')
                : substr((string) $targetSlot->date, 0, 10);
            if ($slotDate === today()->toDateString() && Carbon::parse($slotDate.' '.substr((string) $targetSlot->start_time, 0, 5))->lt(now())) {
                $validator->errors()->add(
                    'reservation_time',
                    'Jam slot tujuan sudah lewat untuk hari ini. Silakan pilih jam berikutnya.'
                );

                return;
            }

            $availability = (new QuotaService)->checkAvailability($targetSlot);

            if ($availability['is_closed']) {
                $validator->errors()->add('reservation_date', 'Cabang tutup pada tanggal itu. Pilih tanggal lain.');
            } elseif ((int) $availability['remaining_quota'] < (int) $reservation->guest_count) {
                $validator->errors()->add(
                    'reservation_time',
                    'Sisa kuota slot tujuan ('.$availability['remaining_quota'].' tamu) tidak mencukupi untuk '.$reservation->guest_count.' tamu.'
                );
            }
        });
    }

    /**
     * Slot kuota tujuan (cabang reservasi + tanggal + jam baru).
     * Null bila tidak ada slot yang cocok.
     */
    public function targetSlot(): ?CapacitySlot
    {
        $reservation = $this->route('reservation');

        if (! $reservation instanceof Reservation) {
            return null;
        }

        $date = $this->input('reservation_date');
        $time = $this->input('reservation_time');

        if (! is_string($date) || ! is_string($time)) {
            return null;
        }

        $parsedDate = \DateTimeImmutable::createFromFormat('Y-m-d', $date);
        $parsedTime = \DateTimeImmutable::createFromFormat('H:i', $time);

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

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reservation_date.required' => 'Tanggal baru wajib diisi.',
            'reservation_date.date' => 'Tanggal baru harus berupa tanggal yang valid.',
            'reservation_date.after_or_equal' => 'Tanggal baru tidak boleh tanggal yang sudah lewat.',
            'reservation_time.required' => 'Jam baru wajib diisi.',
            'reservation_time.date_format' => 'Jam baru harus dalam format jam:menit, contoh 09:00.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'reservation_date' => 'tanggal baru',
            'reservation_time' => 'jam baru',
        ];
    }
}
