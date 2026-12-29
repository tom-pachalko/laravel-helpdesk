<?php

namespace App\Support;

use App\Models\Ticket;
use Illuminate\Support\Facades\URL;

class TicketNotificationLink
{
    public function __construct(
        public readonly string $url,
        public readonly string $label,
        public readonly ?string $trackingCode,
    ) {}

    public static function forRequester(Ticket $ticket): self
    {
        if ($ticket->customer_id !== null) {
            return new self(
                url: route('portal.tickets.show', $ticket),
                label: 'View Ticket in Customer Portal',
                trackingCode: null,
            );
        }

        if ($ticket->tracking_token !== null) {
            return new self(
                url: URL::signedRoute('tickets.track', ['trackingToken' => $ticket->tracking_token]),
                label: 'Track Ticket Status',
                trackingCode: $ticket->tracking_token,
            );
        }

        return new self(
            url: route('tickets.track.lookup'),
            label: 'Open Ticket Lookup',
            trackingCode: null,
        );
    }

    public static function forStaff(Ticket $ticket): string
    {
        return url("/admin/tickets/{$ticket->id}");
    }
}
