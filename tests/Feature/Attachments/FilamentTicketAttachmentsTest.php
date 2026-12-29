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
        ->assertSee(route('staff.attachments.download', $internalAttachment), false)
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
