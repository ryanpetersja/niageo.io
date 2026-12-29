<?php

namespace App\Mail;

use App\Models\BrandingSetting;
use App\Models\GameAction;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * A client email written for a game move (docs/game.md). Plain text, sent
 * from the branding address.
 */
class GameMoveMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public GameAction $action, public BrandingSetting $branding) {}

    public function envelope(): Envelope
    {
        $envelope = new Envelope(subject: (string) $this->action->subject);
        if ($this->branding->email) {
            $envelope->from(new Address($this->branding->email, $this->branding->company_name));
        }

        return $envelope;
    }

    public function content(): Content
    {
        return new Content(text: 'emails.game-move', with: ['body' => (string) $this->action->body]);
    }
}
