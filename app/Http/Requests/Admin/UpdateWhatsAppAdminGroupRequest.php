<?php

namespace App\Http\Requests\Admin;

use App\Services\WhatsApp\WhatsAppBotSettingsService;
use Illuminate\Foundation\Http\FormRequest;

class UpdateWhatsAppAdminGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'admin_group_jid' => ['nullable', 'string', 'max:120', 'regex:'.WhatsAppBotSettingsService::GROUP_JID_PATTERN],
        ];
    }

    protected function prepareForValidation(): void
    {
        $jid = $this->input('admin_group_jid');

        $this->merge([
            'admin_group_jid' => is_string($jid) && trim($jid) !== '' ? trim($jid) : null,
        ]);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'admin_group_jid.regex' => 'Pilih grup WhatsApp, bukan nomor pribadi.',
            'admin_group_jid.max' => 'Grup tidak valid.',
        ];
    }
}
