<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\Message;
use App\Models\User;

class MessagePolicy
{
    public function __construct(
        private readonly TicketPolicy $ticketPolicy,
    ) {}

    public function view(User|Customer $actor, Message $message): bool
    {
        $message->loadMissing('ticket');
        $ticket = $message->ticket;

        if ($ticket === null || ! $this->ticketPolicy->view($actor, $ticket)) {
            return false;
        }

        if ($actor instanceof Customer && $message->is_internal) {
            return false;
        }

        return true;
    }
}
