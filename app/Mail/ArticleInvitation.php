<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Carbon;

class ArticleInvitation extends Mailable
{
    public function __construct(
        public string $articleTitle,
        public string $senderEmail,
        public string $link,
        public ?Carbon $expiresAt,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Une fiche a été partagée avec vous');
    }

    public function content(): Content
    {
        return new Content(view: 'knowledge.invitation');
    }
}
