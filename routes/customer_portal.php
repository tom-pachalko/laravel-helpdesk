<?php

use App\Http\Controllers\AttachmentDownloadController;
use App\Http\Controllers\CustomerPortalController;
use App\Http\Controllers\CustomerTicketClaimController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:customer', 'verified'])->group(function (): void {
    Route::get('portal', [CustomerPortalController::class, 'index'])->name('portal.home');
    Route::get('portal/tickets/create', [CustomerPortalController::class, 'create'])->name('portal.tickets.create');
    Route::post('portal/tickets/claim', [CustomerTicketClaimController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('portal.tickets.claim');
    Route::get('portal/tickets/{ticket}', [CustomerPortalController::class, 'show'])->name('portal.tickets.show');
    Route::get('portal/attachments/{attachment}', [AttachmentDownloadController::class, 'customer'])
        ->name('portal.attachments.download');
});
