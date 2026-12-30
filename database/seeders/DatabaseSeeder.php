<?php

namespace Database\Seeders;

use App\Actions\Tickets\AddCustomerReply;
use App\Actions\Tickets\AddStaffMessage;
use App\Actions\Tickets\AssignTicket;
use App\Actions\Tickets\CreateCustomerTicket;
use App\Actions\Tickets\CreateGuestTicket;
use App\Actions\Tickets\UpdateTicketPriority;
use App\Enums\Role;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Event;

class DatabaseSeeder extends Seeder
{
    public const string CLAIMABLE_GUEST_TRACKING_TOKEN = '11111111-1111-4111-8111-111111111111';

    private const string SENTINEL_SUBJECT = 'Cannot reset password in portal';

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $acme = Company::query()->firstOrCreate(['name' => 'Acme Support']);
        $globex = Company::query()->firstOrCreate(['name' => 'Globex Industries']);

        $admin = $this->seedStaffUser('Demo Admin', 'admin@example.com', Role::Admin);

        $acmeAgent = $this->seedStaffUser('Demo Agent', 'agent@example.com', Role::Agent);
        $acmeAgent->companies()->syncWithoutDetaching([$acme->id]);

        $globexAgent = $this->seedStaffUser('Globex Agent', 'agent.globex@example.com', Role::Agent);
        $globexAgent->companies()->syncWithoutDetaching([$globex->id]);

        $acmeCustomer = $this->seedVerifiedCustomer('Demo Customer', 'customer@example.com', $acme);
        $globexCustomer = $this->seedVerifiedCustomer('Globex Customer', 'customer.globex@example.com', $globex);

        if (Ticket::query()->where('subject', self::SENTINEL_SUBJECT)->exists()) {
            return;
        }

        Event::fakeFor(function () use ($admin, $acmeAgent, $globexAgent, $acmeCustomer, $globexCustomer): void {
            $this->seedAcmeActiveTicket($admin, $acmeAgent, $acmeCustomer);
            $this->seedAcmeResolvedTicket($admin, $acmeAgent, $acmeCustomer);
            $this->seedGlobexScopedTicket($admin, $globexAgent, $globexCustomer);
            $this->seedGuestTickets($acmeCustomer);
        });
    }

    private function seedStaffUser(string $name, string $email, Role $role): User
    {
        $user = User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => 'password',
                'role' => $role,
                'is_active' => true,
            ],
        );

        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        return $user;
    }

    private function seedVerifiedCustomer(string $name, string $email, Company $company): Customer
    {
        $customer = Customer::query()->firstOrCreate(
            ['email' => $email],
            [
                'company_id' => $company->id,
                'name' => $name,
                'password' => 'password',
            ],
        );

        if (! $customer->hasVerifiedEmail()) {
            $customer->markEmailAsVerified();
        }

        return $customer;
    }

    private function seedAcmeActiveTicket(User $admin, User $acmeAgent, Customer $acmeCustomer): void
    {
        $ticket = app(CreateCustomerTicket::class)->execute(
            customer: $acmeCustomer,
            subject: self::SENTINEL_SUBJECT,
            body: 'I requested a password reset link twice, but the token says invalid when I submit the new password.',
        );

        app(AssignTicket::class)->execute($ticket, $acmeAgent, $admin);
        app(UpdateTicketPriority::class)->execute($ticket->fresh(), TicketPriority::High, $acmeAgent);

        app(AddStaffMessage::class)->execute(
            staff: $acmeAgent,
            ticket: $ticket->fresh(),
            body: 'Checked Mailpit logs — customer clicked the older link after requesting a second reset token.',
            isInternal: true,
        );

        app(AddStaffMessage::class)->execute(
            staff: $acmeAgent,
            ticket: $ticket->fresh(),
            body: 'Please use the most recent reset email — requesting a new link invalidates previous tokens. Let us know if that works.',
            isInternal: false,
            nextStatus: TicketStatus::InProgress,
        );
    }

    private function seedAcmeResolvedTicket(User $admin, User $acmeAgent, Customer $acmeCustomer): void
    {
        $ticket = app(CreateCustomerTicket::class)->execute(
            customer: $acmeCustomer,
            subject: 'Monthly invoice PDF layout',
            body: 'Could we include our EU VAT number in the billing header?',
        );

        app(AssignTicket::class)->execute($ticket, $acmeAgent, $admin);

        app(AddStaffMessage::class)->execute(
            staff: $acmeAgent,
            ticket: $ticket->fresh(),
            body: 'We updated your company billing profile with the VAT number.',
            isInternal: false,
            nextStatus: TicketStatus::InProgress,
        );

        app(AddCustomerReply::class)->execute(
            customer: $acmeCustomer,
            ticket: $ticket->fresh(),
            body: 'Confirmed — the latest invoice looks right. Thank you!',
        );

        app(AddStaffMessage::class)->execute(
            staff: $acmeAgent,
            ticket: $ticket->fresh(),
            body: 'Glad to help! Marking this request as resolved.',
            isInternal: false,
            nextStatus: TicketStatus::Resolved,
        );
    }

    private function seedGlobexScopedTicket(User $admin, User $globexAgent, Customer $globexCustomer): void
    {
        $ticket = app(CreateCustomerTicket::class)->execute(
            customer: $globexCustomer,
            subject: 'SSO SAML metadata rotation',
            body: 'We are rotating our IdP signing certificate next Monday.',
        );

        app(AssignTicket::class)->execute($ticket, $globexAgent, $admin);
    }

    private function seedGuestTickets(Customer $acmeCustomer): void
    {
        app(CreateGuestTicket::class)->execute(
            requesterName: 'Guest User',
            requesterEmail: 'guest@example.com',
            subject: 'Guest inquiry about enterprise SLA',
            body: 'Do enterprise plans include 24/7 weekend response times?',
        );

        $claimableTicket = app(CreateGuestTicket::class)->execute(
            requesterName: $acmeCustomer->name,
            requesterEmail: $acmeCustomer->email,
            subject: 'Pre-signup migration question',
            body: 'I submitted this before logging in — can I attach this thread to my portal account?',
        );

        if (Ticket::query()->where('tracking_token', self::CLAIMABLE_GUEST_TRACKING_TOKEN)->doesntExist()) {
            $claimableTicket->update([
                'tracking_token' => self::CLAIMABLE_GUEST_TRACKING_TOKEN,
            ]);
        }
    }
}
