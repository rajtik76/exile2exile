<?php

namespace App\Mail;

use App\Enums\ContactTopic;
use App\Enums\Queue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;

/**
 * A bug report or a message from the contact form, in plain text; a reply goes straight to the visitor who
 * left an address. Encrypted while it waits in the queue, for it holds personal data.
 */
#[Tries(4)]
#[Backoff(60, 300, 900)]
class ContactMessage extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        public ContactTopic $topic,
        public string $body,
        public ?string $senderEmail = null,
        public ?string $link = null,
    ) {
        $this->onQueue(Queue::Mail);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: $this->senderEmail === null ? [] : [new Address($this->senderEmail)],
            subject: $this->topic->mailSubject(),
        );
    }

    public function content(): Content
    {
        return new Content(text: 'mail.contact-message');
    }
}
