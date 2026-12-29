<?php

namespace App\Http\Requests\Admin;

use App\Enums\JobStatus;
use App\Enums\QuestionType;
use App\Models\JobOpening;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class JobOpeningRequest extends FormRequest
{
    public function authorize(): bool
    {
        $opening = $this->route('opening');

        return $opening instanceof JobOpening
            ? $this->user()->can('update', $opening)
            : $this->user()->can('create', JobOpening::class);
    }

    /** Pilihan jawaban ditulis satu per baris di penyusun formulir. */
    protected function prepareForValidation(): void
    {
        $ids = [];
        $questions = [];

        foreach (array_values((array) $this->input('questions', [])) as $question) {
            if (! is_array($question)) {
                continue;
            }

            $id = is_string($question['id'] ?? null) ? $question['id'] : '';
            if (! preg_match('/^[a-z0-9]{1,20}$/', $id) || in_array($id, $ids, true)) {
                $id = 'q'.Str::lower(Str::random(8));
            }
            $ids[] = $id;

            $options = $question['options'] ?? [];
            $options = is_string($options) ? preg_split('/\R/', $options) : (array) $options;
            $options = array_filter(array_map(fn ($option) => is_string($option) ? trim($option) : '', $options), 'strlen');
            $type = is_string($question['type'] ?? null) ? QuestionType::tryFrom($question['type']) : null;

            $questions[] = [
                'id' => $id,
                'type' => $question['type'] ?? null,
                'label' => $question['label'] ?? null,
                'required' => filter_var($question['required'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'options' => $type?->hasOptions() ? array_values(array_unique($options)) : [],
            ];
        }

        $this->merge(['questions' => $questions]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:100'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'type' => ['required', Rule::in(JobOpening::TYPES)],
            'summary' => ['required', 'string', 'max:200'],
            'description' => ['required', 'string', 'max:5000'],
            'closes_at' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['required', Rule::enum(JobStatus::class)],
            'questions' => ['array', 'max:20'],
            'questions.*.id' => ['required', 'string'],
            'questions.*.type' => ['required', Rule::enum(QuestionType::class)],
            'questions.*.label' => ['required', 'string', 'max:200'],
            'questions.*.required' => ['boolean'],
            'questions.*.options' => ['array', 'max:20'],
            'questions.*.options.*' => ['string', 'max:100'],
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach ($this->input('questions') as $index => $question) {
                $type = is_string($question['type']) ? QuestionType::tryFrom($question['type']) : null;
                if ($type?->hasOptions() && count($question['options']) < 2) {
                    $validator->errors()->add("questions.$index.options", 'Pertanyaan '.($index + 1).': isi minimal dua pilihan, satu per baris.');
                }
            }

            if ($this->input('status') === JobStatus::Open->value && $this->filled('closes_at') && $this->date('closes_at')?->lt(today())) {
                $validator->errors()->add('closes_at', 'Tanggal tutup sudah lewat. Ganti tanggalnya atau tutup lowongan ini.');
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'max' => ':attribute maksimal :max karakter.',
            'type.*' => 'Pilih jenis kerja yang tersedia.',
            'status.*' => 'Pilih status yang tersedia.',
            'branch_id.*' => 'Cabang tidak ditemukan.',
            'questions.*.type.*' => 'Pertanyaan :position: pilih jenis jawaban yang tersedia.',
            'questions.max' => 'Pertanyaan tambahan maksimal 20.',
            'questions.*.options.max' => 'Pertanyaan :position: pilihan maksimal 20.',
            'questions.*.label.required' => 'Pertanyaan :position belum diisi.',
            'questions.*.label.max' => 'Pertanyaan :position maksimal 200 karakter.',
            'closes_at.date_format' => 'Tanggal tutup tidak valid.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'title' => 'Nama posisi',
            'branch_id' => 'Cabang',
            'type' => 'Jenis kerja',
            'summary' => 'Ringkasan',
            'description' => 'Penjelasan',
            'status' => 'Status',
            'questions.*.options.*' => 'Pilihan jawaban',
        ];
    }
}
