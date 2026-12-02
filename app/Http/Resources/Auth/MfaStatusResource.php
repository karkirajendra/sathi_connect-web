<?php

declare(strict_types=1);

namespace App\Http\Resources\Auth;

use App\Models\AdminUser\AdminUser;
use App\Models\User\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** MFA state without any secret material. @mixin User|AdminUser */
final class MfaStatusResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'enabled' => (bool) $this->is_mfa_enabled,
            'confirmed_at' => $this->mfa_confirmed_at?->toIso8601ZuluString(),
            'mandatory' => $this->resource instanceof AdminUser,
            'recovery_codes_remaining' => count((array) ($this->mfa_recovery_codes ?? [])),
        ];
    }
}
