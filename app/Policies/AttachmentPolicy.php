<?php

namespace App\Policies;

use App\Models\Attachment;
use App\Models\Customer;
use App\Models\User;

class AttachmentPolicy
{
    public function __construct(
        private readonly TicketPolicy $ticketPolicy,
    ) {}

    public function view(User|Customer $actor, Attachment $attachment): bool
    {
        $attachment->loadMissing(['ticket', 'message']);
        $ticket = $attachment->ticket;

        if ($ticket === null || ! $this->ticketPolicy->view($actor, $ticket)) {
            return false;
        }

        if ($attachment->message_id !== null && $attachment->message?->ticket_id !== $attachment->ticket_id) {
            return false;
        }

        if ($actor instanceof Customer && $attachment->message?->is_internal === true) {
            return false;
        }

        return true;
    }

    public function download(User|Customer $actor, Attachment $attachment): bool
    {
        return $this->view($actor, $attachment);
    }
}
