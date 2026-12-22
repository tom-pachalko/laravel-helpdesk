<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use Illuminate\Contracts\View\View;

class GuestTicketTrackingController extends Controller
{
    public function show(string $trackingToken): View
    {
        $ticket = Ticket::query()
            ->where('tracking_token', $trackingToken)
            ->firstOrFail();

        $messages = $ticket->messages()
            ->where('is_internal', false)
            ->with(['user', 'customer'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        return view('guest.track-show', [
            'ticket' => $ticket,
            'messages' => $messages,
        ]);
    }
}
