<?php

namespace App\Http\Controllers;

use App\Actions\Tickets\ClaimGuestTicket;
use App\Models\Customer;
use App\Models\Ticket;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;

class GuestTicketTrackingController extends Controller
{
    public function show(string $trackingToken, ClaimGuestTicket $claimGuestTicket): View
    {
        // Customer-owned tickets are never reachable through public guest tracking.
        $ticket = Ticket::query()
            ->where('tracking_token', $trackingToken)
            ->whereNull('customer_id')
            ->firstOrFail();

        $messages = $ticket->messages()
            ->where('is_internal', false)
            ->with(['user', 'customer', 'attachments'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $customer = Auth::guard('customer')->user();

        return view('guest.track-show', [
            'ticket' => $ticket,
            'messages' => $messages,
            'canClaim' => $customer instanceof Customer && $claimGuestTicket->canClaim($customer, $ticket),
        ]);
    }
}
