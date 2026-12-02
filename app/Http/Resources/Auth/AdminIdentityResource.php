<?php

declare(strict_types=1);

namespace App\Http\Resources\Auth;

use App\Models\AdminUser\AdminUser;
use App\Support\Rbac\AdminPermissions;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The signed-in admin's own identity and effective permissions. Permissions
 * drive menu visibility only; the backend enforces every action.
 *
 * @mixin AdminUser
 */
final class AdminIdentityResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'type' => 'admin',
            'id' => $this->id,
            'first_name' => $this->first_name,
            'middle_name' => $this->middle_name,
            'last_name' => $this->last_name,
            'full_name' => $this->full_name,
            'username' => $this->username,
            'email' => $this->email,
            'is_mfa_enabled' => (bool) $this->is_mfa_enabled,
            'roles' => $this->roleNames(),
            'permissions' => $this->isSuperAdmin()
                ? array_keys(AdminPermissions::all())
                : $this->permissionNames(),
        ];
    }
}
