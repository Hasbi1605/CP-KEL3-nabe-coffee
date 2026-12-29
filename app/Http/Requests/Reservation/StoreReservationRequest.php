<?php

namespace App\Http\Requests\Reservation;

use App\Models\Menu;
use App\Rules\ValidTurnstile;
use App\Services\Payment\PaymentSettingsService;
use App\Services\Reservation\Contracts\SlotAvailabilityServiceInterface;
use App\Services\Reservation\PreorderService;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

class StoreReservationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('customer_phone'))) {
            // Terima nomor dengan spasi/strip/tanda kurung (mis. 0812-3456-7890).
            $cleaned = preg_replace('/[\s\-\(\)\.]+/', '', trim((string) $this->input('customer_phone')));
            $this->merge(['customer_phone' => $cleaned ?? $this->input('customer_phone')]);
        }
    }

    /**
     * @return array<string, array<int, string>|string>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'reservation_date' => ['required', 'date', 'after_or_equal:today'],
            'reservation_time' => ['required', 'string', 'max:10'],
            'guests' => ['required', 'integer', 'min:1', 'max:200'],
            'preorder_pathway' => ['required', 'string', 'in:preorder,outlet'],
            'preorder_items' => ['nullable', 'array'],
            'preorder_items.*' => ['nullable'],
            'event_purpose' => ['nullable', 'string', 'max:150'],
            'facilities' => ['nullable', 'array'],
            'facilities.*' => ['string', 'in:Terminal charger,Sound,Microphone,Meeting room,Lainnya'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_phone' => ['required', 'string', 'regex:/^(\+62|62|0)8[0-9]{7,13}$/'],
            'customer_email' => ['required', 'email', 'max:150'],
            'payment_scheme' => ['required', 'string', 'in:dp,full,outlet'],
            'cf-turnstile-response' => [new ValidTurnstile($this->ip(), 'reservation')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'branch_id.required' => 'Silakan pilih cabang tujuan terlebih dahulu.',
            'branch_id.exists' => 'Cabang yang dipilih tidak tersedia.',
            'reservation_date.required' => 'Tanggal kunjungan wajib diisi.',
            'reservation_date.date' => 'Format tanggal kunjungan tidak valid.',
            'reservation_date.after_or_equal' => 'Tanggal kunjungan tidak boleh sebelum hari ini.',
            'reservation_time.required' => 'Silakan pilih jam kunjungan.',
            'guests.required' => 'Jumlah tamu wajib diisi.',
            'guests.integer' => 'Jumlah tamu harus berupa angka.',
            'guests.min' => 'Jumlah tamu minimal 1 orang.',
            'guests.max' => 'Untuk rombongan lebih dari 200 orang, silakan hubungi admin cabang.',
            'preorder_pathway.required' => 'Silakan pilih opsi pre-order menu atau pesan di outlet.',
            'preorder_pathway.in' => 'Pilihan pre-order tidak valid.',
            'event_purpose.max' => 'Acara / tujuan kunjungan maksimal 150 karakter.',
            'facilities.*.in' => 'Pilihan fasilitas tidak valid.',
            'notes.max' => 'Catatan khusus maksimal 1000 karakter.',
            'customer_name.required' => 'Nama lengkap wajib diisi.',
            'customer_name.max' => 'Nama lengkap maksimal 120 karakter.',
            'customer_phone.required' => 'Nomor WhatsApp wajib diisi.',
            'customer_phone.regex' => 'Nomor WhatsApp harus diawali 08, 628, atau +628 dan berisi angka yang valid.',
            'customer_email.required' => 'Alamat email wajib diisi.',
            'customer_email.email' => 'Format alamat email tidak valid.',
            'customer_email.max' => 'Alamat email maksimal 150 karakter.',
            'payment_scheme.required' => 'Silakan pilih skema pembayaran.',
            'payment_scheme.in' => 'Skema pembayaran yang dipilih tidak valid.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $branchId = (int) $this->input('branch_id');
            $date = (string) $this->input('reservation_date');
            $time = (string) $this->input('reservation_time');
            $guests = (int) $this->input('guests');

            $normalizedTime = str_replace('.', ':', trim($time));
            if ($date === today()->toDateString() && preg_match('/^\d{2}:\d{2}(?::\d{2})?$/', $normalizedTime) === 1) {
                if (Carbon::parse($date.' '.$normalizedTime)->lt(now())) {
                    $validator->errors()->add(
                        'reservation_time',
                        'Jam kunjungan yang dipilih sudah lewat untuk hari ini. Silakan pilih jam berikutnya.'
                    );

                    return;
                }
            }

            $availability = app(SlotAvailabilityServiceInterface::class)
                ->checkSlotAvailability($branchId, $date, $time, $guests);

            if (! $availability['is_available']) {
                $validator->errors()->add(
                    'reservation_time',
                    ($availability['is_closed'] ?? false)
                        ? 'Cabang tutup pada jadwal itu. Silakan pilih jadwal atau cabang lain.'
                        : 'Slot jam yang dipilih sudah penuh atau sisa kuota tidak mencukupi untuk jumlah tamu. Silakan pilih jam atau cabang lain.'
                );
            }

            $preorderTotal = 0;
            if ($this->input('preorder_pathway') === 'preorder') {
                $rawItems = $this->input('preorder_items', []);
                if (! is_array($rawItems)) {
                    $validator->errors()->add('preorder_items', 'Format item pre-order tidak valid.');

                    return;
                }

                try {
                    $resolved = app(PreorderService::class)->resolveAndValidateItems($branchId, $rawItems, Carbon::parse($date.' '.$normalizedTime));
                    $preorderTotal = (int) $resolved['total'];

                    $branchHasMenus = Menu::query()
                        ->where('branch_id', $branchId)
                        ->where('is_available', true)
                        ->exists();

                    if ($branchHasMenus && $resolved['items'] === []) {
                        $validator->errors()->add(
                            'preorder_items',
                            'Pilih minimal 1 menu untuk pre-order, atau pilih opsi Order Langsung di Outlet.'
                        );
                    }
                } catch (ValidationException $exception) {
                    foreach ($exception->errors() as $field => $messages) {
                        foreach ($messages as $message) {
                            $validator->errors()->add($field, $message);
                        }
                    }
                }
            }

            $dpRequired = (bool) app(PaymentSettingsService::class)->get('dp_required');
            if ($dpRequired && $preorderTotal > 0 && $this->input('payment_scheme') === 'outlet') {
                $validator->errors()->add(
                    'payment_scheme',
                    'Reservasi dengan pre-order saat ini mewajibkan DP atau pelunasan melalui WhatsApp admin.'
                );
            }
        });
    }
}
