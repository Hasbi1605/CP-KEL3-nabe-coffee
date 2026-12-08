<?php

namespace App\Http\Controllers\Telegram;

use App\Http\Controllers\Controller;
use App\Notifications\TelegramBotClient;
use App\Services\Telegram\TelegramBotCommandHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class TelegramWebhookController extends Controller
{
    public function __invoke(Request $request, TelegramBotCommandHandler $handler, TelegramBotClient $client): JsonResponse
    {
        if (! (bool) config('services.telegram.enabled', false)) {
            return response()->json(['ok' => false, 'message' => 'Webhook Telegram tidak aktif.'], 503);
        }

        // Fail-closed: webhook wajib memiliki secret yang dikonfigurasi agar
        // endpoint tidak dapat dipanggil bebas dari luar Telegram.
        $configuredSecret = trim((string) config('services.telegram.webhook_secret', ''));
        if ($configuredSecret === '') {
            return response()->json(['ok' => false], 403);
        }

        $providedSecret = (string) $request->header('X-Telegram-Bot-Api-Secret-Token', '');
        if (! hash_equals($configuredSecret, $providedSecret)) {
            return response()->json(['ok' => false], 403);
        }

        $message = $request->input('message');
        if (! is_array($message)) {
            return response()->json(['ok' => true]);
        }

        $chatId = isset($message['chat']['id']) ? (string) $message['chat']['id'] : '';
        $text = isset($message['text']) && is_string($message['text']) ? $message['text'] : '';

        if ($chatId === '' || trim($text) === '') {
            return response()->json(['ok' => true]);
        }

        $result = $handler->handle($chatId, $text);

        // Chat tak terdaftar atau obrolan biasa non-perintah sengaja tidak dibalas.
        // Kegagalan API Telegram tidak boleh membuat Telegram mengulang update tanpa henti.
        if ($result['handled'] && $result['reply'] !== null) {
            try {
                $client->sendMessage($chatId, $result['reply']);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return response()->json(['ok' => true]);
    }
}
