<?php

namespace App\Services\WhatsApp;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class HttpWhatsAppGateway implements WhatsAppGateway
{
    public function send(string $to, string $message): WhatsAppSendResult
    {
        $url = rtrim((string) config('services.whatsapp.gateway_url'), '/').'/send';

        $http = Http::timeout((int) config('services.whatsapp.timeout', 5));

        // Shared secret untuk POST /send (lihat docs/whatsapp-baileys.md).
        // Service menolak tanpa secret (503) atau dengan secret salah
        // (401); penolakan itu mengalir ke jalur retry + fallback wa.me
        // seperti kegagalan gateway lainnya.
        if (($secret = (string) config('services.whatsapp.secret', '')) !== '') {
            $http = $http->withHeader('X-WhatsApp-Secret', $secret);
        }

        try {
            $response = $http->post($url, ['to' => $to, 'message' => $message]);
        } catch (ConnectionException $e) {
            throw new WhatsAppGatewayException(
                'Gateway WhatsApp tidak dapat dihubungi: '.$e->getMessage(), 0, $e
            );
        }

        if (! $response->successful() || $response->json('ok') !== true) {
            throw new WhatsAppGatewayException(
                'Gateway WhatsApp menolak pengiriman: '.($response->json('error') ?? $response->body())
            );
        }

        return WhatsAppSendResult::success($response->json('messageId'));
    }
}
