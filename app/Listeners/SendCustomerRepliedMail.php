<?php

namespace App\Listeners;

use App\Events\CustomerRepliedToTicket;
use App\Mail\CustomerRepliedToTicketMail;
use Illuminate\Support\Facades\Mail;

class SendCustomerRepliedMail
{
    public function handle(CustomerRepliedToTicket $event): void
    {
        $ticket = $event->ticket;
        $ticket->loadMissing(['assignee', 'customer']);
        $assignee = $ticket->assignee;

        if ($assignee === null || ! $assignee->is_active) {
            return;
        }

        if (! $assignee->can('view', $ticket)) {
            return;
        }

        Mail::to($assignee->email)->queue(new CustomerRepliedToTicketMail(
            ticket: $ticket,
            message: $event->message,
            customer: $event->customer,
        ));
    }
}
