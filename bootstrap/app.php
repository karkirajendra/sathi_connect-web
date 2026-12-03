<?php

declare(strict_types=1);

use App\Enums\Auth\Portal;
use App\Exceptions\ApiException;
use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\AuthenticatePortal;
use App\Http\Middleware\EnsureAdminPermission;
use App\Http\Middleware\EnsureAdultConfirmed;
use App\Http\Middleware\EnsureEmailIsVerified;
use App\Http\Middleware\EnsureIdentityVerified;
use App\Http\Middleware\EnsurePortal;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\PortalPageAccess;
use App\Http\Middleware\PreventRequestForgery;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\UsePortalSessionCookie;
use App\Support\Http\ApiExceptionRenderer;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery as FrameworkPreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::middleware(['web', 'portal:user'])->prefix('api/v1/public')->name('public.')
                ->group(base_path('routes/public.php'));
            // Versioned same-origin JSON APIs on the SESSION (web) stack: cookies + CSRF.
            Route::middleware(['web', 'portal:user'])->prefix('api/v1/user')->name('user.')
                ->group(base_path('routes/user.php'));
            Route::middleware(['web', 'portal:admin'])->prefix('api/v1/admin')->name('admin.')
                ->group(base_path('routes/admin.php'));
        },
    )
    // Private-channel auth ONLY for authenticated public users on the portal
    // host: /api/v1/user/broadcasting/auth (blueprint §20.1). No admin subscriber.
    ->withBroadcasting(__DIR__.'/../routes/channels.php', [
        'prefix' => 'api/v1/user',
        'middleware' => ['web', 'portal:user', 'portal.auth', 'portal.verified', 'throttle:discovery'],
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(AssignRequestId::class);
        $middleware->append(SecurityHeaders::class);
        $middleware->web(prepend: [UsePortalSessionCookie::class], replace: [
            FrameworkPreventRequestForgery::class => PreventRequestForgery::class,
        ]);
        $middleware->web(append: [HandleInertiaRequests::class]);
        $middleware->alias([
            'portal' => EnsurePortal::class,
            'portal.auth' => AuthenticatePortal::class,
            'portal.verified' => EnsureEmailIsVerified::class,
            'admin.permission' => EnsureAdminPermission::class,
            'user.adult' => EnsureAdultConfirmed::class,
            'user.identity' => EnsureIdentityVerified::class,
            'page' => PortalPageAccess::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReport(ApiException::class);
        $exceptions->render(new ApiExceptionRenderer);
        // Tampered/expired e-mail links on the user portal get the friendly status page, not a bare 403.
        $exceptions->render(function (InvalidSignatureException $e, Request $request) {
            if ($request->expectsJson() || $request->attributes->get(Portal::REQUEST_ATTRIBUTE) !== Portal::User) {
                return null;
            }

            return Inertia::render('public/auth/LinkStatus', [
                'state' => 'invalid',
                'title' => 'Link not valid',
                'message' => 'This link has expired or was changed. Request a new one from your account.',
            ])->toResponse($request)->setStatusCode(403);
        });
        $exceptions->shouldRenderJsonWhen(fn ($request) => $request->is('api/*') || $request->expectsJson());
    })->create();
