<?php

use App\Actions\Tickets\ClaimGuestTicket;
use App\Actions\Tickets\CreateGuestTicket;
use App\Enums\TicketStatus;
use App\Mail\TicketCreatedMail;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Mail;

it('seeds idempotent multi-company demo data with ticket_events, company isolation, claimable guest token, and zero queued mail', function () {
    Mail::fake();

    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    Mail::assertNothingQueued();

    $admin = User::query()->where('email', 'admin@example.com')->sole();
    $acmeAgent = User::query()->where('email', 'agent@example.com')->sole();
    $globexAgent = User::query()->where('email', 'agent.globex@example.com')->sole();
    $acmeCustomer = Customer::query()->where('email', 'customer@example.com')->sole();
    $globexCustomer = Customer::query()->where('email', 'customer.globex@example.com')->sole();

    expect(Company::query()->count())->toBe(2)
        ->and(User::query()->count())->toBe(3)
        ->and(Customer::query()->count())->toBe(2)
        ->and(Ticket::query()->count())->toBe(5)
        ->and(Message::query()->where('is_internal', true)->count())->toBe(1)
        ->and(Ticket::query()->where('status', TicketStatus::Resolved)->count())->toBe(1)
        ->and(TicketEvent::query()->count())->toBeGreaterThanOrEqual(12)
        ->and(Ticket::query()->visibleTo($admin)->count())->toBe(5)
        ->and(Ticket::query()->visibleTo($acmeAgent)->count())->toBe(4)
        ->and(Ticket::query()->visibleTo($globexAgent)->count())->toBe(3)
        ->and($globexCustomer->company_id)->not->toBe($acmeCustomer->company_id);

    // Claimable guest ticket works immediately with documented token
    $claimed = app(ClaimGuestTicket::class)->execute($acmeCustomer, DatabaseSeeder::CLAIMABLE_GUEST_TRACKING_TOKEN);
    expect($claimed)->not->toBeNull()
        ->and($claimed?->customer_id)->toBe($acmeCustomer->id)
        ->and($claimed?->tracking_token)->toBeNull();

    // Real Event dispatcher was restored after Event::fakeFor
    app(CreateGuestTicket::class)->execute('Post Seed Guest', 'postseed@example.com', 'Dispatcher check', 'Body');
    Mail::assertQueued(TicketCreatedMail::class, 1);
});
