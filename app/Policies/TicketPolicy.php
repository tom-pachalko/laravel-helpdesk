<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;

class TicketPolicy
{
    public function viewAny(User|Customer $actor): bool
    {
        if ($actor instanceof Customer) {
            return $actor->hasVerifiedEmail();
        }

        return true;
    }

    public function view(User|Customer $actor, Ticket $ticket): bool
    {
        if ($actor instanceof Customer) {
            return $this->canCustomerViewTicket($actor, $ticket);
        }

        return $this->canStaffViewTicket($actor, $ticket);
    }

    public function create(User|Customer $actor): bool
    {
        if ($actor instanceof Customer) {
            return $actor->hasVerifiedEmail();
        }

        return true;
    }

    public function reply(User|Customer $actor, Ticket $ticket): bool
    {
        return $this->view($actor, $ticket);
    }

    public function addInternalNote(User|Customer $actor, Ticket $ticket): bool
    {
        return $actor instanceof User && $this->canStaffViewTicket($actor, $ticket);
    }

    public function transitionStatus(User|Customer $actor, Ticket $ticket): bool
    {
        return $actor instanceof User && $this->canStaffViewTicket($actor, $ticket);
    }

    public function assign(User|Customer $actor, Ticket $ticket): bool
    {
        return $actor instanceof User && $this->canStaffViewTicket($actor, $ticket);
    }

    public function updatePriority(User|Customer $actor, Ticket $ticket): bool
    {
        return $actor instanceof User && $this->canStaffViewTicket($actor, $ticket);
    }

    private function canStaffViewTicket(User $staff, Ticket $ticket): bool
    {
        if ($staff->role === Role::Admin || $ticket->company_id === null) {
            return true;
        }

        if ($staff->relationLoaded('companies')) {
            return $staff->companies->contains('id', $ticket->company_id);
        }

        return $staff->companies()->whereKey($ticket->company_id)->exists();
    }

    private function canCustomerViewTicket(Customer $customer, Ticket $ticket): bool
    {
        return $customer->hasVerifiedEmail()
            && $ticket->customer_id !== null
            && $ticket->customer_id === $customer->id;
    }
}
