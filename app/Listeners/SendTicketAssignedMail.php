<?php

namespace App\Listeners;

use App\Events\TicketAssigned;
use App\Mail\TicketAssignedMail;
use Illuminate\Support\Facades\Mail;

class SendTicketAssignedMail
{
    public function handle(TicketAssigned $event): void
    {
        $assignee = $event->assignee;

        if ($assignee === null || ! $assignee->is_active) {
            return;
        }

        if ($event->actor !== null && $event->actor->id === $assignee->id) {
            return;
        }

        Mail::to($assignee->email)->queue(new TicketAssignedMail(
            ticket: $event->ticket,
            assignee: $assignee,
            actor: $event->actor,
        ));
    }
}
