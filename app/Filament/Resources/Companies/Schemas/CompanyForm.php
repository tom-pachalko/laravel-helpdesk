<?php

namespace App\Filament\Resources\Companies\Schemas;

use App\Enums\Role;
use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class CompanyForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
                Select::make('agentIds')
                    ->label('Assigned agents')
                    ->multiple()
                    ->searchable()
                    ->options(static fn (): array => User::query()
                        ->where('role', Role::Agent)
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all()),
            ]);
    }
}
