<?php

namespace App\Filament\Resources\Companies\Pages;

use App\Actions\Staff\SyncCompanyAgents;
use App\Filament\Resources\Companies\CompanyResource;
use App\Models\Company;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;

class CreateCompany extends CreateRecord
{
    protected static string $resource = CompanyResource::class;

    /**
     * @var list<int|string>
     */
    private array $agentIds = [];

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $raw = $data['agentIds'] ?? [];
        $this->agentIds = is_array($raw) ? array_values($raw) : [];
        unset($data['agentIds']);

        return $data;
    }

    protected function afterCreate(): void
    {
        /** @var Company $company */
        $company = $this->getRecord();
        $staff = auth('web')->user();
        app(SyncCompanyAgents::class)->execute($company, $this->agentIds, $staff instanceof User ? $staff : null);
    }
}
