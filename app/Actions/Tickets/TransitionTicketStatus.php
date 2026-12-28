<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Exceptions\InvalidTicketStatusTransition;
use App\Models\Ticket;
use Illuminate\Support\Facades\DB;

class TransitionTicketStatus
{
    public function execute(Ticket $ticket, TicketStatus $to): Ticket
    {
        return DB::transaction(function () use ($ticket, $to) {
            $from = $ticket->status;
            $allowed = $this->allowedTransitions()[$from->value] ?? [];

            if (! in_array($to->value, $allowed, true)) {
                throw InvalidTicketStatusTransition::from($from, $to);
            }

            $ticket->update(['status' => $to]);

            return $ticket->refresh();
        });
    }

    /**
     * @return list<TicketStatus>
     */
    public function allowedTargetsFor(TicketStatus $from): array
    {
        $allowedValues = $this->allowedTransitions()[$from->value] ?? [];

        return array_map(
            static fn (string $value): TicketStatus => TicketStatus::from($value),
            $allowedValues,
        );
    }

    /**
     * @return array<string, list<string>>
     */
    private function allowedTransitions(): array
    {
        return [
            TicketStatus::Open->value => [
                TicketStatus::InProgress->value,
                TicketStatus::Closed->value,
            ],
            TicketStatus::InProgress->value => [
                TicketStatus::WaitingCustomer->value,
                TicketStatus::Resolved->value,
                TicketStatus::Closed->value,
            ],
            TicketStatus::WaitingCustomer->value => [
                TicketStatus::InProgress->value,
                TicketStatus::Resolved->value,
                TicketStatus::Closed->value,
            ],
            TicketStatus::Resolved->value => [
                TicketStatus::Closed->value,
                TicketStatus::InProgress->value,
            ],
            TicketStatus::Closed->value => [
                TicketStatus::Open->value,
            ],
        ];
    }
}
