<?php

namespace App\Filament\Resources\Tickets\Schemas;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class TicketInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Ticket details')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('subject')
                            ->columnSpanFull(),
                        TextEntry::make('status')
                            ->badge()
                            ->formatStateUsing(static fn (TicketStatus $state): string => $state->label()),
                        TextEntry::make('priority')
                            ->badge()
                            ->formatStateUsing(static fn (TicketPriority $state): string => $state->label()),
                        TextEntry::make('company_label')
                            ->label('Company')
                            ->state(static fn (Ticket $record): string => $record->customer?->company->name ?? 'Unassigned'),
                        TextEntry::make('assignee.name')
                            ->label('Assignee')
                            ->placeholder('Unassigned'),
                        TextEntry::make('requester_name')
                            ->label('Requester name'),
                        TextEntry::make('requester_email')
                            ->label('Requester email'),
                        TextEntry::make('account_type')
                            ->label('Requester type')
                            ->badge()
                            ->state(static fn (Ticket $record): string => $record->customer_id !== null ? 'Customer' : 'Guest'),
                        TextEntry::make('created_at')
                            ->label('Created')
                            ->dateTime('M j, Y H:i'),
                        TextEntry::make('updated_at')
                            ->label('Last activity')
                            ->dateTime('M j, Y H:i'),
                    ]),
            ]);
    }
}
