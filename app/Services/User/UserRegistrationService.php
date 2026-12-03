<?php

declare(strict_types=1);

namespace App\Services\User;

use App\DTOs\Auth\RegisterUserData;
use App\Exceptions\ApiException;
use App\Models\User\Profile;
use App\Models\User\User;
use App\Services\Audit\AuditLogger;
use App\Services\Cms\SiteSettingService;
use Illuminate\Support\Facades\DB;

/**
 * Creates ONLY a public user plus its private profile (blueprint §12.2 item
 * 1). Activation, MFA and verification flags are server defaults, never input.
 */
final class UserRegistrationService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly SiteSettingService $settings,
    ) {}

    public function register(RegisterUserData $data): User
    {
        if (! $this->settings->publicView()['registration_open']) {
            throw ApiException::forbidden('New sign-ups are paused right now. Please try again later.', 'REGISTRATION_CLOSED');
        }

        $user = DB::transaction(function () use ($data): User {
            $user = new User;
            $user->forceFill([
                'first_name' => $data->firstName,
                'middle_name' => $data->middleName,
                'last_name' => $data->lastName,
                'username' => $data->username,
                'email' => $data->email,
                'mobile' => $data->mobile,
                'password' => $data->password,
                'password_changed_at' => now(),
            ])->save();

            $profile = new Profile;
            $profile->forceFill(['user_id' => $user->id, 'adult_confirmed_at' => now()])->save();

            $this->audit->record('user.registered', $user, $user);

            return $user;
        });

        $user->sendEmailVerificationNotification();

        return $user;
    }
}
