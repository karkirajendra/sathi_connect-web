<?php

declare(strict_types=1);

use App\Enums\Auth\Portal;
use App\Http\Controllers\Web\Admin\AdminSpaController;
use App\Http\Controllers\Web\Auth\EmailVerificationLinkController;
use App\Http\Controllers\Web\Auth\ImpersonationLinkController;
use App\Http\Controllers\Web\Auth\ResetPasswordPageController;
use App\Http\Controllers\Web\Chat\ChatPageController;
use App\Http\Controllers\Web\Notification\DigestUnsubscribeController;
use App\Http\Controllers\Web\PortalPageController;
use Illuminate\Support\Facades\Route;

/*
 * E-mail link routes (blueprint §14.2). Each lives on its own portal host.
 * Verification links are signed over the RELATIVE path (`signed:relative`).
 */
Route::middleware('portal:user')->name('user.')->group(function (): void {
    Route::get('/reset-password/{token}', ResetPasswordPageController::class)->name('password.reset');
    Route::get('/email/verify/{id}/{hash}', EmailVerificationLinkController::class)
        ->whereNumber('id')->middleware(['signed:relative', 'throttle:6,1'])->name('verification.verify');
    Route::get('/impersonate/{token}', ImpersonationLinkController::class)
        ->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:6,1')->name('impersonate');
    Route::get('/digest/unsubscribe/{user}', DigestUnsubscribeController::class)
        ->whereNumber('user')->middleware(['signed:relative', 'throttle:6,1'])->name('digest.unsubscribe');
});

Route::middleware('portal:admin')->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/reset-password/{token}', ResetPasswordPageController::class)->name('password.reset');
    Route::get('/email/verify/{id}/{hash}', EmailVerificationLinkController::class)
        ->whereNumber('id')->middleware(['signed:relative', 'throttle:6,1'])->name('verification.verify');
});

/*
 * Public website + user portal pages (blueprint §24–25), USER host only, so
 * they can never shadow the admin SPA's routes. Each page is an Inertia shell
 * that loads its data from the JSON API; `page:*` only steers the browser to
 * the right screen (login → verify email → onboarding) — the API enforces.
 */
Route::domain(Portal::User->host())->middleware('portal:user')->group(function (): void {
    $page = static fn (string $uri, string $component, string $access, ?string $name = null) => Route::get($uri, PortalPageController::class)
        ->defaults('component', $component)
        ->middleware("page:{$access}")
        ->name($name ?? 'page.'.str_replace('/', '.', $component));

    // Public website (open to everyone).
    $page('/', 'public/Home', 'any', 'home');
    $page('/about', 'public/About', 'any');
    $page('/safety', 'public/Safety', 'any');
    $page('/privacy', 'public/Privacy', 'any');
    $page('/terms', 'public/Terms', 'any');
    // Website CMS (content is fetched from /api/v1/public/cms by the page).
    $slug = '[a-z0-9]+(?:-[a-z0-9]+)*';
    $page('/pages/{slug}', 'public/cms/Page', 'any')->where('slug', $slug);
    $page('/blog', 'public/cms/Posts', 'any');
    $page('/blog/{slug}', 'public/cms/Post', 'any')->where('slug', $slug);
    $page('/news', 'public/cms/Posts', 'any', 'page.public.cms.news');
    $page('/news/{slug}', 'public/cms/Post', 'any', 'page.public.cms.news.show')->where('slug', $slug);
    $page('/faqs', 'public/cms/Faqs', 'any');
    $page('/gallery', 'public/cms/Gallery', 'any');
    $page('/notices', 'public/cms/Notices', 'any');
    $page('/notices/{slug}', 'public/cms/Notice', 'any')->where('slug', $slug);
    $page('/contact', 'public/cms/Contact', 'any');
    $page('/trip/{token}', 'public/TripShare', 'any')->where('token', '[A-Za-z0-9]{40}');

    // Authentication screens.
    $page('/login', 'public/auth/Login', 'guest', 'login');
    $page('/register', 'public/auth/Register', 'guest', 'register');
    $page('/forgot-password', 'public/auth/ForgotPassword', 'guest');
    $page('/mfa/challenge', 'public/auth/MfaChallenge', 'guest');
    $page('/email/verify', 'public/auth/VerifyEmail', 'auth', 'verification.notice');

    // User portal. `identity` pages (hosting, rides, people, connections, requests,
    // messages) open only after staff approve the member's identity documents.
    Route::redirect('/app', '/app/dashboard');
    $page('/app/onboarding', 'user/Onboarding', 'verified');
    $page('/app/dashboard', 'user/Dashboard', 'member');
    $page('/app/verification', 'user/Verification', 'member', 'user.verification');
    $page('/app/explore', 'user/activity/Explore', 'member');
    $page('/app/activities/create', 'user/activity/Create', 'identity');
    $page('/app/activities/{id}', 'user/activity/Show', 'member')->whereNumber('id');
    $page('/app/activities/{id}/edit', 'user/activity/Edit', 'identity')->whereNumber('id');
    $page('/app/activities/{id}/manage', 'user/activity/Manage', 'identity')->whereNumber('id');
    $page('/app/activities/{id}/expenses', 'user/expense/Index', 'identity')->whereNumber('id');
    $page('/app/my-activities', 'user/activity/Mine', 'identity');
    $page('/app/rides', 'user/ride/Search', 'identity');
    $page('/app/rides/create', 'user/ride/Create', 'identity');
    $page('/app/rides/{id}', 'user/ride/Show', 'identity')->whereNumber('id');
    $page('/app/rides/{id}/edit', 'user/ride/Edit', 'identity')->whereNumber('id');
    $page('/app/rides/{id}/manage', 'user/ride/Manage', 'identity')->whereNumber('id');
    $page('/app/my-rides', 'user/ride/Mine', 'identity');
    $page('/app/find-sathi', 'user/social/Discover', 'identity');
    $page('/app/people/{id}', 'user/social/Profile', 'identity')->whereNumber('id');
    $page('/app/connections', 'user/social/Connections', 'identity');
    $page('/app/requests', 'user/Requests', 'identity');
    $page('/app/notifications', 'user/Notifications', 'member');
    $page('/app/reports', 'user/safety/Reports', 'member');
    $page('/app/settings/profile', 'user/settings/Profile', 'member');
    $page('/app/settings/availability', 'user/settings/Availability', 'member');
    $page('/app/settings/security', 'user/settings/Security', 'member');
    $page('/app/settings/privacy', 'user/settings/Privacy', 'member');
    $page('/app/settings/notifications', 'user/settings/Notifications', 'member');

    // Messages (real-time chat page).
    Route::get('/app/messages', ChatPageController::class)->middleware('page:identity')->name('user.chat');
    Route::get('/app/messages/{conversation}', static fn (int $conversation) => redirect('/app/messages?conversation='.$conversation))
        ->whereNumber('conversation')->middleware('page:identity');
    Route::redirect('/chat', '/app/messages');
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
