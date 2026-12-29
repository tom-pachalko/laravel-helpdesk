<?php

use App\Actions\Tickets\AddCustomerReply;
use App\Actions\Tickets\AddStaffMessage;
use App\Actions\Tickets\AssignTicket;
use App\Actions\Tickets\ClaimGuestTicket;
use App\Actions\Tickets\CreateCustomerTicket;
use App\Actions\Tickets\CreateGuestTicket;
use App\Actions\Tickets\TransitionTicketStatus;
use App\Enums\TicketStatus;
use App\Mail\CustomerRepliedToTicketMail;
use App\Mail\StaffRepliedToTicketMail;
use App\Mail\TicketAssignedMail;
use App\Mail\TicketCreatedMail;
use App\Mail\TicketStatusChangedMail;
use App\Models\Company;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

it('queues TicketCreatedMail for guest (with signed link, tracking code, and claim-expiry note) and customer (with portal link), adapting safely if claimed before render', function () {
    Mail::fake();

    $guestTicket = app(CreateGuestTicket::class)->execute(
        requesterName: 'Greg Guest',
        requesterEmail: 'greg@example.com',
        subject: 'Invoice PDF broken',
        body: 'Cannot open April PDF.',
    );

    $customer = Customer::factory()->create(['email' => 'claire@example.com']);
    $customerTicket = app(CreateCustomerTicket::class)->execute(
        customer: $customer,
        subject: 'SSO question',
        body: 'Need SAML metadata.',
    );

    Mail::assertQueuedCount(2);

    Mail::assertQueued(TicketCreatedMail::class, function (TicketCreatedMail $mail) use ($guestTicket): bool {
        if (! $mail->hasTo('greg@example.com') || $mail->ticket->id !== $guestTicket->id) {
            return false;
        }

        $html = unserialize(serialize($mail))->render();

        return str_contains($html, '/tickets/track/'.$guestTicket->tracking_token)
            && str_contains($html, 'signature=')
            && str_contains($html, (string) $guestTicket->tracking_token)
            && str_contains($html, 'Once claimed into a customer account, this guest tracking link expires')
            && str_contains($html, route('portal.home'));
    });

    Mail::assertQueued(TicketCreatedMail::class, function (TicketCreatedMail $mail) use ($customerTicket): bool {
        if (! $mail->hasTo('claire@example.com') || $mail->ticket->id !== $customerTicket->id) {
            return false;
        }

        $html = unserialize(serialize($mail))->render();

        return str_contains($html, route('portal.tickets.show', $customerTicket))
            && ! str_contains($html, 'Once claimed into a customer account');
    });

    // Claim guest ticket before worker renders an already-serialized guest TicketCreatedMail
    $serializedBeforeClaim = serialize(new TicketCreatedMail($guestTicket));
    $gregCustomer = Customer::factory()->create(['email' => 'greg@example.com']);
    app(ClaimGuestTicket::class)->execute($gregCustomer, (string) $guestTicket->tracking_token);

    $renderedAfterClaim = unserialize($serializedBeforeClaim)->render();
    expect($renderedAfterClaim)->toContain(route('portal.tickets.show', $guestTicket))
        ->and($renderedAfterClaim)->not->toContain('/tickets/track/');
});

it('queues a single StaffRepliedToTicketMail when a public staff reply transitions status to Resolved, and queues zero mail for internal notes', function () {
    Storage::fake('local');
    Mail::fake();

    $customer = Customer::factory()->create(['email' => 'buyer@example.com']);
    $agent = User::factory()->agent()->create(['name' => 'Support Sam']);
    $ticket = app(CreateCustomerTicket::class)->execute($customer, 'Order delay', 'Where is my package?');
    app(TransitionTicketStatus::class)->execute($ticket, TicketStatus::InProgress, $agent);

    Mail::fake(); // reset after setup

    // Internal note -> zero mail
    app(AddStaffMessage::class)->execute(
        staff: $agent,
        ticket: $ticket->fresh(),
        body: 'CONFIDENTIAL_INTERNAL_NOTE_TEXT',
        isInternal: true,
    );
    Mail::assertNothingQueued();

    // Public reply transitioning InProgress -> Resolved -> exactly ONE mail (StaffRepliedToTicketMail, not TicketStatusChangedMail)
    app(AddStaffMessage::class)->execute(
        staff: $agent,
        ticket: $ticket->fresh(),
        body: 'Your package has been delivered.',
        isInternal: false,
        nextStatus: TicketStatus::Resolved,
        attachments: [UploadedFile::fake()->createWithContent('pod.txt', 'Delivered 10:00')],
    );

    Mail::assertQueuedCount(1);
    Mail::assertNotQueued(TicketStatusChangedMail::class);
    Mail::assertQueued(StaffRepliedToTicketMail::class, function (StaffRepliedToTicketMail $mail): bool {
        $html = unserialize(serialize($mail))->render();

        return $mail->hasTo('buyer@example.com')
            && str_contains($html, 'Support Sam')
            && str_contains($html, 'Your package has been delivered.')
            && str_contains($html, 'Resolved')
            && str_contains($html, '1 attachment')
            && ! str_contains($html, 'CONFIDENTIAL_INTERNAL_NOTE_TEXT');
    });
});

it('queues TicketStatusChangedMail only on standalone transitions to Resolved or Closed', function () {
    $customer = Customer::factory()->create(['email' => 'status@example.com']);
    $admin = User::factory()->admin()->create();
    $ticket = app(CreateCustomerTicket::class)->execute($customer, 'Check transitions', 'Body');

    Mail::fake();

    app(TransitionTicketStatus::class)->execute($ticket->fresh(), TicketStatus::InProgress, $admin);
    app(TransitionTicketStatus::class)->execute($ticket->fresh(), TicketStatus::WaitingCustomer, $admin);
    Mail::assertNothingQueued();

    app(TransitionTicketStatus::class)->execute($ticket->fresh(), TicketStatus::Resolved, $admin);
    Mail::assertQueuedCount(1);
    Mail::assertQueued(TicketStatusChangedMail::class, function (TicketStatusChangedMail $mail): bool {
        $html = unserialize(serialize($mail))->render();

        return $mail->hasTo('status@example.com')
            && str_contains($html, 'Resolved');
    });

    app(TransitionTicketStatus::class)->execute($ticket->fresh(), TicketStatus::Closed, $admin);
    Mail::assertQueuedCount(2);

    // Reopening Closed -> Open does not queue status email
    app(TransitionTicketStatus::class)->execute($ticket->fresh(), TicketStatus::Open, $admin);
    Mail::assertQueuedCount(2);
});

it('enforces staff notification rules for TicketAssignedMail and CustomerRepliedToTicketMail (skipping self-assign, unassign, inactive, and unauthorized agents)', function () {
    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();
    $admin = User::factory()->admin()->create(['name' => 'Admin Boss', 'email' => 'admin@example.com']);
    $agentA = User::factory()->agent()->create(['name' => 'Agent A', 'email' => 'agenta@example.com']);
    $agentA->companies()->attach($companyA);

    $customer = Customer::factory()->create(['company_id' => $companyA->id, 'name' => 'Carl Client']);
    $ticket = app(CreateCustomerTicket::class)->execute($customer, 'API 500', 'Getting 500 on /v1');

    Mail::fake();

    // Unassigned ticket customer reply -> zero mail
    app(AddCustomerReply::class)->execute($customer, $ticket->fresh(), 'Any update?');
    Mail::assertNothingQueued();

    // Self-assign -> zero mail
    app(AssignTicket::class)->execute($ticket->fresh(), $agentA, $agentA);
    Mail::assertNothingQueued();

    // Unassign -> zero mail
    app(AssignTicket::class)->execute($ticket->fresh(), null, $admin);
    Mail::assertNothingQueued();

    // Admin assigns Agent A -> 1 TicketAssignedMail to Agent A
    app(AssignTicket::class)->execute($ticket->fresh(), $agentA, $admin);
    Mail::assertQueuedCount(1);
    Mail::assertQueued(TicketAssignedMail::class, function (TicketAssignedMail $mail) use ($ticket): bool {
        $html = unserialize(serialize($mail))->render();

        return $mail->hasTo('agenta@example.com')
            && str_contains($html, '/admin/tickets/'.$ticket->id)
            && str_contains($html, 'Admin Boss');
    });

    // Customer reply while assigned to active Agent A -> 1 CustomerRepliedToTicketMail
    app(AddCustomerReply::class)->execute($customer, $ticket->fresh(), 'Here is request ID 123.');
    Mail::assertQueuedCount(2);
    Mail::assertQueued(CustomerRepliedToTicketMail::class, function (CustomerRepliedToTicketMail $mail) use ($ticket): bool {
        $html = unserialize(serialize($mail))->render();

        return $mail->hasTo('agenta@example.com')
            && str_contains($html, 'Carl Client')
            && str_contains($html, 'Here is request ID 123.')
            && str_contains($html, '/admin/tickets/'.$ticket->id);
    });

    // Deactivated assignee -> zero mail on customer reply
    $agentA->update(['is_active' => false]);
    app(AddCustomerReply::class)->execute($customer, $ticket->fresh(), 'Ping while agent inactive.');
    Mail::assertQueuedCount(2);

    // Reactivate agent but strip company access (simulate stale assignee_id) -> zero mail due to TicketPolicy::view guard
    $agentA->update(['is_active' => true]);
    $agentA->companies()->sync([$companyB->id]);
    app(AddCustomerReply::class)->execute($customer, $ticket->fresh(), 'Ping after company mismatch.');
    Mail::assertQueuedCount(2);
});

it('dispatches zero queued emails when an outer database transaction rolls back', function () {
    Mail::fake();

    expect(function (): void {
        DB::transaction(function (): void {
            app(CreateGuestTicket::class)->execute(
                requesterName: 'Rollback User',
                requesterEmail: 'rollback@example.com',
                subject: 'Should never send',
                body: 'Transaction fails after action.',
            );

            throw new RuntimeException('Simulated outer transaction failure');
        });
    })->toThrow(RuntimeException::class);

    Mail::assertNothingQueued();
});
