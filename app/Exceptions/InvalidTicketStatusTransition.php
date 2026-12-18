<?php

namespace App\Exceptions;

use App\Enums\TicketStatus;
use RuntimeException;

class InvalidTicketStatusTransition extends RuntimeException
{
    public static function from(TicketStatus $from, TicketStatus $to): self
    {
        return new self("Cannot transition ticket status from {$from->value} to {$to->value}.");
    }
}
