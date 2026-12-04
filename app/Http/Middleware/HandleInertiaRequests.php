<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User\User;
use App\Services\Auth\ImpersonationService;
use App\Services\Cms\CmsPublicService;
use App\Services\Cms\MenuService;
use App\Services\Cms\SiteSettingService;
use App\Services\User\ProfileService;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'appName' => config('app.name'),
            // Minimal identity for layouts only; pages fetch everything else
            // from the API. Resolved lazily, after route middleware validated
            // the session (page:* / portal.auth).
            'site' => fn (): array => app(SiteSettingService::class)->publicView(),
            'menus' => fn (): array => app(MenuService::class)->publicMenus(),
            'cmsPages' => fn (): array => app(CmsPublicService::class)->overriddenPages(),
            // Footer "latest notices" (title + link only); members also see member-only notices.
            'footerNotices' => fn (): array => app(CmsPublicService::class)->latestNotices($request->user() instanceof User),
            'currentUser' => function () use ($request): ?array {
                $user = $request->user();

                if (! $user instanceof User) {
                    return null;
                }

                $user->loadMissing('profile');

                return [
                    'id' => (int) $user->getKey(),
                    'displayName' => (string) $user->first_name,
                    'username' => (string) $user->username,
                    'avatarUrl' => ProfileService::avatarUrl($user->image),
                    'emailVerified' => $user->hasVerifiedEmail(),
                    'adultConfirmed' => (bool) $user->profile?->isAdultConfirmed(),
                    'identityVerified' => $user->identity_verified_at !== null,
                    'identityPending' => $user->identity_verified_at === null
                        && $user->identityVerifications()->where('status', 'pending')->exists(),
                    'mustChangePassword' => (bool) $user->password_must_change,
                ];
            },
            // Staff view of the member portal: who is viewing and until when (banner).
            'impersonation' => function () use ($request): ?array {
                $state = $request->user() instanceof User ? app(ImpersonationService::class)->current() : null;

                return $state === null ? null : [
                    'adminName' => $state['admin_name'],
                    'expiresAt' => date(DATE_ATOM, (int) $state['expires_at']),
                ];
            },
        ];
    }
}
