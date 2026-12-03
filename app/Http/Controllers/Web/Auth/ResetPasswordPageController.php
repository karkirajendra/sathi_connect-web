<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Auth;

use App\Enums\Auth\Portal;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Landing page for emailed reset/invitation links. It only hands the token to
 * the portal's own JSON endpoint; it never redirects to external URLs.
 */
final class ResetPasswordPageController extends Controller
{
    public function __invoke(Request $request, string $token): View|Response
    {
        $portal = Portal::fromRequest($request);

        if ($portal === Portal::User) {
            return Inertia::render('public/auth/ResetPassword', [
                'token' => $token,
                'email' => (string) $request->query('email', ''),
            ]);
        }

        return view('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
            'endpoint' => '/api/v1/'.$portal->value.'/auth/reset-password',
        ]);
    }
}
