<?php

namespace App\Livewire\Portal;

use App\Models\Customer;
use App\Models\Ticket;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

class CustomerTicketsList extends Component
{
    use WithPagination;

    private const FILTERS = ['all', 'open', 'closed'];

    public string $statusFilter = 'all';

    public function setStatusFilter(string $filter): void
    {
        $this->statusFilter = in_array($filter, self::FILTERS, true) ? $filter : 'all';
        $this->resetPage();
    }

    public function render(): View
    {
        $customer = Auth::guard('customer')->user();
        abort_unless($customer instanceof Customer, 403);

        Gate::forUser($customer)->authorize('viewAny', Ticket::class);

        $query = Ticket::query()->where('customer_id', $customer->id);

        if ($this->statusFilter === 'open') {
            $query->open();
        } elseif ($this->statusFilter === 'closed') {
            $query->closed();
        }

        return view('livewire.portal.customer-tickets-list', [
            'tickets' => $query->orderByDesc('updated_at')->orderByDesc('id')->paginate(10),
        ]);
    }
}
