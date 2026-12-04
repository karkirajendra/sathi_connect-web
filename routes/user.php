<?php

declare(strict_types=1);

/*
 * /api/v1/user — public-user JSON API on the portal host (web + portal:user).
 * Feature endpoints (Phase 3+) go below, behind `portal.auth` (+ `portal.verified`).
 */

use App\Http\Controllers\Api\V1\Activity\ActivityController;
use App\Http\Controllers\Api\V1\Activity\MembershipController;
use App\Http\Controllers\Api\V1\Activity\PhotoController;
use App\Http\Controllers\Api\V1\Activity\PlanRepeatController;
use App\Http\Controllers\Api\V1\Activity\PollController;
use App\Http\Controllers\Api\V1\Activity\WaitlistController;
use App\Http\Controllers\Api\V1\Auth\MfaController;
use App\Http\Controllers\Api\V1\Auth\RegisterController;
use App\Http\Controllers\Api\V1\Chat\ConversationController;
use App\Http\Controllers\Api\V1\Expense\ExpenseController;
use App\Http\Controllers\Api\V1\Geo\PlaceSearchController;
use App\Http\Controllers\Api\V1\Identity\IdentityVerificationController;
use App\Http\Controllers\Api\V1\Matching\RecommendationController;
use App\Http\Controllers\Api\V1\Notification\NotificationController;
use App\Http\Controllers\Api\V1\Notification\NotificationPreferenceController;
use App\Http\Controllers\Api\V1\Push\PushSubscriptionController;
use App\Http\Controllers\Api\V1\Ride\ReservationController;
use App\Http\Controllers\Api\V1\Ride\RideAlertController;
use App\Http\Controllers\Api\V1\Ride\RideController;
use App\Http\Controllers\Api\V1\Ride\RideSeriesController;
use App\Http\Controllers\Api\V1\Ride\RideStatusController;
use App\Http\Controllers\Api\V1\Ride\TripShareController;
use App\Http\Controllers\Api\V1\Safety\SafetyController;
use App\Http\Controllers\Api\V1\User\AvailabilityController;
use App\Http\Controllers\Api\V1\User\BlockController;
use App\Http\Controllers\Api\V1\User\ConnectionController;
use App\Http\Controllers\Api\V1\User\DashboardController;
use App\Http\Controllers\Api\V1\User\ImpersonationController;
use App\Http\Controllers\Api\V1\User\PeopleController;
use App\Http\Controllers\Api\V1\User\ProfileController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->name('auth.')->group(function (): void {
    Route::post('register', RegisterController::class)->middleware('throttle:register')->name('register');

    require __DIR__.'/auth.php';

    // Users may disable optional MFA; admins cannot (route absent on admin API).
    Route::delete('mfa', [MfaController::class, 'disable'])->middleware(['portal.auth', 'throttle:sensitive'])->name('mfa.disable');
});

/*
 * Phase 3 — profile, availability, discovery, connections, blocks (blueprint §15).
 * Profile completion works before adult confirmation; everything else needs
 * an active, verified, adult-confirmed identity.
 */
Route::middleware(['portal.auth', 'portal.verified'])->group(function (): void {
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])->whereUuid('notification')->name('notifications.read');

    Route::get('profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::get('geo/places', [PlaceSearchController::class, 'member'])->middleware('throttle:places')->name('geo.places');
    Route::patch('profile', [ProfileController::class, 'update'])->name('profile.update');

    Route::middleware('user.adult')->group(function (): void {
        Route::get('dashboard', DashboardController::class)->name('dashboard');

        // Identity verification (owner decision 2026-12-03). Available before approval;
        // `user.identity` below gates hosting, joining, rides, connecting and messaging.
        Route::get('identity-verification', [IdentityVerificationController::class, 'show'])->name('identity.show');
        Route::post('identity-verification', [IdentityVerificationController::class, 'store'])->middleware('throttle:sensitive')->name('identity.store');
        Route::get('identity-verification/files/{file}', [IdentityVerificationController::class, 'file'])->whereNumber('file')->name('identity.file');

        Route::post('profile/avatar', [ProfileController::class, 'storeAvatar'])->middleware('throttle:sensitive')->name('profile.avatar.store');
        Route::delete('profile/avatar', [ProfileController::class, 'destroyAvatar'])->name('profile.avatar.destroy');
        Route::put('profile/interests', [ProfileController::class, 'interests'])->name('profile.interests');
        Route::put('profile/categories', [ProfileController::class, 'categories'])->name('profile.categories');
        Route::patch('profile/privacy', [ProfileController::class, 'privacy'])->name('profile.privacy');
        Route::get('profile/availability', [AvailabilityController::class, 'index'])->name('profile.availability.index');
        Route::put('profile/availability', [AvailabilityController::class, 'replace'])->name('profile.availability.replace');
        Route::post('profile/close-account', [ProfileController::class, 'close'])->middleware('throttle:sensitive')->name('profile.close');

        // Discovery of people and rides, connections and conversations are hidden until identity approval.
        Route::middleware(['user.identity', 'throttle:discovery'])->group(function (): void {
            Route::get('people', [PeopleController::class, 'index'])->name('people.index');
            Route::get('people/{user}', [PeopleController::class, 'show'])->whereNumber('user')->name('people.show');
        });

        // Phase 5 — ranked, explained recommendations (blueprint §18–§19).
        Route::middleware('throttle:discovery')->prefix('recommendations')->name('recommendations.')->group(function (): void {
            Route::get('people', [RecommendationController::class, 'people'])->middleware('user.identity')->name('people');
            Route::get('met', [RecommendationController::class, 'met'])->middleware('user.identity')->name('met');
            Route::get('activities', [RecommendationController::class, 'activities'])->name('activities');
            Route::get('rides', [RecommendationController::class, 'rides'])->middleware('user.identity')->name('rides');
        });

        Route::get('connections', [ConnectionController::class, 'index'])->middleware('user.identity')->name('connections.index');
        Route::post('connections', [ConnectionController::class, 'store'])->middleware(['user.identity', 'throttle:requests'])->name('connections.store');
        Route::post('connections/{connection}/accept', [ConnectionController::class, 'accept'])->middleware('user.identity')->name('connections.accept');
        Route::post('connections/{connection}/reject', [ConnectionController::class, 'reject'])->name('connections.reject');
        Route::post('connections/{connection}/cancel', [ConnectionController::class, 'cancel'])->name('connections.cancel');
        Route::post('connections/{connection}/disconnect', [ConnectionController::class, 'disconnect'])->name('connections.disconnect');

        // Phase 4 — activities, trips, rides (blueprint §17). Static paths before parameters.
        Route::get('activities', [ActivityController::class, 'index'])->middleware('throttle:discovery')->name('activities.index');
        Route::get('activities/mine', [ActivityController::class, 'mine'])->name('activities.mine');
        Route::post('activities', [ActivityController::class, 'store'])->middleware(['user.identity', 'throttle:requests'])->name('activities.store');
        Route::get('join-requests', [MembershipController::class, 'mine'])->name('join-requests.index');

        Route::prefix('activities/{activity}')->whereNumber('activity')->name('activities.')->group(function (): void {
            Route::get('/', [ActivityController::class, 'show'])->name('show');
            Route::patch('/', [ActivityController::class, 'update'])->name('update');
            Route::put('itinerary', [ActivityController::class, 'itinerary'])->name('itinerary');
            Route::post('publish', [ActivityController::class, 'publish'])->middleware('user.identity')->name('publish');
            Route::post('cancel', [ActivityController::class, 'cancel'])->name('cancel');
            Route::post('complete', [ActivityController::class, 'complete'])->name('complete');
            Route::get('members', [MembershipController::class, 'members'])->name('members');
            Route::get('requests', [MembershipController::class, 'requests'])->name('requests.index');
            Route::post('requests', [MembershipController::class, 'join'])->middleware(['user.identity', 'throttle:requests'])->name('requests.store');
            Route::post('requests/{joinRequest}/accept', [MembershipController::class, 'accept'])->whereNumber('joinRequest')->name('requests.accept');
            Route::post('requests/{joinRequest}/reject', [MembershipController::class, 'reject'])->whereNumber('joinRequest')->name('requests.reject');
            Route::post('requests/{joinRequest}/cancel', [MembershipController::class, 'cancel'])->whereNumber('joinRequest')->name('requests.cancel');
            Route::post('leave', [MembershipController::class, 'leave'])->name('leave');
            Route::post('waitlist', [WaitlistController::class, 'store'])->middleware(['user.identity', 'throttle:requests'])->name('waitlist.store');
            Route::delete('waitlist', [WaitlistController::class, 'destroy'])->name('waitlist.destroy');
            Route::get('polls', [PollController::class, 'index'])->name('polls.index');
            Route::post('polls', [PollController::class, 'store'])->middleware('throttle:requests')->name('polls.store');
            Route::post('polls/{poll}/vote', [PollController::class, 'vote'])->whereNumber('poll')->name('polls.vote');
            Route::post('polls/{poll}/close', [PollController::class, 'close'])->whereNumber('poll')->name('polls.close');
            Route::get('photos', [PhotoController::class, 'index'])->name('photos.index');
            Route::post('photos', [PhotoController::class, 'store'])->middleware('throttle:requests')->name('photos.store');
            Route::get('photos/{photo}/{size}', [PhotoController::class, 'show'])->whereNumber('photo')->whereIn('size', ['thumb', 'full'])->name('photos.show');
            Route::delete('photos/{photo}', [PhotoController::class, 'destroy'])->whereNumber('photo')->name('photos.destroy');
            Route::post('repeat', [PlanRepeatController::class, 'store'])->middleware(['user.identity', 'throttle:requests'])->name('repeat');
            Route::post('members/{user}/remove', [MembershipController::class, 'remove'])->whereNumber('user')->name('members.remove');
        });

        Route::get('rides', [RideController::class, 'index'])->middleware(['user.identity', 'throttle:discovery'])->name('rides.index');
        Route::get('rides/reservations/mine', [ReservationController::class, 'mine'])->name('rides.reservations.mine');
        Route::get('rides/alerts', [RideAlertController::class, 'index'])->middleware('user.identity')->name('rides.alerts.index');
        Route::post('rides/alerts', [RideAlertController::class, 'store'])->middleware(['user.identity', 'throttle:requests'])->name('rides.alerts.store');
        Route::delete('rides/alerts/{alert}', [RideAlertController::class, 'destroy'])->whereNumber('alert')->name('rides.alerts.destroy');
        Route::post('rides', [RideController::class, 'store'])->middleware(['user.identity', 'throttle:requests'])->name('rides.store');
        Route::get('rides/series', [RideSeriesController::class, 'index'])->name('rides.series.index');
        Route::post('rides/series', [RideSeriesController::class, 'store'])->middleware(['user.identity', 'throttle:requests'])->name('rides.series.store');
        Route::post('rides/series/{series}/stop', [RideSeriesController::class, 'stop'])->whereNumber('series')->name('rides.series.stop');
        Route::prefix('rides/{ride}')->whereNumber('ride')->name('rides.')->group(function (): void {
            Route::get('/', [RideController::class, 'show'])->name('show');
            Route::patch('/', [RideController::class, 'update'])->name('update');
            Route::post('requests', [ReservationController::class, 'store'])->middleware(['user.identity', 'throttle:requests'])->name('requests.store');
            Route::get('reservations', [ReservationController::class, 'index'])->name('reservations.index');
            Route::get('status', [RideStatusController::class, 'index'])->name('status.index');
            Route::post('share', [TripShareController::class, 'store'])->middleware('throttle:requests')->name('share.store');
            Route::delete('share', [TripShareController::class, 'destroy'])->name('share.destroy');
            Route::post('status', [RideStatusController::class, 'store'])->middleware('throttle:requests')->name('status.store');
        });

        // Phase 6 — messaging and notifications (blueprint §21). No create/add-member endpoints by design.
        Route::get('conversations', [ConversationController::class, 'index'])->middleware('user.identity')->name('conversations.index');
        Route::prefix('conversations/{conversation}')->whereNumber('conversation')->name('conversations.')->group(function (): void {
            Route::get('/', [ConversationController::class, 'show'])->name('show');
            Route::get('messages', [ConversationController::class, 'messages'])->name('messages.index');
            Route::post('messages', [ConversationController::class, 'send'])->middleware(['user.identity', 'throttle:messages'])->name('messages.store');
            Route::post('read', [ConversationController::class, 'read'])->name('read');
            Route::delete('messages/{message}', [ConversationController::class, 'destroy'])->whereNumber('message')->name('messages.destroy');
        });

        // Leave a staff view (the only write a staff view may make).
        Route::post('impersonation/exit', [ImpersonationController::class, 'exit'])->name('impersonation.exit');

        // Browser push notifications for this member's browsers/devices (opt-in per browser).
        Route::get('notification-preferences', [NotificationPreferenceController::class, 'show'])->name('notification-preferences.show');
        Route::put('notification-preferences', [NotificationPreferenceController::class, 'update'])->name('notification-preferences.update');
        Route::prefix('push')->name('push.')->group(function (): void {
            Route::get('/', [PushSubscriptionController::class, 'show'])->name('show');
            Route::post('subscriptions', [PushSubscriptionController::class, 'store'])->middleware('throttle:push')->name('subscriptions.store');
            Route::post('subscriptions/remove', [PushSubscriptionController::class, 'destroy'])->name('subscriptions.destroy');
            Route::delete('devices/{device}', [PushSubscriptionController::class, 'destroyDevice'])->whereNumber('device')->name('devices.destroy');
            Route::post('test', [PushSubscriptionController::class, 'test'])->middleware('throttle:push')->name('test');
        });

        // Phase 7 — reports and reviews (blueprint §22.1).
        Route::post('reports', [SafetyController::class, 'report'])->middleware('throttle:reports')->name('reports.store');
        Route::get('reports', [SafetyController::class, 'myReports'])->name('reports.index');
        Route::get('reports/{report}', [SafetyController::class, 'showReport'])->whereNumber('report')->name('reports.show');
        Route::post('activities/{activity}/reviews', [SafetyController::class, 'review'])->whereNumber('activity')->middleware('throttle:requests')->name('activities.reviews.store');
        Route::get('people/{user}/reviews', [SafetyController::class, 'personReviews'])->whereNumber('user')->name('people.reviews');

        // Phase 7B (optional) — trip expense ledger and A6 settlement suggestions. Records only; no payments.
        Route::prefix('activities/{activity}')->whereNumber('activity')->name('activities.')->group(function (): void {
            Route::get('expenses', [ExpenseController::class, 'index'])->name('expenses.index');
            Route::post('expenses', [ExpenseController::class, 'store'])->middleware('throttle:requests')->name('expenses.store');
            Route::post('expenses/{expense}/void', [ExpenseController::class, 'void'])->whereNumber('expense')->name('expenses.void');
            Route::get('settlement-suggestions', [ExpenseController::class, 'suggestions'])->name('settlements.suggestions');
            Route::get('settlements', [ExpenseController::class, 'settlements'])->name('settlements.index');
            Route::post('settlements', [ExpenseController::class, 'propose'])->middleware('throttle:requests')->name('settlements.store');
            Route::post('settlements/{settlement}/confirm', [ExpenseController::class, 'confirm'])->whereNumber('settlement')->name('settlements.confirm');
            Route::post('settlements/{settlement}/cancel', [ExpenseController::class, 'cancel'])->whereNumber('settlement')->name('settlements.cancel');
        });

        Route::get('blocks', [BlockController::class, 'index'])->name('blocks.index');
        Route::post('blocks', [BlockController::class, 'store'])->middleware('throttle:requests')->name('blocks.store');
        Route::delete('blocks/{user}', [BlockController::class, 'destroy'])->whereNumber('user')->name('blocks.destroy');
    });
});
