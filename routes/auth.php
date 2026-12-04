<?php

declare(strict_types=1);

/*
 * Authentication endpoints shared by /api/v1/user/auth and /api/v1/admin/auth
 * (blueprint §14.2). Included inside a group that already applied
 * `web` + `portal:{user|admin}`; names are portal-qualified by the group.
 */

use App\Http\Controllers\Api\V1\Auth\EmailController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\MfaController;
use App\Http\Controllers\Api\V1\Auth\PasswordController;
use App\Http\Controllers\Api\V1\Auth\SessionController;
use Illuminate\Support\Facades\Route;

// Guest / pending-state endpoints (services validate the pending state).
Route::post('login', [LoginController::class, 'login'])->middleware('throttle:login')->name('login');
Route::post('mfa/challenge', [LoginController::class, 'challenge'])->middleware('throttle:mfa')->name('mfa.challenge');
Route::post('mfa/cancel', [LoginController::class, 'cancel'])->name('mfa.cancel');
Route::post('logout', [LoginController::class, 'logout'])->name('logout');
Route::post('forgot-password', [PasswordController::class, 'forgot'])->middleware('throttle:password-reset')->name('password.email');
Route::post('reset-password', [PasswordController::class, 'reset'])->middleware('throttle:password-reset')->name('password.update');

// Enrollment: pending admin (first factor only) OR authenticated user with recent password.
Route::post('mfa/enroll', [MfaController::class, 'enroll'])->middleware('throttle:sensitive')->name('mfa.enroll');
Route::post('mfa/confirm', [MfaController::class, 'confirm'])->middleware('throttle:mfa')->name('mfa.confirm');

Route::middleware('portal.auth')->group(function (): void {
    Route::get('me', [SessionController::class, 'me'])->name('me');
    Route::put('password', [PasswordController::class, 'change'])->middleware('throttle:sensitive')->name('password.change');
    Route::post('password/reset-link', [PasswordController::class, 'sendOwnResetLink'])->middleware('throttle:password-reset')->name('password.reset-link');
    Route::post('confirm-password', [PasswordController::class, 'confirm'])->middleware('throttle:sensitive')->name('confirm-password');
    Route::post('confirm-mfa', [MfaController::class, 'confirmCode'])->middleware('throttle:mfa')->name('confirm-mfa');
    Route::post('email/resend', [EmailController::class, 'resend'])->middleware('throttle:verification')->name('verification.send');
    Route::put('email', [EmailController::class, 'change'])->middleware('throttle:sensitive')->name('email.change');
    Route::get('mfa/status', [MfaController::class, 'status'])->name('mfa.status');
    Route::post('mfa/recovery-codes/regenerate', [MfaController::class, 'regenerateRecoveryCodes'])->middleware('throttle:sensitive')->name('mfa.recovery-codes');
});
