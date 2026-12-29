<?php

namespace App\Mail;

use App\Models\Ticket;
use App\Models\User;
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
class TicketAssignedMail extends Mailable implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public Ticket $ticket,
        public User $assignee,
        public ?User $actor,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "[Ticket #{$this->ticket->id}] Assigned to you: {$this->ticket->subject}",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.tickets.assigned',
            with: [
                'staffUrl' => TicketNotificationLink::forStaff($this->ticket),
            ],
        );
    }
}
