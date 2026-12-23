<?php

use App\Http\Controllers\GuestTicketTrackingController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'guest.home')->name('home');

Route::view('/tickets/track', 'guest.track-lookup')->name('tickets.track.lookup');

Route::get('/tickets/track/{trackingToken}', [GuestTicketTrackingController::class, 'show'])
    ->middleware(['signed', 'throttle:30,1'])
    ->name('tickets.track');

require __DIR__.'/customer_auth.php';
require __DIR__.'/customer_portal.php';
