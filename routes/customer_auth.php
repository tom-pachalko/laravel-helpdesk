<?php

use App\Http\Controllers\CustomerAuth\AuthenticatedSessionController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest:customer')->group(function (): void {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'store']);
});

Route::middleware('auth:customer')->group(function (): void {
    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    Route::view('portal', 'portal.home')->name('portal.home');
});
