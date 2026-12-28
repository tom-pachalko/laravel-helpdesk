# Impl 7.1 — Private attachments — design

Date: 2026-12-28  
Status: approved  
Canonical plan: [`docs/plans/helpdesk.md`](../../plans/helpdesk.md) § B.7 (part 1 of 2; part 2 covers `ticket_events` + queued Redis mail)  
Related: [`2026-12-18-impl-2-domain-model-design.md`](./2026-12-18-impl-2-domain-model-design.md), [`2026-12-21-impl-3-auth-and-roles-design.md`](./2026-12-21-impl-3-auth-and-roles-design.md), [`2026-12-22-impl-5-customer-portal-design.md`](./2026-12-22-impl-5-customer-portal-design.md), [`2026-12-23-impl-6-filament-panel-design.md`](./2026-12-23-impl-6-filament-panel-design.md)

## Intent and Why

Canonical plan item **B.7** covers two orthogonal subsystems: (1) private-disk file attachments across ticket conversations and (2) domain events, `ticket_events` audit history, and queued Redis mail notifications. Per user agreement, B.7 is split into **Impl 7.1 (Private attachments)** and **Impl 7.2 (`ticket_events` + queued Redis mail)** so each ships as a focused, independently verifiable project.

Today the `attachments` table, `Attachment` model (`Ticket::attachments()` / `Message::attachments()`), `AttachmentPolicy` (already hiding attachments on `is_internal = true` messages from customers), and the private `'local'` disk (`storage/app/private`) exist, but there is no upload workflow, file validation rule set, download controller, or UI rendering.

Impl 7.1 enables **authenticated, verified Customers (`/portal`)** and **active Staff (`/admin`)** to attach files when creating tickets or posting replies/internal notes, stores all files outside `public/` on the private `'local'` disk under UUID paths, and serves downloads strictly through session-authenticated endpoints gated by `AttachmentPolicy::download`.

## Goals, Non-Goals, and Anti-Goals

### Goals

- Centralize attachment constraints and storage in two shared building blocks:
  - `App\Support\AttachmentUploadRules`: single source of truth for limits (**max 5 files per message**, **max 10 MB / `10240` KB per file**, whitelisted extensions & MIME types: `jpg, jpeg, png, webp, gif, pdf, txt, log, csv, zip`).
  - `App\Actions\Attachments\StoreMessageAttachments`: validates/normalizes uploaded file metadata, stores files on the private `'local'` disk (`storage/app/private`) under UUID filenames (`tickets/{ticket_id}/{message_id}/{uuid}.{ext}`), inserts `Attachment` rows linked to both `ticket_id` and `message_id`, and deletes any newly written disk files if the surrounding database transaction throws.
- Add `docker/php/conf.d/50-uploads.ini` (`upload_max_filesize = 16M`, `post_max_size = 32M`, matching nginx's existing `client_max_body_size 64M`) so multi-file uploads up to 10 MB per file work in the browser as well as in `Storage::fake('local')` tests.
- Integrate optional multi-file uploads into all **authenticated** message creation flows:
  1. Customer new ticket (`/portal/tickets/create` — `CreateTicketForm` → `CreateCustomerTicket`).
  2. Customer thread reply (`/portal/tickets/{ticket}` — `TicketThread` → `AddCustomerReply`).
  3. Staff public reply & internal note (`/admin/tickets/{record}` — `TicketReplyForm` / `ViewTicket` → `AddStaffMessage`).
- Render message attachments (eager-loaded via `with(['user', 'customer', 'attachments'])` to satisfy `Model::preventLazyLoading()`):
  - In `/portal/tickets/{ticket}`: download links for public messages (`is_internal = false`).
  - In `/admin/tickets/{record}`: download links for both public messages and internal notes (`is_internal = true`).
  - In `/tickets/track/{trackingToken}` (read-only guest view for `customer_id = null`): display public-message attachment filenames and sizes **without** any unauthenticated download link, prompting the guest to log in / claim the ticket to download or upload files.
- Serve downloads via `App\Http\Controllers\AttachmentDownloadController` over two explicit guard-scoped routes (`/portal/attachments/{attachment}` for `['auth:customer', 'verified']` and `/admin/attachments/{attachment}/download` for active `web` staff via `PanelMiddleware::auth()`), enforcing `AttachmentPolicy::download`, `Content-Disposition: attachment`, and `X-Content-Type-Options: nosniff`.

### Non-Goals

- **No anonymous guest file uploads or unauthenticated/signed guest download URLs** (Variant B1 — protects disk capacity, prevents malware/file-hosting abuse, and avoids bearer download links).
- **No `ticket_events` rows or outbound email notifications** (scheduled next as **Impl 7.2**).
- **No image thumbnails, inline browser previews, attachment deletion/editing UI, or S3/ClamAV integration** in MVP.

### Anti-Goals (failures even if code runs)

- Storing attachments under `storage/app/public` or `public/`, or serving files inline (`Content-Disposition: inline`) where browser MIME sniffing or active content could execute.
- Using raw client-supplied filenames (`getClientOriginalName()`) as filesystem storage paths (path-traversal / collision risk) or allowing executable/active extensions (`.php`, `.phar`, `.exe`, `.sh`, `.html`, `.htm`, `.svg`, `.js`).
- Allowing Customer A to download Customer B's attachment, an unverified `Customer` to upload or download attachments, an `Agent` to download an attachment from a company they do not serve, an inactive `User` (`is_active = false`) to download attachments, or **any** `Customer`/guest to see or download an attachment belonging to an `is_internal = true` message.
- Leaving orphaned files on disk when `DB::transaction` fails after writing one or more files, or crashing with a `500` error instead of `404` if a backing file is missing on disk.
- Triggering `LazyLoadingViolationException` (`Model::preventLazyLoading()`) when rendering threads with attachments, or violating PHPMD / PHPStan level 5 / Pint rules (`make qa`).

## Constraints

- **Stack:** Laravel 13 (`^13.17`), PHP 8.5-fpm (Docker Compose), Livewire 4 (`^4.4`), Filament v5 (`^5.0`), Pest 5 + Pint + Larastan (level 5) + PHPMD (`make qa`).
- **Private storage:** Use disk `'local'` (`config/filesystems.php` → `storage_path('app/private')`). Tests must always call `Storage::fake('local')` so real disk directories are never polluted.
- **PHPMD compliance:** Keep Livewire public properties `camelCase` (`public array $attachments = []`), avoid optional boolean flag arguments with default values, and keep class imports ≤ 13 (`CouplingBetweenObjects`).
- **Process:** No `git` commands executed by the agent; incremental slices with checkpoints after each slice; English repo surface.

## Approaches Considered

### Approach 1 (Selected): Shared `StoreMessageAttachments` Action (`list<UploadedFile>`) + Shared `AttachmentUploadRules` + Guard-Scoped `AttachmentDownloadController`

Pass `UploadedFile` (`TemporaryUploadedFile`) instances from both Livewire (`WithFileUploads` on `CreateTicketForm` & `TicketThread`) and Filament (`FileUpload::make('attachments')->multiple()->storeFiles(false)` on `TicketReplyForm`) into `CreateCustomerTicket`, `AddCustomerReply`, and `AddStaffMessage`, which delegate persistence to `StoreMessageAttachments`. Share limits/validation via `AttachmentUploadRules` and serve downloads via `AttachmentDownloadController` behind explicit customer and staff guard routes.

- **Pros:** Single code path for UUID disk naming, MIME/size capture, DB row creation, and rollback file cleanup; Filament does not write permanent files to `storage/app/private` before `ViewTicket::submitMessage` authorizes and commits; zero guard ambiguity on downloads; straightforward unit/feature testing with `Storage::fake('local')`.
- **Cons:** Adds an optional `array $attachments = []` parameter to 3 existing Actions.

### Approach 2: Filament Auto-Stored Paths (`storeFiles(true)`) + Separate Livewire `UploadedFile` Persistence

Let Filament's `FileUpload` auto-store files to `'local'` during form state hydration (returning string paths + separate filename map) while Livewire portal forms store `UploadedFile` objects directly.

- **Pros:** Uses `FileUpload`'s default `storeFiles(true)` mode.
- **Cons:** Two divergent persistence code paths for the same `Attachment` model, extra disk reads to reconstruct `mime`/`size` in Filament, and risk of orphaned files in `storage/app/private` if `submitMessage()` aborts after `getState()`.

**Decision:** User selected **Approach 1** with **Variant B1** (authenticated `/portal` and `/admin` uploads & downloads only; no anonymous guest upload or bearer download links).

---

## Detailed Design

### 1. User-Decided Decisions

1. **Impl 7 split:** Divide B.7 into **Impl 7.1 — Private attachments** (this spec) and **Impl 7.2 — `ticket_events` & queued Redis mail**.
2. **Authenticated-only uploads & downloads (Variant B1):**
   - Guests on `/` cannot upload files (`SubmitTicketForm` and `CreateGuestTicket` remain text-only).
   - Guests viewing `/tickets/track/{trackingToken}` cannot download files via bearer/signed URLs; if an agent attached a file to a public reply on an unclaimed guest ticket, the guest thread displays the attachment filename and size with a prompt to sign in and claim the ticket to download it.
   - Verified `Customers` (`/portal`) can upload attachments on new tickets and replies, and download attachments on public messages (`is_internal = false`) of their own tickets.
   - Active `Staff` (`/admin`) can upload attachments on public replies and internal notes, and download any attachment (public or internal) on tickets visible to them (`TicketPolicy::view`).
3. **Message-bound attachments (`ticket_id` + `message_id`):** Every uploaded attachment is attached to the created `Message` (`message_id = $message->id`, `ticket_id = $ticket->id`) and displayed directly beneath that message card.
4. **Architecture (Approach 1) & limits:**
   - Disk: `'local'` (`storage/app/private`), UUID storage paths, `Content-Disposition: attachment` + `X-Content-Type-Options: nosniff`.
   - Limits: max **5 files** per message, max **10 MB (`10240` KB)** per file, extensions/MIME whitelist: `jpg, jpeg, png, webp, gif, pdf, txt, log, csv, zip`.
   - PHP-FPM upload config: `docker/php/conf.d/50-uploads.ini` (`upload_max_filesize = 16M`, `post_max_size = 32M`).

### 2. Shared Validation & Storage (`app/Support/` & `app/Actions/Attachments/`)

#### `App\Support\AttachmentUploadRules`

- Constants:
  - `DISK = 'local'`
  - `MAX_FILES = 5`
  - `MAX_FILE_SIZE_KB = 10240` (10 MB)
  - `ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf', 'txt', 'log', 'csv', 'zip']`
  - `ACCEPTED_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'application/pdf', 'text/plain', 'text/x-log', 'text/csv', 'application/csv', 'text/x-csv', 'application/zip', 'application/x-zip-compressed']`
- Helpers:
  - `public static function arrayRules(): array` → `['nullable', 'array', 'max:'.self::MAX_FILES]`
  - `public static function fileRules(): array` → `['file', 'max:'.self::MAX_FILE_SIZE_KB, 'extensions:'.implode(',', self::ALLOWED_EXTENSIONS), 'mimes:'.implode(',', self::ALLOWED_EXTENSIONS)]` (combining `extensions:` and `mimes:` ensures both the client extension and server `finfo` magic bytes match the whitelist).
  - `public static function formatBytes(int $bytes): string` → human-readable size label (`'420 B'`, `'18.4 KB'`, `'2.1 MB'`) for Blade views.

#### `App\Actions\Attachments\StoreMessageAttachments`

- **Signature:**
  ```php
  /**
   * @param  list<UploadedFile>  $files
   * @return list<Attachment>
   */
  public function execute(Message $message, array $files): array
  ```
- **Behavior:**
  - Returns `[]` immediately when `$files === []`.
  - Tracks `$storedPaths = []` inside a `try / catch (Throwable $e)` block so if storing a later file or inserting an `Attachment` row throws, every path in `$storedPaths` is deleted from `Storage::disk(AttachmentUploadRules::DISK)` before rethrowing `$e`.
  - For each `UploadedFile $file`:
    - Resolves safe extension: `$ext = strtolower($file->getClientOriginalExtension());` clamped against `AttachmentUploadRules::ALLOWED_EXTENSIONS` (falling back to `$file->guessExtension()` if in whitelist, else `'bin'`).
    - Generates UUID storage directory & filename: `$directory = "tickets/{$message->ticket_id}/{$message->id}";`, `$filename = Str::uuid()->toString().'.'.$ext;`, stores via `$path = $file->storeAs($directory, $filename, ['disk' => AttachmentUploadRules::DISK]);` (throws `RuntimeException` if `$path === false`).
    - Sanitizes display name: `basename(trim($file->getClientOriginalName()))`, stripping control characters and replacing `/`, `\`, `%` with `_`, clamped to 255 chars (fallback `'attachment.'.$ext` if empty).
    - Captures `$mime = $file->getMimeType() ?: ($file->getClientMimeType() ?: 'application/octet-stream')` and `$size = max(0, (int) $file->getSize())`.
    - Creates `Attachment` (`ticket_id => $message->ticket_id`, `message_id => $message->id`, `disk => AttachmentUploadRules::DISK`, `path => $path`, `original_name => $originalName`, `mime => $mime`, `size => $size`).
  - Note on surrounding transactions: callers (`CreateCustomerTicket`, `AddCustomerReply`, `AddStaffMessage`) perform status transitions / `touch()` **before** invoking `StoreMessageAttachments::execute($message, $attachments)` as the final step of their `DB::transaction(...)` closure so an `InvalidTicketStatusTransition` never occurs after files have been written to disk.

#### Updates to Existing Ticket/Message Actions

- `CreateCustomerTicket::execute(Customer $customer, string $subject, string $body, array $attachments = []): Ticket`
- `AddCustomerReply::execute(Customer $customer, Ticket $ticket, string $body, array $attachments = []): Message`
- `AddStaffMessage::execute(User $staff, Ticket $ticket, string $body, bool $isInternal, ?TicketStatus $nextStatus = null, array $attachments = []): Message`
- Each action injects `StoreMessageAttachments` via constructor DI and calls `$this->storeMessageAttachments->execute($message, $attachments)` as the final step inside its existing `DB::transaction` (after creating `$message` and completing any status transition / `$ticket->touch()`).

### 3. Policy & Download Controller (`AttachmentPolicy` & `AttachmentDownloadController`)

- **`AttachmentPolicy` (`app/Policies/AttachmentPolicy.php`):**
  - Keep existing `view` / `download` delegation to `TicketPolicy::view($actor, $ticket)` and `$actor instanceof Customer && $attachment->message?->is_internal === true` block.
  - Add defensive integrity check: if `$attachment->message_id !== null && $attachment->message?->ticket_id !== $attachment->ticket_id`, return `false`.
- **Download routes:**
  1. **Customer portal (`routes/customer_portal.php`, inside existing `middleware(['auth:customer', 'verified'])` group):**
     - `GET /portal/attachments/{attachment}` → `[AttachmentDownloadController::class, 'customer']` (`name('portal.attachments.download')`).
  2. **Staff panel (`routes/web.php`, inside `Route::middleware(PanelMiddleware::auth())` — `routes/web.php` already carries Laravel's `web` middleware group):**
     - `GET /admin/attachments/{attachment}/download` → `[AttachmentDownloadController::class, 'staff']` (`name('staff.attachments.download')`). (Using `/admin/attachments/{attachment}/download` avoids colliding with any future Filament `AttachmentResource`, runs `EnsureActiveStaffUser` + `Filament\Http\Middleware\Authenticate` so unauthenticated/deactivated staff redirect to `/admin/login`).
- **`App\Http\Controllers\AttachmentDownloadController`:**
  - `customer(Request $request, Attachment $attachment): StreamedResponse`:
    - `$customer = $request->user('customer'); abort_unless($customer instanceof Customer, 403);`
    - `Gate::forUser($customer)->authorize('download', $attachment);`
    - Delegates to `streamDownload($attachment)`.
  - `staff(Request $request, Attachment $attachment): StreamedResponse`:
    - `$staff = $request->user('web'); abort_unless($staff instanceof User && $staff->is_active, 403);`
    - `Gate::forUser($staff)->authorize('download', $attachment);`
    - Delegates to `streamDownload($attachment)`.
  - `private function streamDownload(Attachment $attachment): StreamedResponse`:
    - `abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);`
    - Sanitizes `$downloadName = str_replace(['/', '\\', '%'], '_', basename($attachment->original_name)) ?: 'attachment'` (preventing Symfony `ResponseHeaderBag::makeDisposition` `InvalidArgumentException` on `%` or path characters).
    - Returns `Storage::disk($attachment->disk)->download($attachment->path, $downloadName, ['X-Content-Type-Options' => 'nosniff']);`.

### 4. UI Integration Across Customer Portal, Staff Panel, and Guest Tracking

#### Customer Portal (`/portal`)

- **`App\Livewire\Portal\CreateTicketForm` & `create-ticket-form.blade.php`:**
  - Add `use Livewire\WithFileUploads;` and `/** @var array<int, \Illuminate\Http\UploadedFile> */ public array $attachments = [];`.
  - Add `'attachments' => AttachmentUploadRules::arrayRules()` and `'attachments.*' => AttachmentUploadRules::fileRules()` to `rules()`, plus `'attachments.*' => 'attachment'` in `validationAttributes()`.
  - Pass `array_values($this->attachments)` into `$createCustomerTicket->execute(...)`.
  - Blade: `<input id="attachments" type="file" wire:model="attachments" multiple ...>` with helper text (*"Up to 5 files (max 10 MB each): JPG, PNG, WebP, GIF, PDF, TXT, LOG, CSV, ZIP."*), `wire:loading` disable on submit button while files upload, and `@error('attachments')` / `@error('attachments.*')` error display.
- **`App\Livewire\Portal\TicketThread` & `ticket-thread.blade.php`:**
  - Add `use Livewire\WithFileUploads;` and `public array $attachments = [];` + rules/validationAttributes as above.
  - In `submitReply()`: pass `array_values($this->attachments)` into `$addCustomerReply->execute(...)` and reset `$this->attachments = [];` alongside `$this->body = '';`.
  - In `render()`: update `$this->ticket->messages()` eager-load to `->with(['user', 'customer', 'attachments'])`.
  - Blade: beneath each message body, if `$message->attachments->isNotEmpty()`, render a compact attachment list linking each item to `route('portal.attachments.download', $attachment)` with `$attachment->original_name` and `AttachmentUploadRules::formatBytes($attachment->size)`. Add the multi-file input to the reply form.

#### Staff Panel (`/admin/tickets/{record}`)

- **`App\Filament\Resources\Tickets\Schemas\TicketReplyForm`:**
  - Add `FileUpload::make('attachments')->label('Attachments')->multiple()->storeFiles(false)->maxFiles(AttachmentUploadRules::MAX_FILES)->maxSize(AttachmentUploadRules::MAX_FILE_SIZE_KB)->acceptedFileTypes(AttachmentUploadRules::ACCEPTED_MIME_TYPES)->rules(AttachmentUploadRules::fileRules())` (`BaseFileUpload::getValidationRules()` automatically applies non-array `->rules(...)` to each `TemporaryUploadedFile` item). Message `body` remains `required` (attachments are optional supplements to a message).
- **`App\Filament\Resources\Tickets\Pages\ViewTicket` & `view-ticket.blade.php`:**
  - In `ticketMessages()`: eager-load `->with(['user', 'customer', 'attachments'])`.
  - Normalize `$files = array_values(array_filter((array) ($validated['attachments'] ?? []), static fn (mixed $item): bool => $item instanceof UploadedFile))` (Filament's `FileUpload` keys items by UUID) in `submitMessage()` and pass into `postInternalNote()` / `postPublicReply()` → `$addStaffMessage->execute(...)`; reset `'attachments' => []` in `resetReplyComposer()`.
  - In `view-ticket.blade.php`: beneath each message body (both public messages and internal notes), render attachment chips linking to `route('staff.attachments.download', $attachment)` (`target="_blank"` optional or direct download link) with filename and formatted size.

#### Guest Read-Only Tracking (`/tickets/track/{trackingToken}`)

- **`App\Http\Controllers\GuestTicketTrackingController::show` & `resources/views/guest/track-show.blade.php`:**
  - Update `$ticket->messages()` eager-load to `->with(['user', 'customer', 'attachments'])` (still filtered by `where('is_internal', false)`).
  - If a public message has attachments, render non-clickable attachment badges (`$attachment->original_name` + formatted size) and a short note: *"Sign in and claim this ticket to download or upload attachments."* (zero download URLs exposed).

### 5. Docker PHP Upload Configuration

- Create `docker/php/conf.d/50-uploads.ini`:
  ```ini
  upload_max_filesize = 16M
  post_max_size = 32M
  max_file_uploads = 10
  ```
  (Loaded automatically via `PHP_INI_SCAN_DIR` in `docker/php/Dockerfile`).

### 6. Canonical Plan Sync (`docs/plans/helpdesk.md`)

- Update § B.7 in `docs/plans/helpdesk.md` to reflect the **7.1 (Private attachments)** + **7.2 (`ticket_events` + queued Redis mail)** split and link the Impl 7.1 implementation plan upon completion.

### 7. What Is Left to the Builder / Implementation Plan

- Exact Tailwind v4 / Filament badge styling for attachment chips under message cards.
- Slice decomposition:
  - **Slice 7.1a:** `50-uploads.ini`, `AttachmentUploadRules`, `StoreMessageAttachments`, `AttachmentPolicy` integrity check, and action integration (`CreateCustomerTicket`, `AddCustomerReply`, `AddStaffMessage`) + Pest tests with `Storage::fake('local')`.
  - **Slice 7.1b:** `AttachmentDownloadController` + customer/staff routes (`/portal/attachments/{attachment}` and `/admin/attachments/{attachment}/download`) + full authorization/isolation/header Pest tests (cross-customer, unverified customer, cross-company agent, inactive staff, internal-note attachment hidden from customer, missing file `404`, `Content-Disposition: attachment` + `nosniff`).
  - **Slice 7.1c:** Customer portal Livewire upload & thread attachment rendering (`CreateTicketForm`, `TicketThread`) + guest tracking read-only attachment filename display (`GuestTicketTrackingController`, `track-show.blade.php`) + Pest tests.
  - **Slice 7.1d:** Filament `ViewTicket` / `TicketReplyForm` attachment uploads (public reply & internal note) & thread download links + `docs/plans/helpdesk.md` sync + Pest tests & full `make test && make qa`.
