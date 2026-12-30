<?php

namespace App\Actions\Tickets;

use App\Contracts\Tickets\RecordsTicketEvents;
use App\Enums\StatusTransitionSource;
use App\Enums\TicketEventType;
use App\Enums\TicketStatus;
use App\Events\TicketStatusChanged;
use App\Exceptions\InvalidTicketStatusTransition;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class TransitionTicketStatus
{
    public function __construct(private readonly RecordsTicketEvents $recordTicketEvent) {}

    public function execute(
        Ticket $ticket,
        TicketStatus $to,
        User|Customer|null $actor = null,
        StatusTransitionSource $source = StatusTransitionSource::Standalone,
    ): Ticket {
        return DB::transaction(function () use ($ticket, $to, $actor, $source) {
            $from = $ticket->status;
            $allowed = $this->allowedTransitions()[$from->value] ?? [];

            if (! in_array($to->value, $allowed, true)) {
                throw InvalidTicketStatusTransition::from($from, $to);
            }

            $ticket->update(['status' => $to]);

            $this->recordTicketEvent->execute(
                ticket: $ticket,
                type: TicketEventType::StatusChanged,
                actor: $actor,
                payload: [
                    'from' => $from->value,
                    'to' => $to->value,
                    'source' => $source->value,
                ],
            );

            $updated = $ticket->refresh();

            TicketStatusChanged::dispatch(
                $updated,
                $from,
                $to,
                $actor instanceof User ? $actor : null,
                $source,
            );

            return $updated;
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
