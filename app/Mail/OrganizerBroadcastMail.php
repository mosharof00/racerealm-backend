<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrganizerBroadcastMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Create a new message instance.
     */
    public function __construct(
        public string $subjectLine,
        public string $messageContent,
        public string $recipientName,
        public string $organizerName,
        public ?string $organizationName = null,
        public ?string $eventTitle = null,
    ) {}

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->subjectLine,
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.OrganizerBroadcastMail',
            with: [
                'subjectLine' => $this->subjectLine,
                'messageContent' => $this->messageContent,
                'recipientName' => $this->recipientName,
                'organizerName' => $this->organizerName,
                'organizationName' => $this->organizationName,
                'eventTitle' => $this->eventTitle,
                'appName' => config('app.name'),
            ],
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
