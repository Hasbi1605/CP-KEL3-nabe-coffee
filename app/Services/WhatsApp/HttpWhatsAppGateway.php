<?php

namespace App\Services\WhatsApp;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class HttpWhatsAppGateway implements WhatsAppGateway
{
    public function send(string $to, string $message): WhatsAppSendResult
    {
        $url = rtrim((string) config('services.whatsapp.gateway_url'), '/').'/send';

        try {
            $response = Http::timeout((int) config('services.whatsapp.timeout', 5))
                ->post($url, ['to' => $to, 'message' => $message]);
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
