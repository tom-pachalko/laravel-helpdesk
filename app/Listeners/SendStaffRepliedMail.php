<?php

namespace App\Listeners;

use App\Events\StaffRepliedToTicket;
use App\Mail\StaffRepliedToTicketMail;
use Illuminate\Support\Facades\Mail;

class SendStaffRepliedMail
{
    public function handle(StaffRepliedToTicket $event): void
    {
        if ($event->message->is_internal) {
            return;
        }

        $ticket = $event->ticket;
        $ticket->loadMissing('customer');

        $recipient = $ticket->customer !== null
            ? $ticket->customer->email
            : $ticket->requester_email;

        Mail::to($recipient)->queue(new StaffRepliedToTicketMail(
            ticket: $ticket,
            message: $event->message,
            staff: $event->staff,
            previousStatus: $event->previousStatus,
            currentStatus: $event->currentStatus,
        ));
    }
}
