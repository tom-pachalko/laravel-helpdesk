<?php

namespace App\Models;

use App\Enums\TicketEventType;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property TicketEventType $type
 * @property array<string, mixed>|null $payload
 * @property-read User|null $user
 */
#[Fillable([
    'ticket_id',
    'user_id',
    'type',
    'payload',
])]
class TicketEvent extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => TicketEventType::class,
            'payload' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Ticket, $this>
     */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actorLabel(): string
    {
        $payload = $this->payload ?? [];
        $actorName = is_string($payload['actor_name'] ?? null) && $payload['actor_name'] !== ''
            ? $payload['actor_name']
            : 'System';
        $baseName = $this->user !== null ? $this->user->name : $actorName;

        return match ($payload['actor_type'] ?? null) {
            'customer' => "{$baseName} (Customer)",
            'guest' => "{$baseName} (Guest)",
            default => $baseName,
        };
    }

    public function summary(): string
    {
        $payload = $this->payload ?? [];

        return match ($this->type) {
            TicketEventType::Created => 'Ticket created',
            TicketEventType::Claimed => 'Ticket claimed by customer account',
            TicketEventType::CustomerReplied => $this->messageSummary('Customer reply posted', $payload),
            TicketEventType::StaffReplied => $this->messageSummary('Public reply posted', $payload),
            TicketEventType::InternalNoteAdded => $this->messageSummary('Internal note added', $payload),
            TicketEventType::StatusChanged => $this->statusChangedSummary($payload),
            TicketEventType::PriorityChanged => $this->priorityChangedSummary($payload),
            TicketEventType::Assigned => $this->assignedSummary($payload),
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function messageSummary(string $prefix, array $payload): string
    {
        $count = is_numeric($payload['attachments_count'] ?? null) ? (int) $payload['attachments_count'] : 0;

        if ($count <= 0) {
            return $prefix;
        }

        $noun = $count === 1 ? 'attachment' : 'attachments';

        return "{$prefix} ({$count} {$noun})";
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function statusChangedSummary(array $payload): string
    {
        $fromRaw = is_string($payload['from'] ?? null) ? $payload['from'] : '';
        $toRaw = is_string($payload['to'] ?? null) ? $payload['to'] : '';
        $fromLabel = TicketStatus::tryFrom($fromRaw)?->label() ?? $fromRaw;
        $toLabel = TicketStatus::tryFrom($toRaw)?->label() ?? $toRaw;

        return "Status changed from {$fromLabel} to {$toLabel}";
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function priorityChangedSummary(array $payload): string
    {
        $fromLabel = $this->resolvePriorityLabel($payload['from'] ?? null);
        $toLabel = $this->resolvePriorityLabel($payload['to'] ?? null);

        return "Priority changed from {$fromLabel} to {$toLabel}";
    }

    private function resolvePriorityLabel(mixed $raw): string
    {
        if (is_int($raw) || (is_string($raw) && ctype_digit($raw))) {
            return TicketPriority::tryFrom((int) $raw)?->label() ?? (string) $raw;
        }

        if (is_string($raw)) {
            return match ($raw) {
                'low' => TicketPriority::Low->label(),
                'medium' => TicketPriority::Medium->label(),
                'high' => TicketPriority::High->label(),
                default => $raw,
            };
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function assignedSummary(array $payload): string
    {
        $fromName = is_string($payload['from_assignee_name'] ?? null) && $payload['from_assignee_name'] !== ''
            ? $payload['from_assignee_name']
            : null;
        $toName = is_string($payload['to_assignee_name'] ?? null) && $payload['to_assignee_name'] !== ''
            ? $payload['to_assignee_name']
            : null;

        if ($toName === null) {
            return $fromName !== null
                ? "Unassigned (previously {$fromName})"
                : 'Unassigned';
        }

        if ($fromName !== null) {
            return "Reassigned from {$fromName} to {$toName}";
        }

        return "Assigned to {$toName}";
    }
}
