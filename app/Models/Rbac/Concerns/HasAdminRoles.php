<?php

declare(strict_types=1);

namespace App\Models\Rbac\Concerns;

use App\Models\Rbac\Role;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;

/**
 * Role/permission checks for AdminUser, adapted from consultancy
 * App\Models\Traits\HasRoles.
 *
 * Changes from the source (docs/reuse-register.md):
 *  - no legacy `access_type`/`user_type` super-admin bypass;
 *  - archived roles (is_active=false) grant nothing;
 *  - no cross-request PermissionCache yet (introduce only with tested
 *    invalidation on role/permission changes, Phase 2/7);
 *  - the module helpers were dropped (no module-gated menus needed yet).
 */
trait HasAdminRoles
{
    /** @var list<string>|null */
    private ?array $memoRoleNames = null;

    /** @var list<string>|null */
    private ?array $memoPermissionNames = null;

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'admin_role_user', 'admin_user_id', 'admin_role_id')
            ->withPivot('assigned_by_admin_user_id')
            ->withTimestamps();
    }

    /** @return list<string> */
    public function roleNames(): array
    {
        return $this->memoRoleNames ??= $this->roles()
            ->where('admin_roles.is_active', true)
            ->pluck('admin_roles.name')
            ->all();
    }

    /** @return list<string> */
    public function permissionNames(): array
    {
        return $this->memoPermissionNames ??= DB::table('admin_permissions')
            ->join('admin_permission_role', 'admin_permissions.id', '=', 'admin_permission_role.admin_permission_id')
            ->join('admin_roles', 'admin_roles.id', '=', 'admin_permission_role.admin_role_id')
            ->join('admin_role_user', 'admin_role_user.admin_role_id', '=', 'admin_roles.id')
            ->where('admin_role_user.admin_user_id', $this->getKey())
            ->where('admin_roles.is_active', true)
            ->distinct()
            ->orderBy('admin_permissions.name')
            ->pluck('admin_permissions.name')
            ->all();
    }

    public function hasRole(string $name): bool
    {
        return in_array($name, $this->roleNames(), true);
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(Role::SUPER_ADMIN);
    }

    public function hasPermission(string $name): bool
    {
        return $this->isSuperAdmin() || in_array($name, $this->permissionNames(), true);
    }

    /** @param list<string> $names */
    public function hasAnyPermission(array $names): bool
    {
        return $this->isSuperAdmin() || array_intersect($names, $this->permissionNames()) !== [];
    }

    public function flushRoleCache(): void
    {
        $this->memoRoleNames = null;
        $this->memoPermissionNames = null;
    }
}
