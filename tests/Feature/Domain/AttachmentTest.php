<?php

use App\Models\Attachment;
use App\Models\Ticket;

it('belongs to a ticket', function () {
    $ticket = Ticket::factory()->create();
    $attachment = Attachment::factory()->create([
        'ticket_id' => $ticket->id,
        'disk' => 'local',
        'path' => 'tickets/1/file.pdf',
        'original_name' => 'file.pdf',
        'mime' => 'application/pdf',
        'size' => 1024,
    ]);

    $ticket->load('attachments');

    expect($ticket->attachments->first()->is($attachment))->toBeTrue();
});
