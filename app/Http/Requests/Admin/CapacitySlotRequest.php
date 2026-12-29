<?php

namespace App\Http\Requests\Admin;

use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Services\QuotaService;
use DateTimeImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class CapacitySlotRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * Kolom kuota mengikuti skema resmi (1.1): max_quota.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'exists:branches,id'],
            'date' => ['required', 'date', ...$this->dateMustBeUpcoming()],
            'start_time' => ['required', 'date_format:H:i', 'before:end_time'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'max_quota' => ['required', 'integer', 'min:1', 'max:1000'],
            'estimated_walk_in' => ['sometimes', 'integer', 'min:0', 'max:1000', 'lte:max_quota'],
            'repeat_until' => $this->route('slot') instanceof CapacitySlot
                ? ['prohibited']
                : ['nullable', 'date_format:Y-m-d', 'after_or_equal:date', 'before_or_equal:'.$this->lastRepeatDate()],
        ];
    }

    /**
     * Sesi lama tetap bisa diubah selama tanggalnya tidak diganti.
     *
     * @return list<string>
     */
    private function dateMustBeUpcoming(): array
    {
        $slot = $this->route('slot');

        return $slot instanceof CapacitySlot && $slot->date->toDateString() === $this->input('date') ? [] : ['after_or_equal:today'];
    }

    /** Kuota paling banyak dibuat sekaligus untuk tiga bulan. */
    private function lastRepeatDate(): string
    {
        $start = DateTimeImmutable::createFromFormat('Y-m-d', (string) $this->input('date')) ?: new DateTimeImmutable;

        return $start->modify('+92 days')->format('Y-m-d');
    }

    public function repeats(): bool
    {
        return $this->filled('repeat_until') && (string) $this->input('repeat_until') > (string) $this->input('date');
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->filled(['branch_id', 'date', 'start_time', 'end_time'])) {
                return;
            }

            // Kombinasi cabang + tanggal + jam harus unik (sesuai unique
            // di migration resmi). TIME() dipakai agar '09:00' dari form
            // sama dengan '09:00:00' yang tersimpan di kolom time.
            $slot = $this->route('slot');

            $query = CapacitySlot::query()
                ->where('branch_id', $this->input('branch_id'))
                ->whereDate('date', $this->input('date'))
                ->whereRaw('TIME(start_time) = ?', [$this->toSeconds($this->input('start_time'))])
                ->whereRaw('TIME(end_time) = ?', [$this->toSeconds($this->input('end_time'))]);

            if ($slot instanceof CapacitySlot) {
                $query->where('id', '!=', $slot->id);
            }

            // Pada pembuatan berulang, tanggal yang sudah ada cukup dilewati oleh controller.
            if (! $this->repeats() && $query->exists()) {
                $validator->errors()->add('branch_id', 'Kuota untuk cabang, tanggal, dan jam ini sudah ada.');
            } elseif (! $this->repeats()) {
                $this->validateOverlap($validator, $slot instanceof CapacitySlot ? $slot : null);
            }

            $this->validateOpeningHours($validator, $slot instanceof CapacitySlot ? $slot : null);

            if ($slot instanceof CapacitySlot && $slot->reservations()->exists()) {
                $currentDate = $slot->date instanceof \DateTimeInterface
                    ? $slot->date->format('Y-m-d')
                    : substr((string) $slot->date, 0, 10);
                $currentStart = CapacitySlot::normalizeTime((string) $slot->start_time);
                $currentEnd = CapacitySlot::normalizeTime((string) $slot->end_time);

                if ((int) $this->input('branch_id') !== (int) $slot->branch_id) {
                    $validator->errors()->add('branch_id', 'Cabang slot tidak dapat diubah karena sudah memiliki reservasi.');
                }
                if ((string) $this->input('date') !== $currentDate) {
                    $validator->errors()->add('date', 'Tanggal slot tidak dapat diubah karena sudah memiliki reservasi.');
                }
                if ($this->toSeconds($this->input('start_time')) !== $currentStart) {
                    $validator->errors()->add('start_time', 'Jam mulai slot tidak dapat diubah karena sudah memiliki reservasi.');
                }
                if ($this->toSeconds($this->input('end_time')) !== $currentEnd) {
                    $validator->errors()->add('end_time', 'Jam selesai slot tidak dapat diubah karena sudah memiliki reservasi.');
                }
            }

            if ($slot instanceof CapacitySlot && is_numeric($this->input('max_quota'))) {
                $bookedGuests = (new QuotaService)->bookedGuests($slot);
                if ((int) $this->input('max_quota') < $bookedGuests) {
                    $validator->errors()->add(
                        'max_quota',
                        "Kapasitas maksimal tidak boleh lebih kecil dari jumlah tamu yang sudah memesan ({$bookedGuests} tamu)."
                    );
                }
            }
        });
    }

    /** Sesi yang jamnya beririsan menjual kursi yang sama dua kali. Sesi lama yang jadwalnya tidak diganti dibiarkan. */
    private function validateOverlap(Validator $validator, ?CapacitySlot $slot): void
    {
        $date = (string) $this->input('date');
        $start = (string) $this->toSeconds($this->input('start_time'));
        $end = (string) $this->toSeconds($this->input('end_time'));

        if ($validator->errors()->hasAny(['branch_id', 'date', 'start_time', 'end_time']) || ($slot !== null
            && $slot->branch_id === $this->integer('branch_id')
            && $slot->date->toDateString() === $date
            && CapacitySlot::normalizeTime((string) $slot->start_time) === $start
            && CapacitySlot::normalizeTime((string) $slot->end_time) === $end)) {
            return;
        }

        $other = CapacitySlot::query()
            ->where('branch_id', $this->integer('branch_id'))
            ->whereDate('date', $date)
            ->overlapping($start, $end)
            ->when($slot !== null, fn ($query) => $query->whereKeyNot($slot->id))
            ->first();

        if ($other !== null) {
            $validator->errors()->add('start_time', "Jamnya bertabrakan dengan sesi {$other->timeLabel()} di tanggal yang sama.");
        }
    }

    /** Kapasitas sesi lama tetap bisa diubah selama cabang dan jamnya tidak diganti. */
    private function validateOpeningHours(Validator $validator, ?CapacitySlot $slot): void
    {
        if ($validator->errors()->hasAny(['branch_id', 'start_time', 'end_time'])) {
            return;
        }

        $start = (string) $this->input('start_time');
        $end = (string) $this->input('end_time');

        if ($slot !== null
            && (int) $slot->branch_id === $this->integer('branch_id')
            && substr((string) $slot->start_time, 0, 5) === $start
            && substr((string) $slot->end_time, 0, 5) === $end) {
            return;
        }

        $branch = Branch::query()->find($this->input('branch_id'));

        if ($branch?->isOpenDuring($start, $end) === false) {
            $validator->errors()->add('start_time', "Sesi harus di dalam jam buka cabang ({$branch->operatingHoursLabel()}).");
        }
    }

    /**
     * @param  string|null  $key
     * @param  mixed  $default
     */
    public function validated($key = null, $default = null): mixed
    {
        $data = parent::validated();

        if (isset($data['start_time'])) {
            $data['start_time'] = CapacitySlot::normalizeTime($data['start_time']);
        }

        if (isset($data['end_time'])) {
            $data['end_time'] = CapacitySlot::normalizeTime($data['end_time']);
        }

        if ($key !== null) {
            return data_get($data, $key, $default);
        }

        return $data;
    }

    private function toSeconds(mixed $time): mixed
    {
        return CapacitySlot::normalizeTime($time);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'branch_id.required' => 'Cabang wajib dipilih.',
            'branch_id.exists' => 'Cabang yang dipilih tidak ditemukan.',
            'date.required' => 'Tanggal wajib diisi.',
            'repeat_until.date_format' => 'Tanggal akhir harus berupa tanggal yang valid.',
            'repeat_until.after_or_equal' => 'Tanggal akhir tidak boleh sebelum tanggal mulai.',
            'repeat_until.before_or_equal' => 'Kuota paling banyak dibuat untuk tiga bulan sekaligus.',
            'date.after_or_equal' => 'Tanggal kuota tidak boleh sudah lewat.',
            'date.date' => 'Tanggal harus berupa tanggal yang valid.',
            'start_time.required' => 'Jam mulai wajib diisi.',
            'start_time.date_format' => 'Jam mulai harus dalam format jam:menit, contoh 09:00.',
            'start_time.before' => 'Jam mulai harus sebelum jam selesai.',
            'end_time.required' => 'Jam selesai wajib diisi.',
            'end_time.date_format' => 'Jam selesai harus dalam format jam:menit, contoh 12:00.',
            'end_time.after' => 'Jam selesai harus setelah jam mulai.',
            'max_quota.required' => 'Kapasitas maksimal wajib diisi.',
            'max_quota.integer' => 'Kapasitas maksimal harus berupa angka.',
            'max_quota.min' => 'Kapasitas maksimal minimal 1.',
            'max_quota.max' => 'Kapasitas maksimal maksimal 1000.',
            'estimated_walk_in.integer' => 'Estimasi walk-in harus berupa angka.',
            'estimated_walk_in.min' => 'Estimasi walk-in tidak boleh kurang dari 0.',
            'estimated_walk_in.max' => 'Estimasi walk-in maksimal 1000.',
            'estimated_walk_in.lte' => 'Estimasi walk-in tidak boleh melebihi kapasitas maksimal.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'branch_id' => 'cabang',
            'date' => 'tanggal',
            'repeat_until' => 'tanggal akhir',
            'start_time' => 'jam mulai',
            'end_time' => 'jam selesai',
            'max_quota' => 'kapasitas maksimal',
            'estimated_walk_in' => 'estimasi walk-in',
        ];
    }
}
