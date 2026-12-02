<?php

declare(strict_types=1);

/*
 * /api/v1/admin — administrator JSON API on the admin host (web + portal:admin).
 * No registration route exists. Feature endpoints (Phase 7) go behind
 * `portal.auth` + `admin.permission:...`.
 */

use App\Http\Controllers\Api\V1\Notification\NotificationController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->name('auth.')->group(function (): void {
    require __DIR__.'/auth.php';
});

Route::middleware('portal.auth')->group(function (): void {
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])->whereUuid('notification')->name('notifications.read');
});
