<?php

namespace App\Filament\Resources\Users\Pages;

use App\Actions\Staff\SyncAgentCompanies;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use App\Support\EmailAddress;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    /**
     * @var list<int|string>
     */
    private array $companyIds = [];

    protected function beforeValidate(): void
    {
        if (is_array($this->data) && is_string($this->data['email'] ?? null)) {
            $this->data['email'] = EmailAddress::normalize($this->data['email']);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $raw = $data['companyIds'] ?? [];
        $this->companyIds = is_array($raw) ? array_values($raw) : [];
        unset($data['companyIds']);

        $data['email'] = EmailAddress::normalize((string) ($data['email'] ?? ''));

        return $data;
    }

    protected function afterCreate(): void
    {
        /** @var User $staff */
        $staff = $this->getRecord();
        app(SyncAgentCompanies::class)->execute($staff, $this->companyIds);
    }
}
