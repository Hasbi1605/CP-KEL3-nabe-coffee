<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ReservationNotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<string, mixed>  $templateData
     */
    public function __construct(
        public readonly string $mailSubject,
        public readonly string $messageBody,
        public readonly ?string $htmlView = null,
        public readonly array $templateData = [],
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->mailSubject,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: $this->htmlView ?? 'emails.plain-fallback',
            text: 'emails.plain-text',
            with: array_merge(
                [
                    'title' => $this->mailSubject,
                    'mailSubject' => $this->mailSubject,
                    'messageBody' => $this->messageBody,
                ],
                $this->templateData,
            ),
        );
    }
}
