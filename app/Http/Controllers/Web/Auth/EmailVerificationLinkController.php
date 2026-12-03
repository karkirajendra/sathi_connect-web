<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Auth;

use App\Enums\Auth\Portal;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Services\Auth\AuthSessionService;
use App\Services\Auth\EmailVerificationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * GET email link (signed, relative). Applies only to the identity signed in
 * on the SAME portal; a link for anyone else is refused.
 */
final class EmailVerificationLinkController extends Controller
{
    public function __construct(
        private readonly AuthSessionService $sessions,
        private readonly EmailVerificationService $emails,
    ) {}

    public function __invoke(Request $request, int $id, string $hash): View|Response
    {
        $portal = Portal::fromRequest($request);
        [$identity] = $this->sessions->authenticated($portal);

        if ($identity === null) {
            return $this->status($portal, 'signin', 'Sign in to verify', 'Sign in to SathiConnect in this browser, then open the verification link again.');
        }

        try {
            $this->emails->verify($identity, $id, $hash);
        } catch (ApiException $e) {
            return $this->status($portal, 'invalid', 'Link not valid', $e->getMessage());
        }

        return $this->status($portal, 'verified', 'Email verified', 'Your email address is verified.');
    }

    private function status(Portal $portal, string $state, string $title, string $message): View|Response
    {
        if ($portal === Portal::User) {
            return Inertia::render('public/auth/LinkStatus', ['state' => $state, 'title' => $title, 'message' => $message]);
        }

        return view('auth.link-status', ['title' => $title, 'message' => $message.($state === 'verified' ? ' You can close this page.' : '')]);
    }
}
