<?php

declare(strict_types=1);

namespace App\Http\Resources\Auth;

use App\Models\User\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** The signed-in public user's OWN identity (never used for other users). @mixin User */
final class UserIdentityResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'type' => 'user',
            'id' => $this->id,
            'first_name' => $this->first_name,
            'middle_name' => $this->middle_name,
            'last_name' => $this->last_name,
            'full_name' => $this->full_name,
            'username' => $this->username,
            'email' => $this->email,
            'email_verified' => $this->hasVerifiedEmail(),
            'is_mfa_enabled' => (bool) $this->is_mfa_enabled,
            'adult_confirmed' => (bool) $this->profile?->isAdultConfirmed(),
            'mobile' => $this->mobile,
            'identity_verified' => $this->identity_verified_at !== null,
        ];
    }
}
