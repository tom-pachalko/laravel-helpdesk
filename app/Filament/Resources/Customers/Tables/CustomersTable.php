<?php

namespace App\Filament\Resources\Customers\Tables;

use App\Actions\Customers\AssignCustomerCompany;
use App\Enums\Role;
use App\Models\Company;
use App\Models\Customer;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class CustomersTable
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
                TextColumn::make('company.name')
                    ->label('Company')
                    ->placeholder('Unassigned')
                    ->sortable(),
                TextColumn::make('email_verified_at')
                    ->label('Verification')
                    ->badge()
                    ->state(static fn (Customer $record): string => $record->email_verified_at !== null ? 'Verified' : 'Unverified')
                    ->color(static fn (Customer $record): string => $record->email_verified_at !== null ? 'success' : 'warning'),
                TextColumn::make('tickets_count')
                    ->label('Tickets')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Joined')
                    ->dateTime('M j, Y')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('company_id')
                    ->label('Company')
                    ->options(static fn (): array => self::companyFilterOptions()),
            ])
            ->recordActions([
                Action::make('assignCompany')
                    ->label('Assign company')
                    ->icon('heroicon-o-building-office')
                    ->visible(static function (Customer $record): bool {
                        $staff = auth('web')->user();

                        return $staff instanceof User && $staff->can('assignCompany', $record);
                    })
                    ->authorize(static function (Customer $record): bool {
                        $staff = auth('web')->user();

                        return $staff instanceof User && $staff->can('assignCompany', $record);
                    })
                    ->fillForm(static fn (Customer $record): array => ['company_id' => $record->company_id])
                    ->schema([
                        Select::make('company_id')
                            ->label('Company')
                            ->placeholder('No company')
                            ->options(static fn (): array => Company::query()->orderBy('name')->pluck('name', 'id')->all()),
                    ])
                    ->action(static function (Customer $record, array $data, AssignCustomerCompany $assignCustomerCompany): void {
                        $staff = auth('web')->user();
                        $companyId = $data['company_id'] ?? null;
                        $company = filled($companyId) ? Company::query()->findOrFail((int) $companyId) : null;

                        $assignCustomerCompany->execute($record, $company, $staff instanceof User ? $staff : null);

                        Notification::make()
                            ->success()
                            ->title('Customer company updated.')
                            ->send();
                    }),
            ]);
    }

    /**
     * @return array<int|string, string>
     */
    private static function companyFilterOptions(): array
    {
        $staff = auth('web')->user();

        if (! ($staff instanceof User)) {
            return [];
        }

        $query = $staff->role === Role::Admin
            ? Company::query()
            : $staff->companies();

        /** @var array<int|string, string> $options */
        $options = $query->orderBy('companies.name')->pluck('companies.name', 'companies.id')->all();

        return $options;
    }
}
