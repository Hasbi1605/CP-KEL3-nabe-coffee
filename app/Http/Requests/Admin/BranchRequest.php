<?php

namespace App\Http\Requests\Admin;

use App\Rules\MaxImagePixels;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class BranchRequest extends FormRequest
{
    /** @var list<string> */
    private const ALLOWED_MAPS_HOSTS = [
        'google.com',
        'www.google.com',
        'maps.google.com',
        'maps.app.goo.gl',
        'goo.gl',
        'google.co.id',
        'www.google.co.id',
        'maps.google.co.id',
    ];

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
     * Nama kolom mengikuti skema resmi (1.1): opens_at, closes_at, maps_url.
     * Alamat dan nomor WhatsApp admin nullable di skema resmi.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'opens_at' => ['required', 'date_format:H:i'],
            'closes_at' => ['required', 'date_format:H:i'],
            'admin_whatsapp' => ['nullable', 'string', 'max:20', 'regex:/^(?:\+62|62|0)[0-9](?:[\s\-\(\)]*[0-9]){6,14}$/'],
            'telegram_chat_id' => ['nullable', 'string', 'max:255'],
            'pic_email' => ['nullable', 'email', 'max:255'],
            'maps_url' => ['nullable', 'url:https', 'max:1000', $this->allowedMapsHost(...)],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'dimensions:max_width=6000,max_height=6000', new MaxImagePixels, 'max:2048'],
            'remove_photo' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            // Lewati perbandingan jam kalau format salah satu field sudah
            // gagal divalidasi; toMinutes() tidak tahan terhadap input
            // yang bukan H:i (mis. 'bogus' -> Undefined array key 1).
            if ($validator->errors()->has('opens_at') || $validator->errors()->has('closes_at')) {
                return;
            }

            $opening = $this->input('opens_at');
            $closing = $this->input('closes_at');

            if (! is_string($opening) || ! is_string($closing)) {
                return;
            }

            // Jam tutup 00:00 berarti tengah malam (24:00), bukan awal hari.
            $openingMinutes = $this->toMinutes($opening);
            $closingMinutes = $closing === '00:00' ? 24 * 60 : $this->toMinutes($closing);

            if ($openingMinutes === null || $closingMinutes === null) {
                return;
            }

            if ($openingMinutes >= $closingMinutes) {
                $validator->errors()->add('closes_at', 'Jam tutup harus setelah jam buka.');
            }
        });
    }

    private function toMinutes(string $time): ?int
    {
        if (! preg_match('/^\d{1,2}:\d{2}$/', $time)) {
            return null;
        }

        [$hour, $minute] = explode(':', $time);

        return ((int) $hour * 60) + (int) $minute;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama cabang wajib diisi.',
            'name.max' => 'Nama cabang maksimal 255 karakter.',
            'address.max' => 'Alamat cabang maksimal 500 karakter.',
            'opens_at.required' => 'Jam buka wajib diisi.',
            'opens_at.date_format' => 'Jam buka harus dalam format jam:menit, contoh 07:00.',
            'closes_at.required' => 'Jam tutup wajib diisi.',
            'closes_at.date_format' => 'Jam tutup harus dalam format jam:menit, contoh 22:00.',
            'admin_whatsapp.max' => 'Nomor WhatsApp admin maksimal 20 karakter.',
            'admin_whatsapp.regex' => 'Format nomor WhatsApp admin tidak valid. Gunakan awalan +62, 62, atau 0 (contoh: 081234567890).',
            'telegram_chat_id.max' => 'ID chat Telegram maksimal 255 karakter.',
            'pic_email.email' => 'Email penanggung jawab harus berupa alamat email yang valid.',
            'pic_email.max' => 'Email penanggung jawab maksimal 255 karakter.',
            'maps_url.url' => 'Tautan Google Maps harus berupa URL HTTPS yang valid.',
            'maps_url.max' => 'Tautan Google Maps maksimal 1000 karakter.',
            'photo.image' => 'Foto cabang harus berupa gambar.',
            'photo.mimes' => 'Foto cabang harus berformat JPG, PNG, atau WebP.',
            'photo.dimensions' => 'Resolusi foto cabang maksimal 6000 × 6000 piksel.',
            'photo.max' => 'Ukuran foto cabang maksimal 2 MB.',
            'photo.uploaded' => 'Foto cabang gagal diunggah. Pastikan ukurannya maksimal 2 MB.',
        ];
    }

    private function allowedMapsHost(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || trim($value) === '') {
            return;
        }

        $url = trim($value);
        $host = strtolower(trim((string) parse_url($url, PHP_URL_HOST)));
        $path = (string) parse_url($url, PHP_URL_PATH);
        $decodedPath = rawurldecode($path);
        $doubleDecodedPath = rawurldecode($decodedPath);
        $lowerDecodedPath = strtolower($decodedPath);

        if ($host === '' || ! in_array($host, self::ALLOWED_MAPS_HOSTS, true)) {
            $fail('Tautan Google Maps harus menggunakan domain resmi Google Maps (google.com/maps, maps.google.com, atau maps.app.goo.gl).');

            return;
        }

        if (str_contains($path, '..') || str_contains($decodedPath, '..') || str_contains($doubleDecodedPath, '..')) {
            $fail('Tautan Google Maps tidak valid.');

            return;
        }

        // Batasi domain umum google.com dan goo.gl khusus ke path /maps agar tidak dipakai sebagai open redirect.
        if (in_array($host, ['google.com', 'www.google.com', 'google.co.id', 'www.google.co.id'], true)) {
            if (($path !== '/maps' && ! str_starts_with($path, '/maps/')) || ($decodedPath !== '/maps' && ! str_starts_with($decodedPath, '/maps/'))) {
                $fail('Tautan Google Maps pada google.com harus mengarah ke path /maps.');
            }

            return;
        }

        if (in_array($host, ['maps.google.com', 'maps.google.co.id'], true)) {
            if ($lowerDecodedPath === '/url' || str_starts_with($lowerDecodedPath, '/url/')) {
                $fail('Tautan Google Maps tidak boleh memakai jalur redirect /url.');
            }

            return;
        }

        if ($host === 'goo.gl' && (! str_starts_with($path, '/maps/') || ! str_starts_with($decodedPath, '/maps/'))) {
            $fail('Tautan singkat goo.gl harus mengarah ke /maps/ atau gunakan tautan maps.app.goo.gl.');
        }
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama cabang',
            'address' => 'alamat',
            'opens_at' => 'jam buka',
            'closes_at' => 'jam tutup',
            'admin_whatsapp' => 'nomor WhatsApp admin',
            'telegram_chat_id' => 'ID chat Telegram',
            'pic_email' => 'email penanggung jawab',
            'maps_url' => 'tautan Google Maps',
            'photo' => 'foto cabang',
        ];
    }
}
