<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class ChangePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $passwordRule = Password::min(12);
        if (! app()->runningUnitTests()) {
            $passwordRule = $passwordRule->uncompromised();
        }

        return [
            'current_password' => ['required', 'string', 'current_password'],
            // 72 adalah batas panjang bcrypt.
            'password' => ['required', 'string', $passwordRule, 'max:72', 'confirmed', 'different:current_password'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'current_password.required' => 'Kata sandi saat ini wajib diisi.',
            'current_password.current_password' => 'Kata sandi saat ini salah.',
            'password.required' => 'Kata sandi baru wajib diisi.',
            'password.min' => 'Kata sandi baru minimal 12 karakter.',
            'password.max' => 'Kata sandi baru maksimal 72 karakter.',
            'password.confirmed' => 'Ulangan kata sandi baru tidak sama.',
            'password.different' => 'Kata sandi baru harus berbeda dari yang lama.',
            'password.uncompromised' => 'Kata sandi ini pernah muncul pada kebocoran data. Gunakan kata sandi lain yang lebih unik.',
            'password.password.uncompromised' => 'Kata sandi ini pernah muncul pada kebocoran data. Gunakan kata sandi lain yang lebih unik.',
        ];
    }
}
