<?php

namespace App\Mail;

use App\Enums\TicketStatus;
use App\Models\Message;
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
class StaffRepliedToTicketMail extends Mailable implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public Ticket $ticket,
        public Message $message,
        public User $staff,
        public TicketStatus $previousStatus,
        public TicketStatus $currentStatus,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "[Ticket #{$this->ticket->id}] New reply: {$this->ticket->subject}",
        );
    }

    public function content(): Content
    {
        $this->ticket->loadMissing('customer');
        $this->message->loadMissing('attachments');

        return new Content(
            markdown: 'mail.tickets.staff-replied',
            with: [
                'link' => TicketNotificationLink::forRequester($this->ticket),
                'attachmentsCount' => $this->message->attachments->count(),
            ],
        );
    }
}
