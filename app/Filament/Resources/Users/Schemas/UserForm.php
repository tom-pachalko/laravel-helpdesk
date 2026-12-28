<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Enums\Role;
use App\Models\Company;
use App\Models\User;
use App\Support\EmailAddress;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Password;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),
                TextInput::make('email')
                    ->email()
                    ->required()
                    ->maxLength(255)
                    ->dehydrateStateUsing(static fn (?string $state): string => EmailAddress::normalize((string) $state))
                    ->unique(ignoreRecord: true),
                Select::make('role')
                    ->options(self::roleOptions())
                    ->required()
                    ->default(Role::Agent->value)
                    ->live()
                    ->disabled(static fn (?User $record): bool => self::isCurrentStaff($record)),
                Toggle::make('is_active')
                    ->label('Active')
                    ->default(true)
                    ->disabled(static fn (?User $record): bool => self::isCurrentStaff($record)),
                TextInput::make('password')
                    ->password()
                    ->required(static fn (string $operation): bool => $operation === 'create')
                    ->rule(Password::defaults())
                    ->dehydrated(static fn (?string $state): bool => filled($state)),
                Select::make('companyIds')
                    ->label('Assigned companies')
                    ->multiple()
                    ->searchable()
                    ->options(static fn (): array => Company::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->visible(static fn (Get $get): bool => self::isAgentRole($get('role'))),
            ]);
    }

    /**
     * @return array<string, string>
     */
    private static function roleOptions(): array
    {
        $options = [];

        foreach (Role::cases() as $role) {
            $options[$role->value] = $role->label();
        }

        return $options;
    }

    private static function isCurrentStaff(?User $record): bool
    {
        return $record !== null && $record->id === auth('web')->id();
    }

    private static function isAgentRole(mixed $role): bool
    {
        $value = $role instanceof Role ? $role->value : (string) $role;

        return $value === Role::Agent->value;
    }
}
