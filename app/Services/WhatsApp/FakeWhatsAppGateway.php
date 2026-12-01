<?php

namespace App\Services\WhatsApp;

/**
 * Gateway palsu untuk test dan pengembangan lokal. Hanya mencatat pesan
 * yang "dikirim" ke memori — TIDAK PERNAH mengirim pesan sungguhan.
 */
class FakeWhatsAppGateway implements WhatsAppGateway
{
    /** @var list<array{to: string, message: string}> */
    public array $sent = [];

    public int $attempts = 0;

    public function __construct(private readonly bool $fail = false) {}

    public function send(string $to, string $message): WhatsAppSendResult
    {
        $this->attempts++;

        if ($this->fail) {
            return WhatsAppSendResult::failure('Gateway palsu: pengiriman gagal.');
        }

        $this->sent[] = ['to' => $to, 'message' => $message];

        return WhatsAppSendResult::success('fake-'.$this->attempts);
    }
}
