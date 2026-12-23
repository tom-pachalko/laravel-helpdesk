<?php

namespace App\Livewire\Portal;

use App\Actions\Tickets\CreateCustomerTicket;
use App\Models\Customer;
use App\Models\Ticket;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Component;

class CreateTicketForm extends Component
{
    public string $subject = '';

    public string $body = '';

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:5000'],
        ];
    }

    public function submit(CreateCustomerTicket $createCustomerTicket): void
    {
        $customer = Auth::guard('customer')->user();
        abort_unless($customer instanceof Customer, 403);

        Gate::forUser($customer)->authorize('create', Ticket::class);

        $key = 'customer-ticket-create:'.$customer->id;

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);

            $this->addError('subject', "Too many ticket submissions. Please try again in {$seconds} seconds.");

            return;
        }

        $this->subject = trim($this->subject);
        $this->body = trim($this->body);

        /** @var array{subject: string, body: string} $validated */
        $validated = $this->validate();

        RateLimiter::hit($key, 60);

        $ticket = $createCustomerTicket->execute($customer, $validated['subject'], $validated['body']);

        session()->flash('status', 'Your ticket has been created.');

        $this->redirect(route('portal.tickets.show', $ticket));
    }

    public function render(): View
    {
        return view('livewire.portal.create-ticket-form');
    }
}
