<?php

namespace App\Filament\Resources\Tickets\Actions;

use App\Actions\Tickets\AssignTicket;
use App\Actions\Tickets\TransitionTicketStatus;
use App\Actions\Tickets\UpdateTicketPriority;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;

class TicketHeaderActions
{
    /**
     * @param  Closure(Ticket): void  $onMutated
     * @return list<Action>
     */
    public static function make(Ticket $ticket, Closure $onMutated): array
    {
        return [
            self::assignToMeAction($ticket, $onMutated),
            self::assignAction($ticket, $onMutated),
            self::changeStatusAction($ticket, $onMutated),
            self::changePriorityAction($ticket, $onMutated),
        ];
    }

    /**
     * @param  Closure(Ticket): void  $onMutated
     */
    private static function assignToMeAction(Ticket $ticket, Closure $onMutated): Action
    {
        return Action::make('assignToMe')
            ->label('Assign to me')
            ->icon('heroicon-o-user-plus')
            ->visible(static function () use ($ticket): bool {
                $staff = auth('web')->user();

                return $staff instanceof User
                    && $ticket->assignee_id !== $staff->id
                    && $staff->can('assign', $ticket)
                    && app(AssignTicket::class)->isEligibleAssignee($ticket, $staff);
            })
            ->authorize(static function () use ($ticket): bool {
                $staff = auth('web')->user();

                return $staff instanceof User && $staff->can('assign', $ticket);
            })
            ->action(static function (AssignTicket $assignTicket) use ($ticket, $onMutated): void {
                $staff = auth('web')->user();
                abort_unless($staff instanceof User, 403);

                $updated = $assignTicket->execute($ticket, $staff, $staff);
                $onMutated($updated);

                Notification::make()->success()->title('Ticket assigned to you.')->send();
            });
    }

    /**
     * @param  Closure(Ticket): void  $onMutated
     */
    private static function assignAction(Ticket $ticket, Closure $onMutated): Action
    {
        return Action::make('assign')
            ->label('Assign')
            ->icon('heroicon-o-user')
            ->authorize(static function () use ($ticket): bool {
                $staff = auth('web')->user();

                return $staff instanceof User && $staff->can('assign', $ticket);
            })
            ->fillForm(static fn (): array => ['assignee_id' => $ticket->assignee_id])
            ->schema([
                Select::make('assignee_id')
                    ->label('Assignee')
                    ->placeholder('Unassigned')
                    ->options(static fn (): array => User::query()
                        ->eligibleAssigneesFor($ticket->resolvedCompanyId())
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all()),
            ])
            ->action(static function (array $data, AssignTicket $assignTicket) use ($ticket, $onMutated): void {
                $staff = auth('web')->user();
                $assigneeId = $data['assignee_id'] ?? null;
                $assignee = filled($assigneeId) ? User::query()->findOrFail((int) $assigneeId) : null;

                $updated = $assignTicket->execute($ticket, $assignee, $staff instanceof User ? $staff : null);
                $onMutated($updated);

                Notification::make()->success()->title('Assignee updated.')->send();
            });
    }

    /**
     * @param  Closure(Ticket): void  $onMutated
     */
    private static function changeStatusAction(Ticket $ticket, Closure $onMutated): Action
    {
        return Action::make('changeStatus')
            ->label('Change status')
            ->icon('heroicon-o-arrow-path')
            ->authorize(static function () use ($ticket): bool {
                $staff = auth('web')->user();

                return $staff instanceof User && $staff->can('transitionStatus', $ticket);
            })
            ->disabled(static fn (): bool => app(TransitionTicketStatus::class)->allowedTargetsFor($ticket->status) === [])
            ->schema([
                Select::make('status')
                    ->label('New status')
                    ->options(static function () use ($ticket): array {
                        $options = [];

                        foreach (app(TransitionTicketStatus::class)->allowedTargetsFor($ticket->status) as $target) {
                            $options[$target->value] = $target->label();
                        }

                        return $options;
                    })
                    ->required(),
            ])
            ->action(static function (array $data, TransitionTicketStatus $transition) use ($ticket, $onMutated): void {
                $staff = auth('web')->user();
                $updated = $transition->execute(
                    $ticket,
                    TicketStatus::from((string) $data['status']),
                    $staff instanceof User ? $staff : null,
                );
                $onMutated($updated);

                Notification::make()->success()->title('Status updated.')->send();
            });
    }

    /**
     * @param  Closure(Ticket): void  $onMutated
     */
    private static function changePriorityAction(Ticket $ticket, Closure $onMutated): Action
    {
        return Action::make('changePriority')
            ->label('Change priority')
            ->icon('heroicon-o-flag')
            ->authorize(static function () use ($ticket): bool {
                $staff = auth('web')->user();

                return $staff instanceof User && $staff->can('updatePriority', $ticket);
            })
            ->fillForm(static fn (): array => ['priority' => $ticket->priority->value])
            ->schema([
                Select::make('priority')
                    ->label('Priority')
                    ->options(static function (): array {
                        $options = [];

                        foreach (TicketPriority::cases() as $priority) {
                            $options[$priority->value] = $priority->label();
                        }

                        return $options;
                    })
                    ->required(),
            ])
            ->action(static function (array $data, UpdateTicketPriority $updatePriority) use ($ticket, $onMutated): void {
                $staff = auth('web')->user();
                $updated = $updatePriority->execute(
                    $ticket,
                    TicketPriority::from((string) $data['priority']),
                    $staff instanceof User ? $staff : null,
                );
                $onMutated($updated);

                Notification::make()->success()->title('Priority updated.')->send();
            });
    }
}
