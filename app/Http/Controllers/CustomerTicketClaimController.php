<?php

namespace App\Http\Controllers;

use App\Actions\Tickets\ClaimGuestTicket;
use App\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CustomerTicketClaimController extends Controller
{
    public function store(Request $request, ClaimGuestTicket $claimGuestTicket): RedirectResponse
    {
        $customer = $request->user('customer');
        abort_unless($customer instanceof Customer, 403);

        $validated = $request->validate([
            'tracking_token' => ['required', 'string', 'max:100'],
        ]);

        $ticket = $claimGuestTicket->execute($customer, $validated['tracking_token']);
        abort_if($ticket === null, 403);

        return redirect()
            ->route('portal.tickets.show', $ticket)
            ->with('status', 'Ticket claimed to your account.');
    }
}
