<?php

namespace App\Services\Telegram;

use App\Models\Branch;

class TelegramBranchResolver
{
    /**
     * Satu chat hanya boleh terikat pada satu cabang. Kolom database cabang
     * menjadi sumber utama; peta environment 7.1 dipakai sebagai fallback
     * untuk instalasi yang belum mengisi chat ID melalui CRUD cabang.
     */
    public function resolve(string $chatId): ?Branch
    {
        $chatId = trim($chatId);

        if ($chatId === '') {
            return null;
        }

        $branch = Branch::query()
            ->where('telegram_chat_id', $chatId)
            ->first();

        if ($branch !== null) {
            return $branch;
        }

        $branchIds = config('services.telegram.branch_chat_ids', []);
        if (is_array($branchIds)) {
            foreach ($branchIds as $branchId => $configuredChatId) {
                if (trim((string) $configuredChatId) === $chatId) {
                    return Branch::query()->find((int) $branchId);
                }
            }
        }

        return null;
    }
}
