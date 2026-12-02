<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Auth\EmailVerificationLinkController;
use App\Http\Controllers\Web\Auth\ResetPasswordPageController;
use Illuminate\Support\Facades\Route;

/*
 * E-mail link routes (blueprint §14.2). Each lives on its own portal host.
 * Verification links are signed over the RELATIVE path (`signed:relative`).
 */
Route::middleware('portal:user')->name('user.')->group(function (): void {
    Route::get('/reset-password/{token}', ResetPasswordPageController::class)->name('password.reset');
    Route::get('/email/verify/{id}/{hash}', EmailVerificationLinkController::class)
        ->whereNumber('id')->middleware(['signed:relative', 'throttle:6,1'])->name('verification.verify');
});

Route::middleware('portal:admin')->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/reset-password/{token}', ResetPasswordPageController::class)->name('password.reset');
    Route::get('/email/verify/{id}/{hash}', EmailVerificationLinkController::class)
        ->whereNumber('id')->middleware(['signed:relative', 'throttle:6,1'])->name('verification.verify');
});
