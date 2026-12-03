<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\Auth\Portal;
use App\Exceptions\ApiException;
use App\Models\AdminUser\AdminUser;
use App\Models\Rbac\Permission;
use App\Models\Rbac\Role;
use App\Notifications\Auth\ResetPasswordNotification;
use App\Notifications\Auth\SecurityAlertNotification;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\AuthSessionService;
use App\Services\Auth\ReauthService;
use App\Support\Database\Tx;
use App\Support\Http\Sorting;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Staff administration (blueprint §12.3, §22.2): provisioning by invitation
 * (no plaintext passwords), safe edits, suspension, MFA reset and role
 * assignment. Guarantees: no self-escalation, no granting permissions the
 * actor lacks, and never zero active super-admins (checked under lock).
 */
final class StaffService
{
    public function __construct(
        private readonly ReauthService $reauth,
        private readonly AuthSessionService $sessions,
        private readonly AuditLogger $audit,
    ) {}

    public const array SORTS = ['id', 'username', 'email', 'first_name', 'created_at', 'last_login_at'];

    /** @param array<string, mixed> $sort validated sort/direction */
    public function list(?string $search, ?bool $active, int $perPage, array $sort = []): LengthAwarePaginator
    {
        return AdminUser::query()
            ->when($search, fn ($q, string $s) => $q->where(fn ($w) => $w->where('username', 'like', addcslashes($s, '%_\\').'%')
                ->orWhere('email', 'like', addcslashes(mb_strtolower($s), '%_\\').'%')->orWhere('first_name', 'like', addcslashes($s, '%_\\').'%')))
            ->when($active !== null, fn ($q) => $q->where('is_active', $active))
            ->with('roles')->tap(fn ($q) => Sorting::apply($q, $sort, self::SORTS, 'id', 'asc'))
            ->paginate($perPage)->withQueryString();
    }

    /**
     * @param  array{email: string, first_name: string, middle_name?: ?string, last_name: string, username: string, mobile?: ?string}  $fields
     * @param  list<int>  $roleIds
     */
    public function provision(AdminUser $actor, array $fields, array $roleIds): AdminUser
    {
        $this->assertGrantable($actor, $roleIds);

        $admin = Tx::run(function () use ($actor, $fields, $roleIds): AdminUser {
            $admin = new AdminUser;
            $admin->forceFill($fields + [
                'password' => Str::password(64), 'is_active' => true, 'is_mfa_enabled' => false,
                'created_by_admin_user_id' => $actor->id, 'updated_by_admin_user_id' => $actor->id,
            ])->save();
            $admin->roles()->attach(array_fill_keys($roleIds, ['assigned_by_admin_user_id' => $actor->id]));
            $this->audit->record('admin.provisioned', $actor, $admin, ['role_ids' => $roleIds]);

            return $admin;
        });

        $admin->notify(new ResetPasswordNotification(Password::broker('admins')->createToken($admin), invitation: true));

        return $admin;
    }

    /** @param array<string, mixed> $fields names, username, mobile only */
    public function update(AdminUser $actor, AdminUser $admin, array $fields): AdminUser
    {
        $admin->forceFill($fields + ['updated_by_admin_user_id' => $actor->id])->save();
        $this->audit->record('admin.updated', $actor, $admin, ['fields' => array_keys($fields)]);

        return $admin->refresh();
    }

    public function suspend(AdminUser $actor, AdminUser $admin, string $reason): AdminUser
    {
        $this->reauth->requireRecentMfaIfEnabled(Portal::Admin, $actor);
        $this->assertNotSelf($actor, $admin);

        return Tx::run(function () use ($actor, $admin, $reason): AdminUser {
            $this->lockSuperAdmins();
            $admin = AdminUser::query()->lockForUpdate()->findOrFail($admin->id);
            if (! $admin->is_active) {
                throw ApiException::conflict('This staff account is already suspended.', 'ALREADY_SUSPENDED');
            }
            $this->assertNotLastSuperAdmin($admin, removing: true);

            $admin->forceFill(['is_active' => false, 'updated_by_admin_user_id' => $actor->id])->save();
            $this->sessions->revokeAllSessions($admin);
            $this->audit->record('admin.suspended', $actor, $admin, ['reason' => $reason]);

            return $admin->refresh();
        });
    }

    public function restore(AdminUser $actor, AdminUser $admin, string $reason): AdminUser
    {
        $this->reauth->requireRecentMfaIfEnabled(Portal::Admin, $actor);

        return Tx::run(function () use ($actor, $admin, $reason): AdminUser {
            $admin = AdminUser::query()->lockForUpdate()->findOrFail($admin->id);
            if ($admin->is_active) {
                throw ApiException::conflict('This staff account is active.', 'NOT_SUSPENDED');
            }
            $admin->forceFill(['is_active' => true, 'updated_by_admin_user_id' => $actor->id])->save();
            $this->audit->record('admin.restored', $actor, $admin, ['reason' => $reason]);

            return $admin->refresh();
        });
    }

    /** Super-admin only: the target must re-enroll at next sign-in. The old secret is never exposed. */
    public function resetMfa(AdminUser $actor, AdminUser $admin, string $reason): AdminUser
    {
        if (! $actor->isSuperAdmin()) {
            throw ApiException::forbidden();
        }
        $this->reauth->requireRecentMfaIfEnabled(Portal::Admin, $actor);
        $this->assertNotSelf($actor, $admin);

        $admin = Tx::run(function () use ($actor, $admin, $reason): AdminUser {
            $admin = AdminUser::query()->lockForUpdate()->findOrFail($admin->id);
            $admin->forceFill([
                'is_mfa_enabled' => false, 'mfa_secret_code' => null, 'mfa_recovery_codes' => null,
                'mfa_confirmed_at' => null, 'last_mfa_counter' => null, 'updated_by_admin_user_id' => $actor->id,
            ])->save();
            $this->sessions->revokeAllSessions($admin);
            $this->audit->record('admin.mfa.reset', $actor, $admin, ['reason' => $reason]);

            return $admin->refresh();
        });

        $admin->notify(new SecurityAlertNotification('mfa_disabled'));

        return $admin;
    }

    /** @param list<int> $roleIds */
    public function syncRoles(AdminUser $actor, AdminUser $admin, array $roleIds): AdminUser
    {
        $this->reauth->requireRecentMfaIfEnabled(Portal::Admin, $actor);
        if ((int) $actor->id === (int) $admin->id) {
            throw ApiException::forbidden('You cannot change your own roles.', 'SELF_ESCALATION');
        }
        $this->assertGrantable($actor, $roleIds);

        return Tx::run(function () use ($actor, $admin, $roleIds): AdminUser {
            $this->lockSuperAdmins();
            $admin = AdminUser::query()->lockForUpdate()->findOrFail($admin->id);

            $superId = (int) Role::query()->where('name', Role::SUPER_ADMIN)->value('id');
            if (! in_array($superId, $roleIds, true)) {
                $this->assertNotLastSuperAdmin($admin, removing: true);
            }

            $admin->roles()->sync(array_fill_keys($roleIds, ['assigned_by_admin_user_id' => $actor->id]));
            $admin->flushRoleCache();
            $this->sessions->revokeAllSessions($admin); // permission change → re-authenticate
            $this->audit->record('admin.roles.updated', $actor, $admin, ['role_ids' => $roleIds]);

            return $admin->refresh()->load('roles');
        });
    }

    /**
     * The actor must hold every permission carried by each role granted
     * (super-admins hold all). Only active roles can be granted.
     *
     * @param  list<int>  $roleIds
     */
    public function assertGrantable(AdminUser $actor, array $roleIds): void
    {
        $roles = Role::query()->whereIn('id', $roleIds)->with('permissions')->get();
        if ($roles->count() !== count(array_unique($roleIds)) || $roles->contains(fn (Role $r) => ! $r->is_active)) {
            throw ApiException::invalid('role_ids', 'Choose existing, active roles.');
        }
        if ($actor->isSuperAdmin()) {
            return;
        }
        if ($roles->contains(fn (Role $r) => $r->name === Role::SUPER_ADMIN)) {
            throw ApiException::forbidden('Only a super-admin can grant the super-admin role.', 'PRIVILEGE_ESCALATION');
        }
        $missing = $roles->flatMap->permissions->pluck('name')->unique()->diff($actor->permissionNames());
        if ($missing->isNotEmpty()) {
            throw ApiException::forbidden('You cannot grant permissions you do not hold.', 'PRIVILEGE_ESCALATION');
        }
    }

    private function lockSuperAdmins(): void
    {
        AdminUser::query()->whereHas('roles', fn ($r) => $r->where('name', Role::SUPER_ADMIN))->orderBy('id')->lockForUpdate()->get();
    }

    private function assertNotLastSuperAdmin(AdminUser $admin, bool $removing): void
    {
        if (! $removing || ! $admin->hasRole(Role::SUPER_ADMIN)) {
            return;
        }

        $others = AdminUser::query()->where('is_active', true)->whereKeyNot($admin->id)
            ->whereHas('roles', fn ($r) => $r->where('name', Role::SUPER_ADMIN)->where('admin_roles.is_active', true))->count();

        if ($others === 0) {
            throw ApiException::conflict('This is the last active super-admin.', 'LAST_SUPER_ADMIN');
        }
    }

    private function assertNotSelf(AdminUser $actor, AdminUser $admin): void
    {
        if ((int) $actor->id === (int) $admin->id) {
            throw ApiException::forbidden('Use your own security settings for your account.', 'SELF_ACTION');
        }
    }

    /** @return list<int> */
    public static function permissionIdsOf(Role $role): array
    {
        return $role->permissions()->pluck('admin_permissions.id')->map(fn ($id) => (int) $id)->all();
    }

    public static function permissionCatalog(): Collection
    {
        return Permission::query()->orderBy('module')->orderBy('name')->get();
    }
}
