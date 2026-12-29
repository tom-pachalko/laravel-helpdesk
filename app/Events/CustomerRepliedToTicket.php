<?php

namespace App\Events;

use App\Models\Customer;
use App\Models\Message;
use App\Models\Ticket;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CustomerRepliedToTicket implements ShouldDispatchAfterCommit
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public Ticket $ticket,
        public Message $message,
        public Customer $customer,
    ) {}
}
