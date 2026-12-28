<?php

namespace App\Actions\Staff;

use App\Enums\Role;
use App\Models\Company;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class SyncCompanyAgents
{
    /**
     * @param  array<int, int|string>  $agentIds
     */
    public function execute(Company $company, array $agentIds): Company
    {
        $normalizedIds = array_values(array_unique(array_map('intval', $agentIds)));

        return DB::transaction(function () use ($company, $normalizedIds): Company {
            $validAgentIds = $normalizedIds === []
                ? []
                : User::query()
                    ->where('role', Role::Agent)
                    ->whereIn('id', $normalizedIds)
                    ->pluck('id')
                    ->map(static fn (mixed $id): int => (int) $id)
                    ->all();

            $previousAgentIds = $company->users()
                ->where('role', Role::Agent)
                ->pluck('users.id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            $detachedAgentIds = array_values(array_diff($previousAgentIds, $validAgentIds));

            $company->users()->sync($validAgentIds);

            if ($detachedAgentIds !== []) {
                Ticket::query()
                    ->whereIn('assignee_id', $detachedAgentIds)
                    ->whereHas('customer', fn (Builder $query) => $query->where('company_id', $company->id))
                    ->update(['assignee_id' => null]);
            }

            return $company->refresh();
        });
    }
}
