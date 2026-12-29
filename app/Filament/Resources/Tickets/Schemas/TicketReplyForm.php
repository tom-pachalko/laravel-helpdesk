<?php

namespace App\Filament\Resources\Tickets\Schemas;

use App\Actions\Tickets\TransitionTicketStatus;
use App\Models\Ticket;
use App\Support\AttachmentUploadRules;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class TicketReplyForm
{
    public static function configure(Schema $schema, Ticket $ticket): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Add response')
                    ->schema([
                        Radio::make('mode')
                            ->label('Message type')
                            ->options([
                                'public' => 'Public reply',
                                'internal' => 'Internal note',
                            ])
                            ->default('public')
                            ->inline()
                            ->required()
                            ->live(),
                        Textarea::make('body')
                            ->label('Message')
                            ->rows(4)
                            ->required()
                            ->maxLength(5000),
                        Select::make('nextStatus')
                            ->label('Status after sending')
                            ->placeholder(static fn (): string => 'Keep current status ('.$ticket->status->label().')')
                            ->options(static fn (): array => self::allowedStatusOptions($ticket))
                            ->visible(static fn (Get $get): bool => ($get('mode') ?? 'public') === 'public'),
                        FileUpload::make('attachments')
                            ->label('Attachments')
                            ->multiple()
                            ->storeFiles(false)
                            ->maxFiles(AttachmentUploadRules::MAX_FILES)
                            ->maxSize(AttachmentUploadRules::MAX_FILE_SIZE_KB)
                            ->acceptedFileTypes(AttachmentUploadRules::ACCEPTED_MIME_TYPES)
                            ->rules(AttachmentUploadRules::fileRules())
                            ->helperText('Up to 5 files (max 10 MB each): JPG, PNG, WebP, GIF, PDF, TXT, LOG, CSV, ZIP.'),
                    ]),
            ]);
    }

    /**
     * @return array<string, string>
     */
    private static function allowedStatusOptions(Ticket $ticket): array
    {
        $options = [];

        foreach (app(TransitionTicketStatus::class)->allowedTargetsFor($ticket->status) as $target) {
            $options[$target->value] = $target->label();
        }

        return $options;
    }
}
