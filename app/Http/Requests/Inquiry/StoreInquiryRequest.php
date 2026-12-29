<?php

namespace App\Http\Requests\Inquiry;

use App\Enums\InquiryType;
use App\Models\Inquiry;
use App\Rules\SafePdfUpload;
use App\Rules\ValidTurnstile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInquiryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function type(): InquiryType
    {
        return $this->routeIs('proposal.*') ? InquiryType::Proposal : InquiryType::Partnership;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('whatsapp'))) {
            $this->merge(['whatsapp' => preg_replace('/[\s\-\(\)\.]+/', '', $this->input('whatsapp'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'organization' => ['required', 'string', 'max:150'],
            'whatsapp' => ['required', 'string', 'regex:/^(\+62|62|0)8[0-9]{7,13}$/'],
            'email' => ['required', 'email', 'max:150'],
            'category' => ['required', 'string', Rule::in(array_keys($this->type()->categories()))],
            'message' => ['required', 'string', 'min:20', 'max:3000'],
            'attachment' => ['nullable', 'file', 'mimes:pdf', 'max:2048', new SafePdfUpload],
            'cf-turnstile-response' => [new ValidTurnstile($this->ip(), 'inquiry')],
        ];

        if ($this->type() === InquiryType::Partnership) {
            return $rules;
        }

        return $rules + [
            'event_name' => ['required', 'string', 'max:150'],
            'event_date' => ['required', 'date_format:Y-m-d', 'after:today', 'before_or_equal:'.today()->addYear()->toDateString()],
            'guests' => ['required', 'integer', 'min:1', 'max:200'],
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'facilities' => ['nullable', 'array'],
            'facilities.*' => ['string', Rule::in(Inquiry::FACILITIES)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'max' => ':attribute terlalu panjang (maksimal :max karakter).',
            'whatsapp.regex' => 'Nomor WhatsApp tidak valid. Contoh: 081234567890.',
            'email.email' => 'Alamat email tidak valid.',
            'category.in' => 'Pilih salah satu kategori yang tersedia.',
            'message.min' => 'Ceritakan sedikit lebih lengkap, minimal 20 karakter.',
            'attachment.file' => 'Berkas gagal diunggah. Pastikan ukurannya maksimal 2 MB.',
            'attachment.uploaded' => 'Berkas gagal diunggah. Pastikan ukurannya maksimal 2 MB.',
            'attachment.mimes' => 'Berkas harus berformat PDF.',
            'attachment.max' => 'Ukuran berkas maksimal 2 MB.',
            'event_date.date_format' => 'Tanggal acara tidak valid.',
            'event_date.before_or_equal' => 'Tanggal acara paling jauh setahun dari sekarang.',
            'event_date.after' => 'Tanggal acara paling cepat besok.',
            'guests.integer' => 'Jumlah orang harus berupa angka.',
            'guests.min' => 'Jumlah orang minimal 1.',
            'guests.max' => 'Jumlah orang maksimal 200. Untuk acara lebih besar, tulis di ceritanya.',
            'branch_id.*' => 'Pilih cabang untuk acaramu.',
            'facilities.*' => 'Pilihan fasilitas tidak valid.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'Nama',
            'organization' => $this->type() === InquiryType::Proposal ? 'Komunitas atau organisasi' : 'Nama usaha',
            'whatsapp' => 'Nomor WhatsApp',
            'email' => 'Email',
            'category' => 'Kategori',
            'message' => 'Cerita',
            'event_name' => 'Nama acara',
            'event_date' => 'Tanggal acara',
            'guests' => 'Jumlah orang',
        ];
    }
}
