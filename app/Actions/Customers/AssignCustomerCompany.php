<?php

namespace App\Actions\Customers;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AssignCustomerCompany
{
    public function execute(Customer $customer, ?Company $company): Customer
    {
        return DB::transaction(function () use ($customer, $company): Customer {
            $customer->update([
                'company_id' => $company?->id,
            ]);

            if ($company !== null) {
                Ticket::query()
                    ->where('customer_id', $customer->id)
                    ->whereNotNull('assignee_id')
                    ->whereNotIn(
                        'assignee_id',
                        User::query()->eligibleAssigneesFor($company->id)->select('users.id'),
                    )
                    ->update(['assignee_id' => null]);
            }

            return $customer->refresh();
        });
    }
}
