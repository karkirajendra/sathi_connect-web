<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\ImpersonationService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Member host: opens a one-time staff-view link issued by the admin API. */
final class ImpersonationLinkController extends Controller
{
    public function __invoke(string $token, ImpersonationService $impersonation): RedirectResponse|Response
    {
        if ($impersonation->start($token) === null) {
            return Inertia::render('public/auth/LinkStatus', [
                'state' => 'invalid',
                'title' => 'Staff link not valid',
                'message' => 'This staff link was already used or has expired (links last 60 seconds). Open a new one from the admin portal.',
            ]);
        }

        return redirect('/app/dashboard');
    }
}
