<?php

use App\Actions\Tickets\AddStaffMessage;
use App\Livewire\Portal\CreateTicketForm;
use App\Livewire\Portal\TicketThread;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

it('uploads attachments when creating a ticket and replying in /portal, hides internal-note attachments, and rejects disallowed file types', function () {
    Storage::fake('local');

    $customer = Customer::factory()->create();
    $agent = User::factory()->agent()->create();
    $tinyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');

    Livewire::actingAs($customer, 'customer')
        ->test(CreateTicketForm::class)
        ->set('subject', 'Broken export')
        ->set('body', 'See attached file.')
        ->set('attachments', [UploadedFile::fake()->createWithContent('exploit.html', '<script>alert(1)</script>')])
        ->call('submit')
        ->assertHasErrors(['attachments.0']);

    Livewire::actingAs($customer, 'customer')
        ->test(CreateTicketForm::class)
        ->set('subject', 'Broken export')
        ->set('body', 'See attached screenshot.')
        ->set('attachments', [UploadedFile::fake()->createWithContent('error-dialog.png', $tinyPng)])
        ->call('submit')
        ->assertHasNoErrors();

    $ticket = Ticket::query()->sole();
    $initialAttachment = $ticket->attachments()->sole();

    app(AddStaffMessage::class)->execute(
        staff: $agent,
        ticket: $ticket,
        body: 'Private diagnosis',
        isInternal: true,
        attachments: [UploadedFile::fake()->createWithContent('internal-secret.log', 'secret')],
    );

    Livewire::actingAs($customer, 'customer')
        ->test(TicketThread::class, ['ticket' => $ticket])
        ->assertSee('error-dialog.png')
        ->assertSee(route('portal.attachments.download', $initialAttachment), false)
        ->assertDontSee('internal-secret.log')
        ->set('body', 'Attaching follow-up log.')
        ->set('attachments', [UploadedFile::fake()->createWithContent('client.log', 'client log output')])
        ->call('submitReply')
        ->assertHasNoErrors()
        ->assertSet('attachments', [])
        ->assertSee('client.log');

    expect($ticket->attachments()->count())->toBe(3);
});

it('displays public attachment filenames without any download link on guest tracking while hiding internal notes', function () {
    Storage::fake('local');

    $agent = User::factory()->agent()->create();
    $guestTicket = Ticket::factory()->create(['customer_id' => null]);

    $publicReply = app(AddStaffMessage::class)->execute(
        staff: $agent,
        ticket: $guestTicket,
        body: 'Please follow the attached guide.',
        isInternal: false,
        attachments: [UploadedFile::fake()->create('vpn-guide.pdf', 80, 'application/pdf')],
    );
    $publicAttachment = $publicReply->attachments()->sole();

    app(AddStaffMessage::class)->execute(
        staff: $agent,
        ticket: $guestTicket,
        body: 'Internal capture.',
        isInternal: true,
        attachments: [UploadedFile::fake()->createWithContent('private-capture.log', 'internal')],
    );

    $signedUrl = URL::signedRoute('tickets.track', ['trackingToken' => $guestTicket->tracking_token]);

    $this->get($signedUrl)
        ->assertOk()
        ->assertSee('vpn-guide.pdf')
        ->assertSee('claim this ticket to download')
        ->assertDontSee('private-capture.log')
        ->assertDontSee(route('portal.attachments.download', $publicAttachment), false)
        ->assertDontSee(route('staff.attachments.download', $publicAttachment), false);

    // Anonymous guest home page still has no file input
    $this->get('/')->assertOk()->assertDontSee('type="file"', false);
});
