<?php

namespace App\Http\Requests\Career;

use App\Enums\ApplicationStatus;
use App\Enums\QuestionType;
use App\Models\JobOpening;
use App\Rules\SafePdfUpload;
use App\Rules\ValidTurnstile;
use App\Services\WhatsApp\WaMeLink;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    private function opening(): JobOpening
    {
        return $this->route('opening');
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('whatsapp'))) {
            $this->merge(['whatsapp' => preg_replace('/[\s\-\(\)\.]+/', '', $this->input('whatsapp'))]);
        }
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            // Pelamar yang pernah ditolak boleh melamar lagi.
            $applied = $this->opening()->applications()->where('status', '!=', ApplicationStatus::Rejected)->pluck('whatsapp')
                ->contains(fn (string $phone): bool => WaMeLink::normalizePhone($phone) === WaMeLink::normalizePhone($this->input('whatsapp')));

            if ($applied) {
                $validator->errors()->add('whatsapp', 'Lamaran untuk posisi ini tidak dapat dikirim ulang. Bila Anda pernah melamar, pantau statusnya di halaman Cek Status.');
            }
        }];
    }

    /**
     * Bagian tetap ditambah aturan dari pertanyaan yang disusun admin.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'whatsapp' => ['required', 'string', 'regex:/^(\+62|62|0)8[0-9]{7,13}$/'],
            'email' => ['required', 'email', 'max:150'],
            'cv' => ['required', 'file', 'mimes:pdf', 'max:2048', new SafePdfUpload],
            'answers' => ['nullable', 'array'],
            'cf-turnstile-response' => [new ValidTurnstile($this->ip(), 'career')],
        ];

        foreach ($this->opening()->questions as $question) {
            $key = 'answers.'.$question['id'];
            $presence = $question['required'] ? 'required' : 'nullable';

            $rules[$key] = match (QuestionType::from($question['type'])) {
                QuestionType::Short => [$presence, 'string', 'max:200'],
                QuestionType::Long => [$presence, 'string', 'max:3000'],
                QuestionType::Choice => [$presence, 'string', Rule::in($question['options'])],
                QuestionType::Checks => [$presence, 'array'],
                QuestionType::Number => [$presence, 'numeric', 'max_digits:15'],
                QuestionType::Date => [$presence, 'date_format:Y-m-d'],
            };

            if ($question['type'] === QuestionType::Checks->value) {
                $rules[$key.'.*'] = ['string', Rule::in($question['options'])];
            }
        }

        return $rules;
    }

    /**
     * Pertanyaan dan jawabannya disalin bersama supaya tetap terbaca bila formulir diubah.
     *
     * @return list<array{label: string, type: string, answer: mixed}>
     */
    public function answers(): array
    {
        $answers = $this->validated('answers') ?? [];

        return array_map(fn (array $question): array => [
            'label' => $question['label'],
            'type' => $question['type'],
            'answer' => $answers[$question['id']] ?? null,
        ], $this->opening()->questions);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'max' => ':attribute maksimal :max karakter.',
            'in' => 'Pilih jawaban yang tersedia.',
            'numeric' => 'Isi dengan angka.',
            'max_digits' => 'Angkanya terlalu panjang.',
            'date_format' => 'Tanggal tidak valid.',
            'answers.*.required' => 'Pertanyaan ini wajib dijawab.',
            'answers.*.max' => 'Jawaban maksimal :max karakter.',
            'whatsapp.regex' => 'Nomor WhatsApp tidak valid. Contoh: 081234567890.',
            'email.email' => 'Alamat email tidak valid.',
            'cv.required' => 'CV wajib dilampirkan.',
            'cv.file' => 'CV gagal diunggah. Pastikan ukurannya maksimal 2 MB.',
            'cv.uploaded' => 'CV gagal diunggah. Pastikan ukurannya maksimal 2 MB.',
            'cv.mimes' => 'CV harus berformat PDF.',
            'cv.max' => 'Ukuran CV maksimal 2 MB.',
        ];
    }

    /** Isian yang salah kembali ke formulir, bukan ke atas halaman. */
    protected function getRedirectUrl(): string
    {
        return parent::getRedirectUrl().'#lamar';
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['name' => 'Nama', 'whatsapp' => 'Nomor WhatsApp', 'email' => 'Email', 'cv' => 'CV'];
    }
}
