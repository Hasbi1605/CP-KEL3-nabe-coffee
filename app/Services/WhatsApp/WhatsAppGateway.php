<?php

namespace App\Services\WhatsApp;

interface WhatsAppGateway
{
    /**
     * Kirim satu pesan WhatsApp ke nomor tujuan (format internasional 62xxx).
     *
     * Mengembalikan hasil pengiriman; melempar WhatsAppGatewayException
     * bila gateway tidak dapat dihubungi atau menolak permintaan.
     */
    public function send(string $to, string $message): WhatsAppSendResult;
}
