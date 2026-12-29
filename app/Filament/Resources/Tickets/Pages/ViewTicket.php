<?php

namespace App\Filament\Resources\Tickets\Pages;

use App\Actions\Tickets\AddStaffMessage;
use App\Enums\TicketStatus;
use App\Filament\Resources\Tickets\Actions\TicketHeaderActions;
use App\Filament\Resources\Tickets\Schemas\TicketReplyForm;
use App\Filament\Resources\Tickets\TicketResource;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Collection;

class ViewTicket extends ViewRecord
{
    protected static string $resource = TicketResource::class;

    protected string $view = 'filament.resources.tickets.pages.view-ticket';

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $this->resetReplyComposer();
    }

    public function replyForm(Schema $schema): Schema
    {
        return TicketReplyForm::configure($schema, $this->ticketRecord());
    }

    public function getDefaultTestingSchemaName(): ?string
    {
        return 'replyForm';
    }

    /**
     * @return list<Action>
     */
    protected function getHeaderActions(): array
    {
        return TicketHeaderActions::make(
            $this->ticketRecord(),
            function (Ticket $updated): void {
                $this->record = $updated->loadMissing(['customer.company', 'assignee']);
                $this->resetReplyComposer();
            },
        );
    }

    /**
     * @return Collection<int, Message>
     */
    public function ticketMessages(): Collection
    {
        return $this->ticketRecord()
            ->messages()
            ->with(['user', 'customer', 'attachments'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return Collection<int, TicketEvent>
     */
    public function ticketEvents(): Collection
    {
        return $this->ticketRecord()
            ->events()
            ->with('user')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    public function submitMessage(AddStaffMessage $addStaffMessage): void
    {
        $staff = $this->activeStaff();
        $ticket = $this->ticketRecord();
        $this->trimDraftBody();

        /** @var array{mode?: string, body: string, nextStatus?: string|null, attachments?: array<int|string, mixed>} $validated */
        $validated = $this->getSchema('replyForm')->getState();
        $attachments = is_array($validated['attachments'] ?? null) ? $validated['attachments'] : [];

        if (($validated['mode'] ?? 'public') === 'internal') {
            $title = $this->postInternalNote($addStaffMessage, $staff, $ticket, $validated['body'], $attachments);
        } else {
            $title = $this->postPublicReply(
                $addStaffMessage,
                $staff,
                $ticket,
                $validated['body'],
                $validated['nextStatus'] ?? null,
                $attachments,
            );
        }

        $fresh = $ticket->fresh(['customer.company', 'assignee']);
        $this->record = $fresh instanceof Ticket ? $fresh : $ticket;
        $this->resetReplyComposer();

        Notification::make()->success()->title($title)->send();
    }

    /**
     * @param  array<int|string, mixed>  $attachments
     */
    private function postInternalNote(
        AddStaffMessage $addStaffMessage,
        User $staff,
        Ticket $ticket,
        string $body,
        array $attachments,
    ): string {
        abort_unless($staff->can('addInternalNote', $ticket), 403);

        $addStaffMessage->execute($staff, $ticket, $body, true, null, $attachments);

        return 'Internal note added.';
    }

    /**
     * @param  array<int|string, mixed>  $attachments
     */
    private function postPublicReply(
        AddStaffMessage $addStaffMessage,
        User $staff,
        Ticket $ticket,
        string $body,
        ?string $rawStatus,
        array $attachments,
    ): string {
        abort_unless($staff->can('reply', $ticket), 403);

        $nextStatus = $this->resolveNextStatus($ticket, $staff, $rawStatus);
        $addStaffMessage->execute($staff, $ticket, $body, false, $nextStatus, $attachments);

        return 'Reply sent.';
    }

    private function activeStaff(): User
    {
        $staff = auth('web')->user();
        abort_unless($staff instanceof User && $staff->is_active, 403);

        return $staff;
    }

    private function trimDraftBody(): void
    {
        if (is_array($this->data) && is_string($this->data['body'] ?? null)) {
            $this->data['body'] = trim($this->data['body']);
        }
    }

    private function resolveNextStatus(Ticket $ticket, User $staff, ?string $rawStatus): ?TicketStatus
    {
        if ($rawStatus === null || $rawStatus === '') {
            return null;
        }

        $nextStatus = TicketStatus::from($rawStatus);

        if ($nextStatus !== $ticket->status) {
            abort_unless($staff->can('transitionStatus', $ticket), 403);
        }

        return $nextStatus;
    }

    public function ticketRecord(): Ticket
    {
        /** @var Ticket $record */
        $record = $this->getRecord();
        $record->loadMissing(['customer.company', 'assignee']);

        return $record;
    }

    private function resetReplyComposer(): void
    {
        $ticket = $this->ticketRecord();

        $this->getSchema('replyForm')->fill([
            'mode' => 'public',
            'body' => '',
            'attachments' => [],
            'nextStatus' => $ticket->status === TicketStatus::Open
                ? TicketStatus::InProgress->value
                : null,
        ]);
    }
}
