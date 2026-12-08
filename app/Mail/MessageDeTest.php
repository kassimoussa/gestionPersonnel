<?php

namespace App\Mail;

use App\Models\ParametresApplication;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Courriel envoyé depuis l'écran Connexions pour vérifier que la messagerie est bien réglée.
 */
class MessageDeTest extends Mailable
{
    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Courriel de test');
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.message-de-test',
            with: ['nomApplication' => ParametresApplication::courants()->nom_application],
        );
    }
}
