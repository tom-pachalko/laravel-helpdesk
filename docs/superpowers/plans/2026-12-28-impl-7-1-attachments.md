# Impl 7.1 — Private Attachments Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Deliver authenticated private-disk file attachments (`storage/app/private`) for customer portal ticket creation/replies and staff Filament replies/internal notes — with shared validation rules, UUID disk paths, rollback-safe persistence, `AttachmentPolicy`-gated download routes, and read-only filename indicators on guest tracking — across slices 7.1a–7.1d.

**Architecture:** Centralize limits (`max 5 files`, `max 10 MB`, `extensions:` + `mimes:` whitelist) in `App\Support\AttachmentUploadRules` and persistence in `App\Actions\Attachments\StoreMessageAttachments` (invoked as the final step inside `CreateCustomerTicket`, `AddCustomerReply`, and `AddStaffMessage` transactions). Serve files strictly as `Content-Disposition: attachment` (`X-Content-Type-Options: nosniff`) through `AttachmentDownloadController` behind explicit customer (`['auth:customer', 'verified']`) and staff (`PanelMiddleware::auth()`) routes gated by `AttachmentPolicy::download`, with zero anonymous guest uploads or bearer download links (Variant B1).

**Tech Stack:** Laravel 13 (`^13.17`), PHP 8.5-fpm (Docker Compose), Livewire 4 (`^4.4`), Filament v5 (`^5.0`), Pest 5 (`Storage::fake('local')`), Laravel Pint, Larastan (level 5), PHPMD (`make qa`, `make test`).

**Spec:** [`docs/superpowers/specs/2026-12-28-impl-7-1-attachments-design.md`](../specs/2026-12-28-impl-7-1-attachments-design.md)

## Global Constraints

- Framework & runtime: Laravel 13 (`^13.17`), Livewire 4 (`^4.4`), and Filament v5 (`^5.0`) on PHP 8.5-fpm via Makefile wrappers (`make test`, `make qa`, `make artisan cmd="..."`).
- Agent does **not** run git commands (`init`, `add`, `commit`, `push`, etc.); user owns all version control.
- Pause after each slice/task, summarize changes and verification output, and wait for explicit user OK before starting the next slice.
- Variant B1 scope: **no** file uploads on anonymous guest form (`/`) and **no** unauthenticated/signed guest download links on `/tickets/track/{trackingToken}` (guest thread shows public-message attachment filenames & sizes only, with a login/claim prompt).
- Storage & limits: disk `'local'` (`storage/app/private`), UUID storage paths (`tickets/{ticket_id}/{message_id}/{uuid}.{ext}`), max **5** files per message, max **10 MB (`10240` KB)** per file, whitelisted extensions/MIME: `jpg, jpeg, png, webp, gif, pdf, txt, log, csv, zip`.
- Tests must always call `Storage::fake('local')` so real disk directories are never polluted.
- Eager-load `['user', 'customer', 'attachments']` on message queries in `GuestTicketTrackingController`, `Portal\TicketThread`, and `Filament\ViewTicket` so `Model::preventLazyLoading()` never throws.
- Keep all classes compliant with `make qa` (Pint, PHPStan level 5, PHPMD including `CouplingBetweenObjects` ≤ 13 and `CamelCasePropertyName`) without silencing rules.
- Repo surface (code, routes, UI copy, comments, docs) is English.

## Review Focus

1. **Path traversal, `%` disposition characters, and extension/MIME spoofing:** Client filenames like `../../secret%20file.txt` must store under a UUID path on disk `'local'`, sanitize `original_name` and `Content-Disposition` without `500 InvalidArgumentException`, and active/spoofed files (`.php`, `.html`, `.svg`, or binary disguised as `.pdf`/`.jpg`) must be rejected by `extensions:` + `mimes:` validation (pinned in Task 1, Task 2, Task 3, and Task 4).
2. **Zero orphaned disk files on failed transactions:** When an action fails (e.g. illegal status transition in `AddStaffMessage` or storage failure mid-batch), no `Attachment` rows or files remain on `Storage::disk('local')` (pinned in Task 1).
3. **Cross-customer, cross-company, unverified/inactive, and internal-note isolation:** Customer A gets `403` on Customer B's attachment and on an `is_internal = true` attachment of Customer A's own ticket; unverified Customer redirects to `/verify-email`; Agent A gets `403` on Company B's attachment; inactive staff redirects to `/admin/login`; and `/tickets/track/{trackingToken}` renders zero download URLs (pinned in Task 2 and Task 3).
4. **Forced attachment disposition & missing-file `404`:** Valid downloads return `Content-Disposition: attachment` and `X-Content-Type-Options: nosniff` (never `inline`), and return `404` rather than `500` when the underlying file is missing on disk (pinned in Task 2).
5. **`Model::preventLazyLoading()` & PHPMD `CouplingBetweenObjects` (≤ 13) across all thread views:** Rendering guest, portal, and Filament threads with message attachments triggers zero lazy-loading violations, and `ViewTicket` stays within PHPMD's 13-dependency ceiling by passing raw attachment arrays directly to `AddStaffMessage` / `StoreMessageAttachments` without extra imports (pinned in Tasks 3–4).

## File Map

| Path | Responsibility |
|------|----------------|
| `docker/php/conf.d/50-uploads.ini` | PHP-FPM upload limits (`upload_max_filesize = 16M`, `post_max_size = 32M`, `max_file_uploads = 10`) |
| `app/Support/AttachmentUploadRules.php` | Constants (`DISK`, `MAX_FILES`, `MAX_FILE_SIZE_KB`, `ALLOWED_EXTENSIONS`, `ACCEPTED_MIME_TYPES`), `arrayRules()`, `fileRules()`, `formatBytes()` |
| `app/Actions/Attachments/StoreMessageAttachments.php` | Store `UploadedFile` items on `'local'` disk under UUID paths, sanitize `original_name`, insert `Attachment` rows, clean up stored files on failure |
| `app/Policies/AttachmentPolicy.php` | Add `message.ticket_id === attachment.ticket_id` integrity guard alongside existing `TicketPolicy` & `is_internal` checks |
| `app/Actions/Tickets/{CreateCustomerTicket,AddCustomerReply,AddStaffMessage}.php` | Accept optional `array $attachments = []` and invoke `StoreMessageAttachments` as the final transactional step |
| `app/Http/Controllers/AttachmentDownloadController.php` | `customer()` and `staff()` download endpoints enforcing `AttachmentPolicy::download`, `404` on missing file, `attachment` disposition + `nosniff` |
| `routes/customer_portal.php`, `routes/web.php` | Register `portal.attachments.download` (`/portal/attachments/{attachment}`) and `staff.attachments.download` (`/admin/attachments/{attachment}/download`) |
| `app/Livewire/Portal/{CreateTicketForm,TicketThread}.php` + Blade views | `WithFileUploads`, attachment validation, eager-load `attachments`, render portal download links |
| `app/Http/Controllers/GuestTicketTrackingController.php` + `resources/views/guest/track-show.blade.php` | Eager-load `attachments` on public messages and show non-clickable filenames + sizes with login/claim prompt |
| `app/Filament/Resources/Tickets/{Schemas/TicketReplyForm,Pages/ViewTicket}.php` + `view-ticket.blade.php` | Filament `FileUpload` (`storeFiles(false)`), attachment persistence on public replies & internal notes, and staff download links |
| `docs/plans/helpdesk.md` | Sync § B.7 (`7.1` attachments + `7.2` `ticket_events` & queued mail) |

---

### Task 1: Slice 7.1a — PHP upload config, `AttachmentUploadRules`, `StoreMessageAttachments`, `AttachmentPolicy` integrity guard, and ticket/message Action integration

**Files:**
- Create: `docker/php/conf.d/50-uploads.ini`
- Create: `app/Support/AttachmentUploadRules.php`
- Create: `app/Actions/Attachments/StoreMessageAttachments.php`
- Modify: `app/Policies/AttachmentPolicy.php`
- Modify: `app/Actions/Tickets/CreateCustomerTicket.php`
- Modify: `app/Actions/Tickets/AddCustomerReply.php`
- Modify: `app/Actions/Tickets/AddStaffMessage.php`
- Create: `tests/Feature/Attachments/StoreMessageAttachmentsTest.php`

**Interfaces:**
- Produces:
  - `AttachmentUploadRules::DISK` (`'local'`), `MAX_FILES` (`5`), `MAX_FILE_SIZE_KB` (`10240`), `ALLOWED_EXTENSIONS`, `ACCEPTED_MIME_TYPES`, `arrayRules(): array`, `fileRules(): array`, `formatBytes(int $bytes): string`
  - `StoreMessageAttachments::execute(Message $message, array $files): array` (`list<Attachment>`)
  - `CreateCustomerTicket::execute(Customer $customer, string $subject, string $body, array $attachments = []): Ticket`
  - `AddCustomerReply::execute(Customer $customer, Ticket $ticket, string $body, array $attachments = []): Message`
  - `AddStaffMessage::execute(User $staff, Ticket $ticket, string $body, bool $isInternal, ?TicketStatus $nextStatus = null, array $attachments = []): Message`

- [x] **Step 1: Write the failing test in `tests/Feature/Attachments/StoreMessageAttachmentsTest.php`**

```php
<?php

use App\Actions\Tickets\AddCustomerReply;
use App\Actions\Tickets\AddStaffMessage;
use App\Actions\Tickets\CreateCustomerTicket;
use App\Enums\TicketStatus;
use App\Exceptions\InvalidTicketStatusTransition;
use App\Models\Attachment;
use App\Models\Customer;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use App\Support\AttachmentUploadRules;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

it('validates allowed extensions, magic bytes, file count, and file size via AttachmentUploadRules', function () {
    $rules = [
        'attachments' => AttachmentUploadRules::arrayRules(),
        'attachments.*' => AttachmentUploadRules::fileRules(),
    ];

    $validPdf = UploadedFile::fake()->create('invoice.pdf', 120, 'application/pdf');
    $validLog = UploadedFile::fake()->createWithContent('app.log', "2026-12-28 ERROR timeout\n");
    $disguisedPhp = UploadedFile::fake()->createWithContent('shell.php', 'plain text without php tag');
    $spoofedPdf = UploadedFile::fake()->createWithContent('spoof.pdf', "\x7FELFbinarycontent");
    $oversized = UploadedFile::fake()->create('huge.zip', 10241, 'application/zip');

    expect(Validator::make(['attachments' => [$validPdf, $validLog]], $rules)->passes())->toBeTrue()
        ->and(Validator::make(['attachments' => [$disguisedPhp]], $rules)->fails())->toBeTrue()
        ->and(Validator::make(['attachments' => [$spoofedPdf]], $rules)->fails())->toBeTrue()
        ->and(Validator::make(['attachments' => [$oversized]], $rules)->fails())->toBeTrue()
        ->and(Validator::make(['attachments' => array_fill(0, 6, $validPdf)], $rules)->fails())->toBeTrue()
        ->and(AttachmentUploadRules::formatBytes(512))->toBe('512 B')
        ->and(AttachmentUploadRules::formatBytes(2048))->toBe('2.0 KB')
        ->and(AttachmentUploadRules::formatBytes(1_572_864))->toBe('1.5 MB');
});

it('stores attachments on private local disk with UUID paths, sanitized names, and writes zero files if status transition fails', function () {
    Storage::fake('local');

    $customer = Customer::factory()->create();
    $staff = User::factory()->agent()->create();

    $ticket = app(CreateCustomerTicket::class)->execute(
        customer: $customer,
        subject: 'Invoice mismatch',
        body: 'Attached screenshot and log.',
        attachments: [
            UploadedFile::fake()->image('../../screen%shot.PNG', 200, 200),
            UploadedFile::fake()->createWithContent('trace.log', 'stack trace line'),
        ],
    );

    $firstMessage = $ticket->messages()->sole();
    $stored = $firstMessage->attachments()->orderBy('id')->get();

    expect($stored)->toHaveCount(2)
        ->and($stored[0]->ticket_id)->toBe($ticket->id)
        ->and($stored[0]->message_id)->toBe($firstMessage->id)
        ->and($stored[0]->disk)->toBe('local')
        ->and($stored[0]->original_name)->toBe('screen_shot.PNG')
        ->and($stored[0]->path)->toStartWith("tickets/{$ticket->id}/{$firstMessage->id}/")
        ->and($stored[0]->path)->not->toContain('screen');

    Storage::disk('local')->assertExists($stored[0]->path);
    Storage::disk('local')->assertExists($stored[1]->path);

    // Reply attachments on customer reply & staff internal note
    $reply = app(AddCustomerReply::class)->execute(
        customer: $customer,
        ticket: $ticket,
        body: 'Adding CSV export.',
        attachments: [UploadedFile::fake()->createWithContent('rows.csv', "id,name\n1,Alice\n")],
    );
    expect($reply->attachments()->count())->toBe(1);

    // Illegal transition Open -> Resolved must write zero new files to disk
    expect(fn () => app(AddStaffMessage::class)->execute(
        staff: $staff,
        ticket: $ticket->fresh(),
        body: 'Trying invalid jump',
        isInternal: false,
        nextStatus: TicketStatus::Resolved,
        attachments: [UploadedFile::fake()->create('orphan.pdf', 50, 'application/pdf')],
    ))->toThrow(InvalidTicketStatusTransition::class);

    expect(Attachment::query()->count())->toBe(3)
        ->and(Storage::disk('local')->allFiles())->toHaveCount(3);
});

it('denies AttachmentPolicy access when message belongs to a different ticket', function () {
    $admin = User::factory()->admin()->create();
    $ticketA = Ticket::factory()->create();
    $ticketB = Ticket::factory()->create();
    $messageB = Message::factory()->create(['ticket_id' => $ticketB->id]);
    $mismatched = Attachment::factory()->create([
        'ticket_id' => $ticketA->id,
        'message_id' => $messageB->id,
    ]);

    expect($admin->can('download', $mismatched))->toBeFalse();
});
```

- [x] **Step 2: Run test to verify it fails**

Run: `make artisan cmd="test --filter=StoreMessageAttachmentsTest"`  
Expected: FAIL (`Class "App\Support\AttachmentUploadRules" not found`).

- [x] **Step 3: Implement `50-uploads.ini`, `AttachmentUploadRules`, `StoreMessageAttachments`, `AttachmentPolicy` guard, and Action updates**

- Create `docker/php/conf.d/50-uploads.ini` (`upload_max_filesize = 16M`, `post_max_size = 32M`, `max_file_uploads = 10`).
- Create `app/Support/AttachmentUploadRules.php` and `app/Actions/Attachments/StoreMessageAttachments.php` per Spec § 2 (filter `array_values(array_filter($files, static fn (mixed $item): bool => $item instanceof UploadedFile))` so UUID-keyed arrays from Filament `FileUpload` work seamlessly alongside Livewire arrays).
- Update `app/Policies/AttachmentPolicy.php` to reject `$attachment->message_id !== null && $attachment->message?->ticket_id !== $attachment->ticket_id`.
- Inject `StoreMessageAttachments` into `CreateCustomerTicket`, `AddCustomerReply`, and `AddStaffMessage`, accepting `array $attachments = []` and calling `$this->storeMessageAttachments->execute($message, $attachments)` as the **final step** inside each `DB::transaction` closure (after any status transition / `$ticket->touch()`).

- [x] **Step 4: Run full tests and QA**

Run: `make test && make qa`  
Expected: PASS (all tests green; Pint, Larastan level 5, and PHPMD exit 0).

- [x] **Step 5: Checkpoint — stop for user review and optional commit**

Summarize Slice 7.1a changes and verification output. Wait for user OK before Task 2.

---

### Task 2: Slice 7.1b — `AttachmentDownloadController` and guard-scoped download routes (`/portal` & `/admin`)

**Files:**
- Create: `app/Http/Controllers/AttachmentDownloadController.php`
- Modify: `routes/customer_portal.php`
- Modify: `routes/web.php`
- Create: `tests/Feature/Attachments/AttachmentDownloadTest.php`

**Interfaces:**
- Consumes: `AttachmentPolicy::download`, `PanelMiddleware::auth()`, `StoreMessageAttachments` (Task 1)
- Produces:
  - Route `portal.attachments.download` (`GET /portal/attachments/{attachment}`, `['auth:customer', 'verified']`)
  - Route `staff.attachments.download` (`GET /admin/attachments/{attachment}/download`, `PanelMiddleware::auth()`)

- [x] **Step 1: Write the failing test in `tests/Feature/Attachments/AttachmentDownloadTest.php`**

```php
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
```

- [x] **Step 2: Run test to verify it fails**

Run: `make artisan cmd="test --filter=AttachmentDownloadTest"`  
Expected: FAIL (`Route [portal.attachments.download] not defined`).

- [x] **Step 3: Implement `AttachmentDownloadController` and register customer & staff download routes**

- Create `app/Http/Controllers/AttachmentDownloadController.php` with `customer(Request $request, Attachment $attachment): StreamedResponse`, `staff(Request $request, Attachment $attachment): StreamedResponse`, and `streamDownload(Attachment $attachment): StreamedResponse` per Spec § 3.
- Register `Route::get('portal/attachments/{attachment}', [AttachmentDownloadController::class, 'customer'])->name('portal.attachments.download');` in `routes/customer_portal.php`.
- Register `Route::middleware(PanelMiddleware::auth())->get('/admin/attachments/{attachment}/download', [AttachmentDownloadController::class, 'staff'])->name('staff.attachments.download');` in `routes/web.php`.

- [x] **Step 4: Run full tests and QA**

Run: `make test && make qa`  
Expected: PASS (all tests green; Pint, Larastan level 5, and PHPMD exit 0).

- [x] **Step 5: Checkpoint — stop for user review and optional commit**

Summarize Slice 7.1b changes and verification output. Wait for user OK before Task 3.

---

### Task 3: Slice 7.1c — Customer portal Livewire attachment uploads/downloads (`CreateTicketForm`, `TicketThread`) and read-only guest tracking filenames

**Files:**
- Modify: `app/Livewire/Portal/CreateTicketForm.php`
- Modify: `resources/views/livewire/portal/create-ticket-form.blade.php`
- Modify: `app/Livewire/Portal/TicketThread.php`
- Modify: `resources/views/livewire/portal/ticket-thread.blade.php`
- Modify: `app/Http/Controllers/GuestTicketTrackingController.php`
- Modify: `resources/views/guest/track-show.blade.php`
- Create: `tests/Feature/Attachments/PortalAndGuestAttachmentsTest.php`

**Interfaces:**
- Consumes: `AttachmentUploadRules`, `CreateCustomerTicket`, `AddCustomerReply`, `portal.attachments.download` (Tasks 1–2)
- Produces:
  - `CreateTicketForm::$attachments` (`WithFileUploads`)
  - `TicketThread::$attachments` (`WithFileUploads`) + eager-loaded message `attachments` download links
  - `GuestTicketTrackingController` eager-loaded message `attachments` + non-clickable filename badges on `track-show.blade.php`

- [ ] **Step 1: Write the failing test in `tests/Feature/Attachments/PortalAndGuestAttachmentsTest.php`**

```php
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
        ->set('attachments', [UploadedFile::fake()->image('error-dialog.png', 120, 120)])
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
        ->assertSee(route('portal.attachments.download', $initialAttachment), escape: false)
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
        ->assertDontSee(route('portal.attachments.download', $publicAttachment), escape: false)
        ->assertDontSee(route('staff.attachments.download', $publicAttachment), escape: false);

    // Anonymous guest home page still has no file input
    $this->get('/')->assertOk()->assertDontSee('type="file"', escape: false);
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `make artisan cmd="test --filter=PortalAndGuestAttachmentsTest"`  
Expected: FAIL (`CreateTicketForm` has no `attachments` property / rules).

- [ ] **Step 3: Implement `WithFileUploads` on `CreateTicketForm` & `TicketThread` and update portal & guest views**

- Add `WithFileUploads`, `public array $attachments = []`, `AttachmentUploadRules::arrayRules()` / `fileRules()`, `validationAttributes()`, and `$attachments` forwarding/resetting to `CreateTicketForm` and `TicketThread`.
- Eager-load `['user', 'customer', 'attachments']` in `TicketThread::render()` and `GuestTicketTrackingController::show()`.
- Update `create-ticket-form.blade.php` and `ticket-thread.blade.php` with file inputs, error messages, and attachment download links (`route('portal.attachments.download', $attachment)` + `AttachmentUploadRules::formatBytes($attachment->size)`).
- Update `resources/views/guest/track-show.blade.php` to display non-clickable public attachment filenames + formatted sizes and the *"Sign in and claim this ticket to download or upload attachments."* notice.

- [ ] **Step 4: Run full tests and QA**

Run: `make test && make qa`  
Expected: PASS (all tests green; Pint, Larastan level 5, and PHPMD exit 0).

- [ ] **Step 5: Checkpoint — stop for user review and optional commit**

Summarize Slice 7.1c changes and verification output. Wait for user OK before Task 4.

---

### Task 4: Slice 7.1d — Filament `ViewTicket` / `TicketReplyForm` attachment uploads & thread download links, plus `docs/plans/helpdesk.md` sync

**Files:**
- Modify: `app/Filament/Resources/Tickets/Schemas/TicketReplyForm.php`
- Modify: `app/Filament/Resources/Tickets/Pages/ViewTicket.php`
- Modify: `resources/views/filament/resources/tickets/pages/view-ticket.blade.php`
- Modify: `docs/plans/helpdesk.md`
- Create: `tests/Feature/Attachments/FilamentTicketAttachmentsTest.php`

**Interfaces:**
- Consumes: `AttachmentUploadRules`, `AddStaffMessage`, `staff.attachments.download` (Tasks 1–2)
- Produces:
  - `FileUpload::make('attachments')` (`multiple()`, `storeFiles(false)`) in `TicketReplyForm`
  - Attachment persistence and staff download links on both public replies and internal notes in `ViewTicket`

- [ ] **Step 1: Write the failing test in `tests/Feature/Attachments/FilamentTicketAttachmentsTest.php`**

```php
<?php

use App\Filament\Resources\Tickets\Pages\ViewTicket;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

it('uploads attachments on both public replies and internal notes in Filament ViewTicket and renders staff download links', function () {
    Storage::fake('local');

    $company = Company::factory()->create();
    $agent = User::factory()->agent()->create();
    $agent->companies()->attach($company);
    $customer = Customer::factory()->create(['company_id' => $company->id]);
    $ticket = Ticket::factory()->create(['customer_id' => $customer->id]);

    $this->actingAs($agent, 'web');

    Livewire::test(ViewTicket::class, ['record' => $ticket->getRouteKey()])
        ->set('data.mode', 'internal')
        ->set('data.body', 'Internal diagnostic bundle.')
        ->set('data.attachments', [UploadedFile::fake()->createWithContent('diag.log', 'node ok')])
        ->call('submitMessage')
        ->assertHasNoFormErrors()
        ->assertSee('diag.log');

    $internalAttachment = $ticket->attachments()->sole();

    Livewire::test(ViewTicket::class, ['record' => $ticket->getRouteKey()])
        ->assertSee(route('staff.attachments.download', $internalAttachment), escape: false)
        ->set('data.mode', 'public')
        ->set('data.body', 'Attached patched config PDF.')
        ->set('data.attachments', [UploadedFile::fake()->create('patch-notes.pdf', 64, 'application/pdf')])
        ->call('submitMessage')
        ->assertHasNoFormErrors()
        ->assertSee('patch-notes.pdf');

    expect($ticket->attachments()->count())->toBe(2);
});

it('rejects disallowed attachment extensions in Filament ViewTicket without writing files to disk', function () {
    Storage::fake('local');

    $admin = User::factory()->admin()->create();
    $ticket = Ticket::factory()->create();

    $this->actingAs($admin, 'web');

    Livewire::test(ViewTicket::class, ['record' => $ticket->getRouteKey()])
        ->set('data.mode', 'public')
        ->set('data.body', 'Attempting active SVG upload.')
        ->set('data.attachments', [UploadedFile::fake()->createWithContent('vector.svg', '<svg onload="alert(1)"/>')])
        ->call('submitMessage')
        ->assertHasFormErrors(['attachments']);

    expect($ticket->attachments()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `make artisan cmd="test --filter=FilamentTicketAttachmentsTest"`  
Expected: FAIL (`diag.log` / `attachments` field not configured in `TicketReplyForm`).

- [ ] **Step 3: Implement Filament `FileUpload` in `TicketReplyForm`, persistence & eager-loading in `ViewTicket`, download links in `view-ticket.blade.php`, and `docs/plans/helpdesk.md` sync**

- In `app/Filament/Resources/Tickets/Schemas/TicketReplyForm.php`: add `FileUpload::make('attachments')->label('Attachments')->multiple()->storeFiles(false)->maxFiles(AttachmentUploadRules::MAX_FILES)->maxSize(AttachmentUploadRules::MAX_FILE_SIZE_KB)->acceptedFileTypes(AttachmentUploadRules::ACCEPTED_MIME_TYPES)->rules(AttachmentUploadRules::fileRules())`.
- In `app/Filament/Resources/Tickets/Pages/ViewTicket.php`:
  - Update `ticketMessages()` eager-load to `->with(['user', 'customer', 'attachments'])`.
  - Pass `(array) ($validated['attachments'] ?? [])` into `postInternalNote()` and `postPublicReply()` → `$addStaffMessage->execute(...)` (adds zero new class imports to `ViewTicket`, keeping `CouplingBetweenObjects` at 12 ≤ 13), and reset `'attachments' => []` in `resetReplyComposer()`.
- In `resources/views/filament/resources/tickets/pages/view-ticket.blade.php`: render attachment links (`route('staff.attachments.download', $attachment)` + `AttachmentUploadRules::formatBytes($attachment->size)`) beneath each message body.
- In `docs/plans/helpdesk.md` § B.7: document the **7.1 (Private attachments)** + **7.2 (`ticket_events` + queued Redis mail)** split and link `docs/superpowers/plans/2026-12-28-impl-7-1-attachments.md`.

- [ ] **Step 4: Run full test suite and QA gate**

Run: `make test && make qa`  
Expected: PASS (full Pest suite green; Pint, Larastan level 5, and PHPMD exit 0).

- [ ] **Step 5: Final checkpoint — stop for user review and optional commit**

Summarize Slice 7.1d and overall Impl 7.1 completion (followed by final code review and manual browser check notes, including `docker compose restart php` / `make frontend` if testing live uploads in the browser). Wait for user OK.
