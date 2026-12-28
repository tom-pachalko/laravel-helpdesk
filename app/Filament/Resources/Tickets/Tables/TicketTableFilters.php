<?php

namespace App\Filament\Resources\Tickets\Tables;

use App\Enums\Role;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Company;
use App\Models\Ticket;
use App\Models\User;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;

class TicketTableFilters
{
    /**
     * @return list<SelectFilter>
     */
    public static function make(): array
    {
        return [
            SelectFilter::make('lifecycle')
                ->label('Queue view')
                ->options([
                    'open' => 'Open',
                    'closed' => 'Resolved & Closed',
                ])
                ->query(static function (Builder $query, array $data): Builder {
                    $value = $data['value'] ?? null;

                    if ($value === 'open') {
                        /** @var Builder<Ticket> $query */
                        $query->open();
                    } elseif ($value === 'closed') {
                        /** @var Builder<Ticket> $query */
                        $query->closed();
                    }

                    return $query;
                }),
            SelectFilter::make('status')
                ->options(self::statusOptions()),
            SelectFilter::make('priority')
                ->options(self::priorityOptions()),
            SelectFilter::make('company')
                ->options(static fn (): array => self::companyOptions())
                ->query(static function (Builder $query, array $data): Builder {
                    $value = $data['value'] ?? null;

                    if ($value === null || $value === '') {
                        return $query;
                    }

                    if ($value === 'unassigned') {
                        return $query->where(static function (Builder $q): void {
                            $q->whereNull('customer_id')
                                ->orWhereHas('customer', static fn (Builder $cq) => $cq->whereNull('company_id'));
                        });
                    }

                    return $query->whereHas(
                        'customer',
                        static fn (Builder $cq) => $cq->where('company_id', (int) $value),
                    );
                }),
            SelectFilter::make('assignee')
                ->options(static fn (): array => self::assigneeOptions())
                ->query(static function (Builder $query, array $data): Builder {
                    $value = $data['value'] ?? null;

                    if ($value === null || $value === '') {
                        return $query;
                    }

                    if ($value === 'unassigned') {
                        return $query->whereNull('assignee_id');
                    }

                    if ($value === 'me') {
                        return $query->where('assignee_id', auth('web')->id());
                    }

                    return $query->where('assignee_id', (int) $value);
                }),
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function statusOptions(): array
    {
        $options = [];

        foreach (TicketStatus::cases() as $status) {
            $options[$status->value] = $status->label();
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    private static function priorityOptions(): array
    {
        $options = [];

        foreach (TicketPriority::cases() as $priority) {
            $options[$priority->value] = $priority->label();
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    private static function companyOptions(): array
    {
        $staff = auth('web')->user();

        if (! ($staff instanceof User)) {
            return [];
        }

        $companiesQuery = $staff->role === Role::Admin
            ? Company::query()
            : $staff->companies();

        /** @var array<string, string> $companies */
        $companies = $companiesQuery->orderBy('companies.name')->pluck('companies.name', 'companies.id')->all();

        return ['unassigned' => 'No company'] + $companies;
    }

    /**
     * @return array<string, string>
     */
    private static function assigneeOptions(): array
    {
        /** @var array<string, string> $staff */
        $staff = User::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();

        return [
            'me' => 'Assigned to me',
            'unassigned' => 'Unassigned',
        ] + $staff;
    }
}
