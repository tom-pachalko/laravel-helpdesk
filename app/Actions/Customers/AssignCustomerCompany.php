<?php

namespace App\Actions\Customers;

use App\Contracts\Tickets\RecordsTicketEvents;
use App\Enums\TicketEventType;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AssignCustomerCompany
{
    public function __construct(private readonly RecordsTicketEvents $recordTicketEvent) {}

    public function execute(Customer $customer, ?Company $company, ?User $actor = null): Customer
    {
        return DB::transaction(function () use ($customer, $company, $actor): Customer {
            $customer->update([
                'company_id' => $company?->id,
            ]);

            if ($company !== null) {
                $affectedTickets = Ticket::query()
                    ->with('assignee:id,name')
                    ->where('customer_id', $customer->id)
                    ->whereNotNull('assignee_id')
                    ->whereNotIn(
                        'assignee_id',
                        User::query()->eligibleAssigneesFor($company->id)->select('users.id'),
                    )
                    ->get();

                if ($affectedTickets->isNotEmpty()) {
                    Ticket::query()
                        ->whereKey($affectedTickets->modelKeys())
                        ->update(['assignee_id' => null]);

                    foreach ($affectedTickets as $ticket) {
                        $this->recordTicketEvent->execute(
                            ticket: $ticket,
                            type: TicketEventType::Assigned,
                            actor: $actor,
                            payload: [
                                'from_assignee_id' => $ticket->assignee_id,
                                'from_assignee_name' => $ticket->assignee?->name,
                                'to_assignee_id' => null,
                                'to_assignee_name' => null,
                                'reason' => 'company_scope_mismatch',
                            ],
                        );
                    }
                }
            }

            return $customer->refresh();
        });
    }
}
