<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Ticket;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CustomerPortalController extends Controller
{
    public function index(): View
    {
        return view('portal.index');
    }

    public function create(Request $request): View
    {
        $customer = $request->user('customer');
        abort_unless($customer instanceof Customer, 403);

        Gate::forUser($customer)->authorize('create', Ticket::class);

        return view('portal.create');
    }

    public function show(Request $request, Ticket $ticket): View
    {
        $customer = $request->user('customer');
        abort_unless($customer instanceof Customer, 403);

        Gate::forUser($customer)->authorize('view', $ticket);

        return view('portal.show', ['ticket' => $ticket]);
    }
}
