<?php

namespace App\Livewire\Guest;

use App\Models\Ticket;
use App\Support\EmailAddress;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Livewire\Component;

class TrackTicketLookupForm extends Component
{
    public string $requesterEmail = '';

    public string $trackingToken = '';

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'requesterEmail' => ['required', 'string', 'email', 'max:255'],
            'trackingToken' => ['required', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function validationAttributes(): array
    {
        return [
            'requesterEmail' => 'email',
            'trackingToken' => 'tracking code',
        ];
    }

    public function lookup(): void
    {
        if (RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            $seconds = RateLimiter::availableIn($this->throttleKey());

            $this->addError('trackingToken', "Too many lookup attempts. Please try again in {$seconds} seconds.");

            return;
        }

        $this->requesterEmail = EmailAddress::normalize($this->requesterEmail);
        $this->trackingToken = trim($this->trackingToken);

        $this->validate();

        $ticket = Ticket::query()
            ->where('tracking_token', $this->trackingToken)
            ->whereNull('customer_id')
            ->whereRaw('LOWER(requester_email) = ?', [$this->requesterEmail])
            ->first();

        if ($ticket === null) {
            RateLimiter::hit($this->throttleKey(), 60);

            $this->addError('trackingToken', 'No ticket found matching that email address and tracking code.');

            return;
        }

        $this->redirect(URL::signedRoute('tickets.track', ['trackingToken' => $ticket->tracking_token]));
    }

    public function render(): View
    {
        return view('livewire.guest.track-ticket-lookup-form');
    }

    private function throttleKey(): string
    {
        return 'guest-ticket-lookup:'.request()->ip();
    }
}
