<?php

namespace App\Enums;

enum TicketEventType: string
{
    case Created = 'created';
    case Claimed = 'claimed';
    case CustomerReplied = 'customer_replied';
    case StaffReplied = 'staff_replied';
    case InternalNoteAdded = 'internal_note_added';
    case StatusChanged = 'status_changed';
    case PriorityChanged = 'priority_changed';
    case Assigned = 'assigned';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Ticket created',
            self::Claimed => 'Ticket claimed',
            self::CustomerReplied => 'Customer replied',
            self::StaffReplied => 'Public reply added',
            self::InternalNoteAdded => 'Internal note added',
            self::StatusChanged => 'Status changed',
            self::PriorityChanged => 'Priority changed',
            self::Assigned => 'Assignment updated',
        };
    }
}
