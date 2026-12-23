<?php

namespace App\Livewire\Portal;

use App\Actions\Tickets\ClaimGuestTicket;
use App\Models\Customer;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Component;

class ClaimTicketForm extends Component
{
    public string $trackingToken = '';

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'trackingToken' => ['required', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function validationAttributes(): array
    {
        return [
            'trackingToken' => 'tracking code',
        ];
    }

    public function claim(ClaimGuestTicket $claimGuestTicket): void
    {
        $customer = Auth::guard('customer')->user();
        abort_unless($customer instanceof Customer, 403);

        $key = 'customer-ticket-claim:'.$customer->id;

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);

            $this->addError('trackingToken', "Too many claim attempts. Please try again in {$seconds} seconds.");

            return;
        }

        $this->trackingToken = trim($this->trackingToken);

        $this->validate();

        $ticket = $claimGuestTicket->execute($customer, $this->trackingToken);

        if ($ticket === null) {
            // Only failures count towards the limit; a successful claim never resets the counter.
            RateLimiter::hit($key, 60);

            $this->addError('trackingToken', 'No unclaimed guest ticket matching your account email was found for that tracking code.');

            return;
        }

        session()->flash('status', 'Ticket claimed to your account.');

        $this->redirect(route('portal.tickets.show', $ticket));
    }

    public function render(): View
    {
        return view('livewire.portal.claim-ticket-form');
    }
}
