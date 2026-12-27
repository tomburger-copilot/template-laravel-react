<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class ConfirmSocialLoginMailable extends Mailable
{
    public function __construct(
        public string $provider,
        public string $confirmationUrl,
        public string $language,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->language === 'cs'
            ? 'Potvrzení přihlášení'
            : 'Confirm your sign-in');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.confirm-social-login');
    }
}
