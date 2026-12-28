<?php

namespace App\Filament\Resources\Users\Tables;

use App\Enums\Role;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('role')
                    ->badge()
                    ->formatStateUsing(static fn (Role $state): string => $state->label())
                    ->color(static fn (Role $state): string => match ($state) {
                        Role::Admin => 'primary',
                        Role::Agent => 'gray',
                    }),
                TextColumn::make('is_active')
                    ->label('Status')
                    ->badge()
                    ->state(static fn (User $record): string => $record->is_active ? 'Active' : 'Inactive')
                    ->color(static fn (User $record): string => $record->is_active ? 'success' : 'danger'),
                TextColumn::make('companies.name')
                    ->label('Companies')
                    ->badge()
                    ->placeholder('Global (Admin)'),
                TextColumn::make('messages_count')
                    ->label('Messages')
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
