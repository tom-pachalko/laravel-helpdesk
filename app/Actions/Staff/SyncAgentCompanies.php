<?php

namespace App\Actions\Staff;

use App\Enums\Role;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class SyncAgentCompanies
{
    /**
     * @param  array<int, int|string>  $companyIds
     */
    public function execute(User $staff, array $companyIds): User
    {
        $normalizedIds = array_values(array_unique(array_map('intval', $companyIds)));

        return DB::transaction(function () use ($staff, $normalizedIds): User {
            if (! $staff->is_active) {
                $staff->assignedTickets()->update(['assignee_id' => null]);
            }

            if ($staff->role === Role::Admin) {
                $staff->companies()->sync([]);

                return $staff->refresh();
            }

            $staff->companies()->sync($normalizedIds);

            Ticket::query()
                ->where('assignee_id', $staff->id)
                ->whereHas('customer', function (Builder $query) use ($normalizedIds): void {
                    $query->whereNotNull('company_id');

                    if ($normalizedIds !== []) {
                        $query->whereNotIn('company_id', $normalizedIds);
                    }
                })
                ->update(['assignee_id' => null]);

            return $staff->refresh();
        });
    }
}
