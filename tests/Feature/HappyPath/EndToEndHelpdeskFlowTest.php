<?php

use App\Enums\TicketStatus;
use App\Filament\Resources\Tickets\Pages\ViewTicket;
use App\Livewire\Guest\SubmitTicketForm;
use App\Livewire\Portal\ClaimTicketForm;
use App\Livewire\Portal\TicketThread;
use App\Mail\CustomerRepliedToTicketMail;
use App\Mail\StaffRepliedToTicketMail;
use App\Mail\TicketCreatedMail;
use App\Mail\TicketStatusChangedMail;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('completes the full guest -> staff -> customer claim -> private attachment -> resolution happy path', function () {
    Storage::fake('local');
    Mail::fake();

    $company = Company::factory()->create(['name' => 'Acme Support']);
    $agent = User::factory()->agent()->create(['name' => 'Anna Agent', 'email' => 'anna.agent@example.com']);
    $agent->companies()->attach($company);

    $customer = Customer::factory()->create([
        'company_id' => $company->id,
        'name' => 'Clara Customer',
        'email' => 'clara@example.com',
    ]);

    // 1. Guest submits ticket on /
    Livewire::test(SubmitTicketForm::class)
        ->set('requesterName', 'Clara Before Login')
        ->set('requesterEmail', 'CLARA@example.com')
        ->set('subject', 'Webhook signature mismatch')
        ->set('body', 'Getting 401 on incoming webhook verification.')
        ->call('submit')
        ->assertHasNoErrors();

    $ticket = Ticket::query()->sole();
    $guestToken = (string) $ticket->tracking_token;
    $signedGuestUrl = URL::signedRoute('tickets.track', ['trackingToken' => $guestToken]);

    Mail::assertQueued(TicketCreatedMail::class, 1);

    get($signedGuestUrl)
        ->assertOk()
        ->assertSee('Webhook signature mismatch');

    // 2. Staff agent assigns to self, adds internal note, and posts public reply transitioning Open -> InProgress
    actingAs($agent, 'web');

    Livewire::test(ViewTicket::class, ['record' => $ticket->getRouteKey()])
        ->callAction('assignToMe')
        ->fillForm([
            'mode' => 'internal',
            'body' => 'INTERNAL_TRIAGE_SECRET: check HMAC header rotation.',
            'attachments' => [],
        ])
        ->call('submitMessage')
        ->fillForm([
            'mode' => 'public',
            'body' => 'Please share a sample PDF export of your webhook headers.',
            'nextStatus' => TicketStatus::InProgress->value,
            'attachments' => [],
        ])
        ->call('submitMessage');

    // No self-assign email, no internal-note email, no duplicate status email — only 1 StaffRepliedToTicketMail
    Mail::assertQueuedCount(2);
    Mail::assertQueued(StaffRepliedToTicketMail::class, 1);

    // Guest tracking shows public reply but never internal note
    auth()->forgetGuards();
    get($signedGuestUrl)
        ->assertOk()
        ->assertSee('Please share a sample PDF export')
        ->assertDontSee('INTERNAL_TRIAGE_SECRET');

    // 3. Verified customer logs in, claims ticket (invalidating guest link), and replies with private PDF attachment
    actingAs($customer, 'customer');

    Livewire::test(ClaimTicketForm::class)
        ->set('trackingToken', $guestToken)
        ->call('claim')
        ->assertRedirect(route('portal.tickets.show', $ticket));

    // Old signed guest URL now returns 404
    get($signedGuestUrl)->assertNotFound();

    Livewire::test(TicketThread::class, ['ticket' => $ticket->fresh()])
        ->assertSee('Please share a sample PDF export')
        ->assertDontSee('INTERNAL_TRIAGE_SECRET')
        ->set('body', 'Attached the failing webhook headers report.')
        ->set('attachments', [
            UploadedFile::fake()->create('headers-report.pdf', 64, 'application/pdf'),
        ])
        ->call('submitReply')
        ->assertHasNoErrors();

    Mail::assertQueued(CustomerRepliedToTicketMail::class, function (CustomerRepliedToTicketMail $mail): bool {
        return $mail->hasTo('anna.agent@example.com');
    });

    $attachment = $ticket->attachments()->sole();
    get(route('portal.attachments.download', $attachment))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    // 4. Assigned agent downloads attachment, resolves ticket, and sees full Activity timeline
    auth()->forgetGuards();
    actingAs($agent, 'web');

    get(route('staff.attachments.download', $attachment))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    Livewire::test(ViewTicket::class, ['record' => $ticket->getRouteKey()])
        ->callAction('changeStatus', ['status' => TicketStatus::Resolved->value])
        ->assertSeeInOrder([
            'Ticket created',
            'Assigned to Anna Agent',
            'Internal note added',
            'Public reply posted',
            'Status changed from Open to In Progress',
            'Ticket claimed by customer account',
            'Customer reply posted (1 attachment)',
            'Status changed from In Progress to Resolved',
        ]);

    Mail::assertQueued(TicketStatusChangedMail::class, 1);
    expect($ticket->fresh()->status)->toBe(TicketStatus::Resolved);
});
