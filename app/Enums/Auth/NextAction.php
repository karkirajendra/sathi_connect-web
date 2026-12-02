<?php

declare(strict_types=1);

namespace App\Enums\Auth;

/** `data.next_action` of auth responses (blueprint §13). */
enum NextAction: string
{
    case MfaChallenge = 'mfa_challenge';
    case MfaEnroll = 'mfa_enroll';
    case VerifyEmail = 'verify_email';
    case Authenticated = 'authenticated';
}
