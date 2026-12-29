<?php

namespace App\Livewire\Portal;

use App\Actions\Tickets\AddCustomerReply;
use App\Models\Customer;
use App\Models\Ticket;
use App\Support\AttachmentUploadRules;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class TicketThread extends Component
{
    use WithFileUploads;

    #[Locked]
    public Ticket $ticket;

    public string $body = '';

    /**
     * @var array<int, UploadedFile>
     */
    public array $attachments = [];

    public function mount(Ticket $ticket): void
    {
        $this->ticket = $ticket;
        $this->authorizeFor('view');
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:5000'],
            'attachments' => AttachmentUploadRules::arrayRules(),
            'attachments.*' => AttachmentUploadRules::fileRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function validationAttributes(): array
    {
        return [
            'body' => 'reply',
            'attachments.*' => 'attachment',
        ];
    }

    public function submitReply(AddCustomerReply $addCustomerReply): void
    {
        $customer = $this->authorizeFor('reply');
        $key = 'customer-ticket-reply:'.$customer->id;

        if (RateLimiter::tooManyAttempts($key, 10)) {
            $seconds = RateLimiter::availableIn($key);

            $this->addError('body', "Too many replies. Please try again in {$seconds} seconds.");

            return;
        }

        $this->body = trim($this->body);

        /** @var array{body: string} $validated */
        $validated = $this->validate();

        RateLimiter::hit($key, 60);

        $addCustomerReply->execute(
            $customer,
            $this->ticket,
            $validated['body'],
            array_values($this->attachments),
        );

        $this->body = '';
        $this->attachments = [];
        $this->ticket->refresh();
    }

    public function render(): View
    {
        $this->authorizeFor('view');

        $messages = $this->ticket->messages()
            ->where('is_internal', false)
            ->with(['user', 'customer', 'attachments'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        return view('livewire.portal.ticket-thread', ['messages' => $messages]);
    }

    private function authorizeFor(string $ability): Customer
    {
        $customer = Auth::guard('customer')->user();
        abort_unless($customer instanceof Customer, 403);

        Gate::forUser($customer)->authorize($ability, $this->ticket);

        return $customer;
    }
}
