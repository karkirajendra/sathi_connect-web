<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\Auth\Portal;
use App\Exceptions\ApiException;
use App\Models\AdminUser\AdminUser;
use App\Models\Rbac\Permission;
use App\Models\Rbac\Role;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\AuthSessionService;
use App\Services\Auth\ReauthService;
use App\Support\Database\Tx;

/**
 * Role management (blueprint §22.2). The built-in super_admin role cannot be
 * renamed, re-permissioned or archived. Nobody can put permissions they lack
 * into a role. Changing a role's permissions or archiving it revokes the
 * sessions of every admin holding it.
 */
final class RoleService
{
    public function __construct(
        private readonly ReauthService $reauth,
        private readonly AuthSessionService $sessions,
        private readonly AuditLogger $audit,
    ) {}

    /** @param list<int> $permissionIds */
    public function create(AdminUser $actor, string $name, ?string $description, array $permissionIds): Role
    {
        $this->assertCanGrant($actor, $permissionIds);

        return Tx::run(function () use ($actor, $name, $description, $permissionIds): Role {
            $role = new Role;
            $role->forceFill(['name' => $name, 'description' => $description, 'is_system' => false, 'is_active' => true])->save();
            $role->permissions()->sync($permissionIds);
            $this->audit->record('role.created', $actor, null, ['role' => $name, 'permission_ids' => $permissionIds]);

            return $role->load('permissions');
        });
    }

    /** @param list<int>|null $permissionIds */
    public function update(AdminUser $actor, Role $role, ?string $name, ?string $description, ?array $permissionIds): Role
    {
        $this->reauth->requireRecentMfaIfEnabled(Portal::Admin, $actor);
        $this->assertNotSuperAdminRole($role, $name !== null || $permissionIds !== null);
        if ($permissionIds !== null) {
            $this->assertCanGrant($actor, $permissionIds);
        }

        return Tx::run(function () use ($actor, $role, $name, $description, $permissionIds): Role {
            $role = Role::query()->lockForUpdate()->findOrFail($role->id);
            $role->forceFill(array_filter(['name' => $name, 'description' => $description], static fn ($v) => $v !== null))->save();

            if ($permissionIds !== null) {
                $role->permissions()->sync($permissionIds);
                $this->revokeHolders($role);
            }
            $this->audit->record('role.updated', $actor, null, ['role_id' => $role->id, 'permissions_changed' => $permissionIds !== null]);

            return $role->load('permissions');
        });
    }

    public function setActive(AdminUser $actor, Role $role, bool $active): Role
    {
        $this->reauth->requireRecentMfaIfEnabled(Portal::Admin, $actor);
        $this->assertNotSuperAdminRole($role, true);

        return Tx::run(function () use ($actor, $role, $active): Role {
            $role = Role::query()->lockForUpdate()->findOrFail($role->id);
            if ($role->is_active === $active) {
                throw ApiException::conflict($active ? 'This role is active.' : 'This role is already archived.', 'ROLE_STATE_CONFLICT');
            }
            $role->forceFill(['is_active' => $active])->save();
            $this->revokeHolders($role);
            $this->audit->record($active ? 'role.restored' : 'role.archived', $actor, null, ['role_id' => $role->id]);

            return $role->load('permissions');
        });
    }

    /** @param list<int> $permissionIds */
    private function assertCanGrant(AdminUser $actor, array $permissionIds): void
    {
        $names = Permission::query()->whereIn('id', $permissionIds)->pluck('name');
        if ($names->count() !== count(array_unique($permissionIds))) {
            throw ApiException::invalid('permission_ids', 'Choose permissions from the fixed catalog.');
        }
        if (! $actor->isSuperAdmin() && $names->diff($actor->permissionNames())->isNotEmpty()) {
            throw ApiException::forbidden('You cannot grant permissions you do not hold.', 'PRIVILEGE_ESCALATION');
        }
    }

    private function assertNotSuperAdminRole(Role $role, bool $changingAuthority): void
    {
        if ($changingAuthority && $role->name === Role::SUPER_ADMIN) {
            throw ApiException::forbidden('The built-in super-admin role is protected.', 'PROTECTED_ROLE');
        }
    }

    private function revokeHolders(Role $role): void
    {
        $role->adminUsers()->get()->each(function (AdminUser $admin): void {
            $this->sessions->revokeAllSessions($admin);
            $admin->flushRoleCache();
        });
    }
}
