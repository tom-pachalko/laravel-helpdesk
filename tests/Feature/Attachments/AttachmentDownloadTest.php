<?php

use App\Actions\Tickets\AddStaffMessage;
use App\Actions\Tickets\CreateCustomerTicket;
use App\Models\Company;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('serves public attachment downloads to the verified ticket owner with forced attachment and nosniff headers and blocks other or unverified customers and internal-note attachments', function () {
    Storage::fake('local');

    $owner = Customer::factory()->create();
    $stranger = Customer::factory()->create();
    $unverified = Customer::factory()->unverified()->create();
    $agent = User::factory()->agent()->create();

    $ticket = app(CreateCustomerTicket::class)->execute(
        customer: $owner,
        subject: 'Receipt copy',
        body: 'Here is my receipt.',
        attachments: [UploadedFile::fake()->createWithContent('receipt%2026.txt', 'Total: 99 EUR')],
    );
    $publicAttachment = $ticket->attachments()->sole();

    $internalMessage = app(AddStaffMessage::class)->execute(
        staff: $agent,
        ticket: $ticket,
        body: 'Internal audit dump.',
        isInternal: true,
        attachments: [UploadedFile::fake()->createWithContent('audit.log', 'secret internal log')],
    );
    $internalAttachment = $internalMessage->attachments()->sole();

    $this->get(route('portal.attachments.download', $publicAttachment))
        ->assertRedirect(route('login'));

    $this->actingAs($unverified, 'customer')
        ->get(route('portal.attachments.download', $publicAttachment))
        ->assertRedirect(route('verification.notice'));

    $this->actingAs($stranger, 'customer')
        ->get(route('portal.attachments.download', $publicAttachment))
        ->assertForbidden();

    $this->actingAs($owner, 'customer')
        ->get(route('portal.attachments.download', $internalAttachment))
        ->assertForbidden();

    $response = $this->actingAs($owner, 'customer')
        ->get(route('portal.attachments.download', $publicAttachment));

    $response->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    expect((string) $response->headers->get('Content-Disposition'))->toContain('attachment')
        ->and($response->streamedContent())->toBe('Total: 99 EUR');
});

it('serves public and internal attachments to authorized active staff, blocks other-company or inactive staff, and returns 404 when backing file is missing', function () {
    Storage::fake('local');

    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();

    $admin = User::factory()->admin()->create();
    $agentA = User::factory()->agent()->create();
    $agentA->companies()->attach($companyA);
    $agentB = User::factory()->agent()->create();
    $agentB->companies()->attach($companyB);
    $inactiveAdmin = User::factory()->admin()->inactive()->create();

    $customerA = Customer::factory()->create(['company_id' => $companyA->id]);
    $ticketA = app(CreateCustomerTicket::class)->execute($customerA, 'SSO logs', 'Body');
    $internalMsg = app(AddStaffMessage::class)->execute(
        staff: $agentA,
        ticket: $ticketA,
        body: 'Internal trace',
        isInternal: true,
        attachments: [UploadedFile::fake()->createWithContent('idp.log', 'saml assertion ok')],
    );
    $attachment = $internalMsg->attachments()->sole();

    $this->get(route('staff.attachments.download', $attachment))
        ->assertRedirect('/admin/login');

    $this->actingAs($inactiveAdmin, 'web')
        ->get(route('staff.attachments.download', $attachment))
        ->assertRedirect('/admin/login');

    $this->actingAs($agentB, 'web')
        ->get(route('staff.attachments.download', $attachment))
        ->assertForbidden();

    $this->actingAs($agentA, 'web')
        ->get(route('staff.attachments.download', $attachment))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    Storage::disk('local')->delete($attachment->path);

    $this->actingAs($admin, 'web')
        ->get(route('staff.attachments.download', $attachment))
        ->assertNotFound();
});
