<?php

declare(strict_types=1);

use App\Enums\Auth\Portal;
use App\Http\Controllers\Web\Admin\AdminSpaController;
use App\Http\Controllers\Web\Auth\EmailVerificationLinkController;
use App\Http\Controllers\Web\Auth\ResetPasswordPageController;
use App\Http\Controllers\Web\Chat\ChatPageController;
use Illuminate\Support\Facades\Route;

/*
 * E-mail link routes (blueprint §14.2). Each lives on its own portal host.
 * Verification links are signed over the RELATIVE path (`signed:relative`).
 */
Route::middleware('portal:user')->name('user.')->group(function (): void {
    Route::get('/chat', ChatPageController::class)->middleware(['portal.auth', 'portal.verified', 'user.adult'])->name('chat');
    Route::get('/reset-password/{token}', ResetPasswordPageController::class)->name('password.reset');
    Route::get('/email/verify/{id}/{hash}', EmailVerificationLinkController::class)
        ->whereNumber('id')->middleware(['signed:relative', 'throttle:6,1'])->name('verification.verify');
});

Route::middleware('portal:admin')->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/reset-password/{token}', ResetPasswordPageController::class)->name('password.reset');
    Route::get('/email/verify/{id}/{hash}', EmailVerificationLinkController::class)
        ->whereNumber('id')->middleware(['signed:relative', 'throttle:6,1'])->name('verification.verify');
});

/*
 * Admin SPA (sathi_connect-admin) — UI paths on the ADMIN host only. The
 * domain constraint means this can never shadow a portal-host route. API,
 * built assets, admin e-mail links and the health check keep their own routes.
 */
Route::domain(Portal::Admin->host())
    ->get('/{path?}', AdminSpaController::class)
    ->where('path', '^(?!api/|admin-spa/|admin/|up$|storage/)(?!.*\.[A-Za-z0-9]{1,8}$).*$') // file-like paths (x.js, x.css) get a real 404
    ->name('admin.spa');
