<?php

use App\Http\Controllers\CustomerPortalController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:customer', 'verified'])->group(function (): void {
    Route::get('portal', [CustomerPortalController::class, 'index'])->name('portal.home');
    Route::get('portal/tickets/{ticket}', [CustomerPortalController::class, 'show'])->name('portal.tickets.show');
});
