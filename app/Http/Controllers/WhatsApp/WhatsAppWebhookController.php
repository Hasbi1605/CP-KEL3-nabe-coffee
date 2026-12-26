<?php

namespace App\Http\Controllers\WhatsApp;

use App\Http\Controllers\Controller;
use App\Services\WhatsApp\WhatsAppGroupCommandHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WhatsAppWebhookController extends Controller
{
    public function __invoke(Request $request, WhatsAppGroupCommandHandler $handler): JsonResponse
    {
        if (! (bool) config('services.whatsapp.enabled', false)) {
            return response()->json(['ok' => false, 'message' => 'Webhook WhatsApp tidak aktif.'], 503);
        }

        // Fail-closed: endpoint perintah grup wajib dilindungi shared secret.
        $configuredSecret = trim((string) config('services.whatsapp.webhook_secret', ''));
        if ($configuredSecret === '') {
            return response()->json(['ok' => false], 403);
        }

        $providedSecret = (string) $request->header('X-WhatsApp-Secret', '');
        if (! hash_equals($configuredSecret, $providedSecret)) {
            return response()->json(['ok' => false], 403);
        }

        if ($request->boolean('from_me', false)) {
            return response()->json(['ok' => true, 'handled' => false, 'reply' => null]);
        }

        $groupJid = $request->input('group_jid');
        $message = $request->input('message');

        if (! is_string($groupJid) || trim($groupJid) === '' || ! is_string($message) || trim($message) === '') {
            return response()->json(['ok' => true, 'handled' => false, 'reply' => null]);
        }

        $quoted = $request->input('quoted_text');
        $sender = $request->input('sender');

        $result = $handler->handle(
            $groupJid,
            $message,
            is_string($quoted) ? $quoted : null,
            is_string($sender) ? $sender : null,
        );

        return response()->json([
            'ok' => true,
            'handled' => $result['handled'],
            'reply' => $result['reply'],
        ]);
    }
}
