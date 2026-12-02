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

    public function __invoke(Request $request, int $id, string $hash): View
    {
        $portal = Portal::fromRequest($request);
        [$identity] = $this->sessions->authenticated($portal);

        if ($identity === null) {
            return view('auth.link-status', ['title' => 'Sign in to verify', 'message' => 'Sign in to SathiConnect in this browser, then open the verification link again.']);
        }

        try {
            $this->emails->verify($identity, $id, $hash);
        } catch (ApiException $e) {
            return view('auth.link-status', ['title' => 'Link not valid', 'message' => $e->getMessage()]);
        }

        return view('auth.link-status', ['title' => 'Email verified', 'message' => 'Your email address is verified. You can close this page.']);
    }
}
