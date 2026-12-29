<?php

namespace App\Filament\Resources\Companies\Pages;

use App\Actions\Staff\SyncCompanyAgents;
use App\Enums\Role;
use App\Filament\Resources\Companies\CompanyResource;
use App\Models\Company;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCompany extends EditRecord
{
    protected static string $resource = CompanyResource::class;

    /**
     * @var list<int|string>
     */
    private array $agentIds = [];

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Company $company */
        $company = $this->getRecord();

        $data['agentIds'] = $company->users()
            ->where('role', Role::Agent)
            ->pluck('users.id')
            ->all();

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $raw = $data['agentIds'] ?? [];
        $this->agentIds = is_array($raw) ? array_values($raw) : [];
        unset($data['agentIds']);

        return $data;
    }

    protected function afterSave(): void
    {
        /** @var Company $company */
        $company = $this->getRecord();
        $actor = auth('web')->user();
        app(SyncCompanyAgents::class)->execute($company, $this->agentIds, $actor instanceof User ? $actor : null);
    }
}
