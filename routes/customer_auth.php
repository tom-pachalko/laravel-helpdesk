<?php

use App\Http\Controllers\CustomerAuth\AuthenticatedSessionController;
use App\Http\Controllers\CustomerAuth\EmailVerificationController;
use App\Http\Controllers\CustomerAuth\RegisteredCustomerController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest:customer')->group(function (): void {
    Route::get('register', [RegisteredCustomerController::class, 'create'])->name('register');
    Route::post('register', [RegisteredCustomerController::class, 'store']);

    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'store']);
});

Route::middleware('auth:customer')->group(function (): void {
    Route::get('verify-email', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('verify-email/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');
    Route::post('email/verification-notification', [EmailVerificationController::class, 'resend'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
});

Route::middleware(['auth:customer', 'verified'])->group(function (): void {
    Route::view('portal', 'portal.home')->name('portal.home');
});
