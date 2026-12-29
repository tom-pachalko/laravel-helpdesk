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

    $spoofedPath = tempnam(sys_get_temp_dir(), 'spoof');
    file_put_contents($spoofedPath, '<!DOCTYPE html><html><script>alert(1)</script></html>');
    $spoofedPdf = new UploadedFile($spoofedPath, 'spoof.pdf', 'application/pdf', null, true);

    $oversized = UploadedFile::fake()->create('huge.zip', 10241, 'application/zip');

    try {
        expect(Validator::make(['attachments' => [$validPdf, $validLog]], $rules)->passes())->toBeTrue()
            ->and(Validator::make(['attachments' => [$disguisedPhp]], $rules)->fails())->toBeTrue()
            ->and(Validator::make(['attachments' => [$spoofedPdf]], $rules)->fails())->toBeTrue()
            ->and(Validator::make(['attachments' => [$oversized]], $rules)->fails())->toBeTrue()
            ->and(Validator::make(['attachments' => array_fill(0, 6, $validPdf)], $rules)->fails())->toBeTrue()
            ->and(AttachmentUploadRules::formatBytes(512))->toBe('512 B')
            ->and(AttachmentUploadRules::formatBytes(2048))->toBe('2.0 KB')
            ->and(AttachmentUploadRules::formatBytes(1_572_864))->toBe('1.5 MB');
    } finally {
        @unlink($spoofedPath);
    }
});

it('stores attachments on private local disk with UUID paths, sanitized names, and writes zero files if status transition fails', function () {
    Storage::fake('local');

    $customer = Customer::factory()->create();
    $staff = User::factory()->agent()->create();

    $tinyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');

    $ticket = app(CreateCustomerTicket::class)->execute(
        customer: $customer,
        subject: 'Invoice mismatch',
        body: 'Attached screenshot and log.',
        attachments: [
            UploadedFile::fake()->createWithContent('../../screen%shot.PNG', $tinyPng),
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
