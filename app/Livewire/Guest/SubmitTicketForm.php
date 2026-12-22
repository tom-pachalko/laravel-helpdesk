<?php

namespace App\Livewire\Guest;

use App\Actions\Tickets\CreateGuestTicket;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Livewire\Component;

class SubmitTicketForm extends Component
{
    public string $requesterName = '';

    public string $requesterEmail = '';

    public string $subject = '';

    public string $body = '';

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'requesterName' => ['required', 'string', 'max:255'],
            'requesterEmail' => ['required', 'string', 'email', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function validationAttributes(): array
    {
        return [
            'requesterName' => 'name',
            'requesterEmail' => 'email',
        ];
    }

    public function submit(CreateGuestTicket $createGuestTicket): void
    {
        if (RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            $seconds = RateLimiter::availableIn($this->throttleKey());

            $this->addError('requesterEmail', trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => (int) ceil($seconds / 60),
            ]));

            return;
        }

        /** @var array{requesterName: string, requesterEmail: string, subject: string, body: string} $validated */
        $validated = $this->validate();

        RateLimiter::hit($this->throttleKey(), 60);

        $ticket = $createGuestTicket->execute(
            requesterName: $validated['requesterName'],
            requesterEmail: $validated['requesterEmail'],
            subject: $validated['subject'],
            body: $validated['body'],
        );

        session()->flash('created_tracking_token', $ticket->tracking_token);

        $this->redirect(URL::signedRoute('tickets.track', ['trackingToken' => $ticket->tracking_token]));
    }

    public function render(): View
    {
        return view('livewire.guest.submit-ticket-form');
    }

    private function throttleKey(): string
    {
        return 'guest-ticket-submit:'.request()->ip();
    }
}
