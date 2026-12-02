<?php

declare(strict_types=1);

namespace App\Http\Resources\Auth;

use App\Enums\Auth\NextAction;
use App\Models\AdminUser\AdminUser;
use App\Models\User\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * `{"data": {"next_action": ..., "identity": ...}}`. While MFA is pending,
 * no identity data is returned (blueprint §12.2 item 6).
 */
final class AuthStateResource extends JsonResource
{
    /** @param list<string>|null $recoveryCodes shown once after enrollment */
    public function __construct(
        private readonly NextAction $next,
        private readonly User|AdminUser|null $identity = null,
        private readonly ?array $recoveryCodes = null,
    ) {
        parent::__construct(null);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $exposeIdentity = $this->identity !== null
            && in_array($this->next, [NextAction::Authenticated, NextAction::VerifyEmail], true);

        return array_filter([
            'next_action' => $this->next->value,
            'identity' => $exposeIdentity ? IdentityResource::for($this->identity) : null,
            'recovery_codes' => $this->recoveryCodes,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
