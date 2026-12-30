<?php

namespace App\Filament\Resources\Tickets\Tables;

use App\Actions\Tickets\AssignTicket;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class TicketsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('id')
                    ->label('#')
                    ->sortable(),
                TextColumn::make('subject')
                    ->searchable()
                    ->limit(50)
                    ->wrap()
                    ->weight('medium'),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(static fn (TicketStatus $state): string => $state->label())
                    ->color(static fn (TicketStatus $state): string => match ($state) {
                        TicketStatus::Open => 'info',
                        TicketStatus::InProgress => 'primary',
                        TicketStatus::WaitingCustomer => 'warning',
                        TicketStatus::Resolved => 'success',
                        TicketStatus::Closed => 'gray',
                    }),
                TextColumn::make('priority')
                    ->badge()
                    ->sortable()
                    ->formatStateUsing(static fn (TicketPriority $state): string => $state->label())
                    ->color(static fn (TicketPriority $state): string => match ($state) {
                        TicketPriority::Low => 'gray',
                        TicketPriority::Medium => 'info',
                        TicketPriority::High => 'danger',
                    }),
                TextColumn::make('customer.company.name')
                    ->label('Company')
                    ->placeholder('Unassigned'),
                TextColumn::make('requester_name')
                    ->label('Requester')
                    ->searchable(['requester_name', 'requester_email'])
                    ->description(static fn (Ticket $record): string => $record->requester_email.' · '.($record->customer_id !== null ? 'Customer' : 'Guest')),
                TextColumn::make('assignee.name')
                    ->label('Assignee')
                    ->placeholder('Unassigned'),
                TextColumn::make('updated_at')
                    ->label('Updated')
                    ->since()
                    ->sortable(),
            ])
            ->filters(TicketTableFilters::make())
            ->recordActions([
                ViewAction::make(),
                Action::make('assignToMe')
                    ->label('Assign to me')
                    ->icon('heroicon-o-user-plus')
                    ->visible(static function (Ticket $record): bool {
                        $staff = auth('web')->user();

                        return $staff instanceof User
                            && $record->assignee_id !== $staff->id
                            && $staff->can('assign', $record)
                            && app(AssignTicket::class)->isEligibleAssignee($record, $staff);
                    })
                    ->authorize(static function (Ticket $record): bool {
                        $staff = auth('web')->user();

                        return $staff instanceof User && $staff->can('assign', $record);
                    })
                    ->action(static function (Ticket $record, AssignTicket $assignTicket): void {
                        $staff = auth('web')->user();
                        abort_unless($staff instanceof User, 403);

                        $assignTicket->execute($record, $staff, $staff);

                        Notification::make()
                            ->success()
                            ->title('Ticket assigned to you.')
                            ->send();
                    }),
            ]);
    }
}
