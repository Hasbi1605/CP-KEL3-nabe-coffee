<?php

namespace App\Notifications;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class TelegramBotClient
{
    /**
     * Kirim pesan teks ke chat_id grup Telegram cabang tertentu.
     *
     * @return array<string, mixed>
     */
    public function sendMessage(string $chatId, string $message): array
    {
        if (! (bool) config('services.telegram.enabled', false)) {
            throw new RuntimeException('Bot Telegram belum diaktifkan (TELEGRAM_ENABLED=false).');
        }

        $token = trim((string) config('services.telegram.bot_token', ''));
        if ($token === '') {
            throw new RuntimeException('Token bot Telegram belum dikonfigurasi.');
        }

        $apiUrl = rtrim((string) config('services.telegram.api_url', 'https://api.telegram.org'), '/');
        $timeout = max(1, (int) config('services.telegram.timeout', 5));

        $response = Http::timeout($timeout)
            ->acceptJson()
            ->post("{$apiUrl}/bot{$token}/sendMessage", [
                'chat_id' => $chatId,
                'text' => $message,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Telegram API mengembalikan HTTP '.$response->status().'.');
        }

        $data = $response->json();
        if (! is_array($data) || ($data['ok'] ?? false) !== true) {
            $description = is_array($data) ? ($data['description'] ?? 'Respons tidak valid.') : 'Respons tidak valid.';
            throw new RuntimeException('Pengiriman Telegram gagal: '.$description);
        }

        return $data;
    }
}
