<?php

namespace App\Mail;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Support\TicketNotificationLink;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Queue\SerializesModels;

#[DeleteWhenMissingModels]
class TicketStatusChangedMail extends Mailable implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public Ticket $ticket,
        public TicketStatus $fromStatus,
        public TicketStatus $toStatus,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "[Ticket #{$this->ticket->id}] Status updated to {$this->toStatus->label()}: {$this->ticket->subject}",
        );
    }

    public function content(): Content
    {
        $this->ticket->loadMissing('customer');

        return new Content(
            markdown: 'mail.tickets.status-changed',
            with: [
                'link' => TicketNotificationLink::forRequester($this->ticket),
            ],
        );
    }
}
