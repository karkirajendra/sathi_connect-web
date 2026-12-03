<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Notification;

use App\Http\Controllers\Controller;
use App\Models\Notification\NotificationPreference;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Signed link from the weekly email. Turning an email OFF is the only thing it
 * can do (it never turns anything on), so it works without signing in.
 */
final class DigestUnsubscribeController extends Controller
{
    public function __invoke(int $user): Response
    {
        NotificationPreference::query()->whereKey($user)->update(['weekly_digest' => false]);

        return Inertia::render('public/auth/LinkStatus', [
            'state' => 'unsubscribed',
            'title' => 'Weekly email turned off',
            'message' => "You won't get the weekly email any more. You can turn it back on in your notification settings.",
        ]);
    }
}
