<?php

namespace App\Listeners;

use App\Events\TicketCreated;
use App\Mail\TicketCreatedMail;
use Illuminate\Support\Facades\Mail;

class SendTicketCreatedMail
{
    public function handle(TicketCreated $event): void
    {
        $ticket = $event->ticket;
        $ticket->loadMissing('customer');

        $recipient = $ticket->customer !== null
            ? $ticket->customer->email
            : $ticket->requester_email;

        Mail::to($recipient)->queue(new TicketCreatedMail($ticket));
    }
}
