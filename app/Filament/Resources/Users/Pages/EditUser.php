<?php

namespace App\Filament\Resources\Users\Pages;

use App\Actions\Staff\SyncAgentCompanies;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use App\Support\EmailAddress;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    /**
     * @var list<int|string>
     */
    private array $companyIds = [];

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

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
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var User $staff */
        $staff = $this->getRecord();

        $data['companyIds'] = $staff->companies()->pluck('companies.id')->all();

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var User $staff */
        $staff = $this->getRecord();

        $raw = $data['companyIds'] ?? [];
        $this->companyIds = is_array($raw) ? array_values($raw) : [];
        unset($data['companyIds']);

        $data['email'] = EmailAddress::normalize((string) ($data['email'] ?? ''));

        if ($staff->id === auth('web')->id()) {
            $data['role'] = $staff->role->value;
            $data['is_active'] = true;
        }

        return $data;
    }

    protected function afterSave(): void
    {
        /** @var User $staff */
        $staff = $this->getRecord();
        $actor = auth('web')->user();
        app(SyncAgentCompanies::class)->execute($staff->refresh(), $this->companyIds, $actor instanceof User ? $actor : null);
    }
}
