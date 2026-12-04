<?php

declare(strict_types=1);

/*
 * /api/v1/admin — administrator JSON API on the admin host (web + portal:admin).
 * No registration route exists. Feature endpoints (Phase 7) go behind
 * `portal.auth` + `admin.permission:...`.
 */

use App\Enums\Cms\MenuLocation;
use App\Http\Controllers\Api\V1\Admin\AccessAdminController;
use App\Http\Controllers\Api\V1\Admin\ActivityAdminController;
use App\Http\Controllers\Api\V1\Admin\CatalogAdminController;
use App\Http\Controllers\Api\V1\Admin\IdentityAdminController;
use App\Http\Controllers\Api\V1\Admin\InsightController;
use App\Http\Controllers\Api\V1\Admin\MatchingAdminController;
use App\Http\Controllers\Api\V1\Admin\MemberAccessController;
use App\Http\Controllers\Api\V1\Admin\MemberAccountController;
use App\Http\Controllers\Api\V1\Admin\ProfileController;
use App\Http\Controllers\Api\V1\Admin\ReportAdminController;
use App\Http\Controllers\Api\V1\Admin\UserAdminController;
use App\Http\Controllers\Api\V1\Cms\CmsAdminController;
use App\Http\Controllers\Api\V1\Cms\CmsContentAdminController;
use App\Http\Controllers\Api\V1\Cms\SiteSettingAdminController;
use App\Http\Controllers\Api\V1\Geo\PlaceSearchController;
use App\Http\Controllers\Api\V1\Notification\NotificationController;
use App\Support\Cms\CmsModule;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->name('auth.')->group(function (): void {
    require __DIR__.'/auth.php';
});

Route::middleware('portal.auth')->group(function (): void {
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])->whereUuid('notification')->name('notifications.read');

    // Map search box for placing catalog meeting points and the default map view.
    Route::get('geo/places', [PlaceSearchController::class, 'staff'])->middleware(['admin.permission:catalog.view', 'throttle:places'])->name('geo.places');

    /*
     * Phase 7 — administration (blueprint §22.2). Every route: admin guard,
     * mandatory MFA, fresh session checks (portal.auth) + a named permission.
     * Staff password changes and the read-only "view as member" exist by owner
     * decision (2026-12-04, deviations D6/D7); there is still no chat browsing and
     * no DELETE of referenced catalog rows.
     */
    Route::get('dashboard', [InsightController::class, 'dashboard'])->name('dashboard');
    Route::get('profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::patch('profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('profile/avatar', [ProfileController::class, 'storeAvatar'])->middleware('throttle:sensitive')->name('profile.avatar.store');
    Route::delete('profile/avatar', [ProfileController::class, 'destroyAvatar'])->name('profile.avatar.destroy');

    Route::middleware('admin.permission:users.view')->group(function (): void {
        Route::get('users', [UserAdminController::class, 'index'])->name('users.index');
        Route::get('users/{user}', [UserAdminController::class, 'show'])->whereNumber('user')->name('users.show');
        Route::get('analytics', [InsightController::class, 'analytics'])->name('analytics');
    });
    // Identity verification review (owner decision 2026-12-03); reads and decisions are audited.
    Route::middleware('admin.permission:identity.review')->group(function (): void {
        Route::get('identity-verifications', [IdentityAdminController::class, 'index'])->name('identity.index');
        Route::get('identity-verifications/{verification}', [IdentityAdminController::class, 'show'])->whereNumber('verification')->name('identity.show');
        Route::get('identity-verifications/{verification}/files/{file}', [IdentityAdminController::class, 'file'])->whereNumber(['verification', 'file'])->name('identity.file');
        Route::post('identity-verifications/{verification}/approve', [IdentityAdminController::class, 'approve'])->whereNumber('verification')->name('identity.approve');
        Route::post('identity-verifications/{verification}/reject', [IdentityAdminController::class, 'reject'])->whereNumber('verification')->name('identity.reject');
        Route::get('users/{user}/identity-verifications', [IdentityAdminController::class, 'history'])->whereNumber('user')->name('users.identity');
    });

    Route::middleware('admin.permission:settings.manage')->prefix('site-settings')->name('site-settings.')->group(function (): void {
        Route::get('/', [SiteSettingAdminController::class, 'show'])->name('show');
        Route::put('/', [SiteSettingAdminController::class, 'update'])->name('update');
        Route::post('images/{slot}', [SiteSettingAdminController::class, 'uploadImage'])->whereIn('slot', ['logo', 'footer_logo', 'favicon'])->middleware('throttle:sensitive')->name('images.store');
        Route::delete('images/{slot}', [SiteSettingAdminController::class, 'removeImage'])->whereIn('slot', ['logo', 'footer_logo', 'favicon'])->name('images.destroy');
    });

    // Website CMS (`cms.manage`): generic modules + menus, media library, enquiries.
    Route::middleware('admin.permission:cms.manage')->prefix('cms')->name('cms.')->group(function (): void {
        $modules = array_column(CmsModule::cases(), 'value');
        Route::get('menus', [CmsAdminController::class, 'menus'])->name('menus.index');
        Route::put('menus/{location}', [CmsAdminController::class, 'updateMenu'])->whereIn('location', array_column(MenuLocation::cases(), 'value'))->name('menus.update');
        Route::get('media', [CmsAdminController::class, 'media'])->name('media.index');
        Route::post('media', [CmsAdminController::class, 'uploadMedia'])->middleware('throttle:sensitive')->name('media.store');
        Route::put('media/{media}', [CmsAdminController::class, 'updateMedia'])->whereNumber('media')->name('media.update');
        Route::delete('media/{media}', [CmsAdminController::class, 'deleteMedia'])->whereNumber('media')->name('media.destroy');
        Route::get('enquiries', [CmsAdminController::class, 'enquiries'])->name('enquiries.index');
        Route::get('enquiries/{enquiry}', [CmsAdminController::class, 'enquiry'])->whereNumber('enquiry')->name('enquiries.show');
        Route::post('enquiries/{enquiry}/reply', [CmsAdminController::class, 'replyEnquiry'])->whereNumber('enquiry')->middleware('throttle:sensitive')->name('enquiries.reply');
        Route::post('enquiries/{enquiry}/status', [CmsAdminController::class, 'enquiryStatus'])->whereNumber('enquiry')->name('enquiries.status');
        Route::delete('enquiries/{enquiry}', [CmsAdminController::class, 'deleteEnquiry'])->whereNumber('enquiry')->name('enquiries.destroy');

        Route::get('{module}', [CmsContentAdminController::class, 'index'])->whereIn('module', $modules)->name('content.index');
        Route::post('{module}', [CmsContentAdminController::class, 'store'])->whereIn('module', $modules)->name('content.store');
        Route::get('{module}/{id}', [CmsContentAdminController::class, 'show'])->whereIn('module', $modules)->whereNumber('id')->name('content.show');
        Route::post('{module}/{id}', [CmsContentAdminController::class, 'update'])->whereIn('module', $modules)->whereNumber('id')->name('content.update');
        Route::delete('{module}/{id}', [CmsContentAdminController::class, 'destroy'])->whereIn('module', $modules)->whereNumber('id')->name('content.destroy');
    });

    // Member account access (owner decision 2026-12-04): fresh MFA + reason + audit.
    Route::middleware(['admin.permission:users.manage', 'throttle:sensitive'])->group(function (): void {
        Route::post('users', [MemberAccountController::class, 'store'])->name('users.store');
        Route::patch('users/{user}', [MemberAccountController::class, 'update'])->whereNumber('user')->name('users.update');
        Route::delete('users/{user}', [MemberAccountController::class, 'destroy'])->whereNumber('user')->name('users.destroy');
    });
    Route::post('users/{user}/password', [MemberAccessController::class, 'password'])->whereNumber('user')
        ->middleware(['admin.permission:users.password', 'throttle:sensitive'])->name('users.password');
    Route::post('users/{user}/impersonate', [MemberAccessController::class, 'impersonate'])->whereNumber('user')
        ->middleware(['admin.permission:users.impersonate', 'throttle:sensitive'])->name('users.impersonate');

    Route::middleware('admin.permission:users.suspend')->group(function (): void {
        Route::post('users/{user}/suspend', [UserAdminController::class, 'suspend'])->whereNumber('user')->name('users.suspend');
        Route::post('users/{user}/restore', [UserAdminController::class, 'restore'])->whereNumber('user')->name('users.restore');
    });

    Route::middleware('admin.permission:activities.moderate')->group(function (): void {
        Route::get('activities', [ActivityAdminController::class, 'index'])->name('activities.index');
        Route::get('activities/{activity}', [ActivityAdminController::class, 'show'])->whereNumber('activity')->name('activities.show');
        Route::post('activities/{activity}/cancel', [ActivityAdminController::class, 'cancel'])->whereNumber('activity')->name('activities.cancel');
        Route::get('rides', [ActivityAdminController::class, 'rides'])->name('rides.index');
        Route::get('rides/{ride}', [ActivityAdminController::class, 'showRide'])->whereNumber('ride')->name('rides.show');
        Route::get('reviews', [ReportAdminController::class, 'reviewIndex'])->name('reviews.index');
        Route::post('reviews/{review}/hide', [ReportAdminController::class, 'hideReview'])->whereNumber('review')->name('reviews.hide');
        Route::post('reviews/{review}/restore', [ReportAdminController::class, 'restoreReview'])->whereNumber('review')->name('reviews.restore');
    });

    Route::middleware('admin.permission:reports.manage')->group(function (): void {
        Route::get('reports', [ReportAdminController::class, 'index'])->name('reports.index');
        Route::get('reports/{report}', [ReportAdminController::class, 'show'])->whereNumber('report')->name('reports.show');
        Route::post('reports/{report}/assign', [ReportAdminController::class, 'assign'])->whereNumber('report')->name('reports.assign');
        Route::post('reports/{report}/start-review', [ReportAdminController::class, 'startReview'])->whereNumber('report')->name('reports.start-review');
        Route::get('reports/{report}/evidence', [ReportAdminController::class, 'evidence'])->whereNumber('report')->name('reports.evidence');
        Route::post('reports/{report}/resolve', [ReportAdminController::class, 'resolve'])->whereNumber('report')->name('reports.resolve');
        Route::post('reports/{report}/dismiss', [ReportAdminController::class, 'dismiss'])->whereNumber('report')->name('reports.dismiss');
        Route::get('moderation-actions', [ReportAdminController::class, 'moderationActions'])->name('moderation-actions.index');
    });

    Route::prefix('catalog/{catalog}')->whereIn('catalog', ['categories', 'interests', 'locations'])->name('catalog.')->group(function (): void {
        Route::get('/', [CatalogAdminController::class, 'index'])->middleware('admin.permission:catalog.view')->name('index');
        Route::middleware('admin.permission:catalog.manage')->group(function (): void {
            Route::post('/', [CatalogAdminController::class, 'store'])->name('store');
            Route::patch('{id}', [CatalogAdminController::class, 'update'])->whereNumber('id')->name('update');
            Route::post('{id}/archive', [CatalogAdminController::class, 'archive'])->whereNumber('id')->name('archive');
            Route::post('{id}/restore', [CatalogAdminController::class, 'restore'])->whereNumber('id')->name('restore');
        });
    });

    Route::get('matching-settings', [MatchingAdminController::class, 'index'])->middleware('admin.permission:matching.view')->name('matching.index');
    Route::get('matching-settings/{setting}', [MatchingAdminController::class, 'show'])->whereNumber('setting')->middleware('admin.permission:matching.view')->name('matching.show');
    Route::middleware('admin.permission:matching.manage')->group(function (): void {
        Route::post('matching-settings', [MatchingAdminController::class, 'store'])->name('matching.store');
        Route::post('matching-settings/{setting}/activate', [MatchingAdminController::class, 'activate'])->whereNumber('setting')->name('matching.activate');
    });

    Route::middleware('admin.permission:admins.manage')->prefix('admins')->name('admins.')->group(function (): void {
        Route::get('/', [AccessAdminController::class, 'staffIndex'])->name('index');
        Route::post('/', [AccessAdminController::class, 'staffStore'])->middleware('throttle:sensitive')->name('store');
        Route::get('{admin}', [AccessAdminController::class, 'staffShow'])->whereNumber('admin')->name('show');
        Route::patch('{admin}', [AccessAdminController::class, 'staffUpdate'])->whereNumber('admin')->name('update');
        Route::post('{admin}/suspend', [AccessAdminController::class, 'staffSuspend'])->whereNumber('admin')->name('suspend');
        Route::post('{admin}/restore', [AccessAdminController::class, 'staffRestore'])->whereNumber('admin')->name('restore');
        Route::post('{admin}/reset-mfa', [AccessAdminController::class, 'staffResetMfa'])->whereNumber('admin')->name('reset-mfa');
    });
    Route::middleware('admin.permission:roles.manage')->group(function (): void {
        Route::put('admins/{admin}/roles', [AccessAdminController::class, 'staffRoles'])->whereNumber('admin')->name('admins.roles');
        Route::get('roles', [AccessAdminController::class, 'roleIndex'])->name('roles.index');
        Route::post('roles', [AccessAdminController::class, 'roleStore'])->name('roles.store');
        Route::patch('roles/{role}', [AccessAdminController::class, 'roleUpdate'])->whereNumber('role')->name('roles.update');
        Route::post('roles/{role}/archive', [AccessAdminController::class, 'roleArchive'])->whereNumber('role')->name('roles.archive');
        Route::post('roles/{role}/restore', [AccessAdminController::class, 'roleRestore'])->whereNumber('role')->name('roles.restore');
        Route::get('permissions', [AccessAdminController::class, 'permissions'])->name('permissions.index');
    });

    Route::get('audit-logs', [InsightController::class, 'audit'])->middleware('admin.permission:audit.view')->name('audit.index');
});
