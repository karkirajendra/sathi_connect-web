<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RoleRequest;
use App\Http\Requests\Admin\StaffRequest;
use App\Http\Resources\Admin\AdminViewResources as V;
use App\Models\AdminUser\AdminUser;
use App\Models\Rbac\Role;
use App\Services\Admin\RoleService;
use App\Services\Admin\StaffService;
use App\Support\Http\Pagination;
use App\Support\Http\Sorting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Staff and role administration (admins.manage / roles.manage). */
final class AccessAdminController extends Controller
{
    public function __construct(
        private readonly StaffService $staff,
        private readonly RoleService $roles,
    ) {}

    public function staffIndex(Request $request): JsonResponse
    {
        $f = $request->validate(['q' => ['nullable', 'string', 'max:80'], 'active' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.Pagination::MAX]] + Sorting::rules(StaffService::SORTS));

        return response()->json(V::page($this->staff->list($f['q'] ?? null, isset($f['active']) ? (bool) $f['active'] : null, Pagination::perPage($request), $f),
            fn (AdminUser $a) => V::staff($a)));
    }

    public function staffStore(StaffRequest $request): JsonResponse
    {
        $admin = $this->staff->provision($request->user(), $request->fields(), array_map('intval', $request->validated('role_ids')));

        return response()->json(['data' => V::staff($admin->load('roles'))], 201);
    }

    public function staffShow(AdminUser $admin): JsonResponse
    {
        return response()->json(['data' => V::staff($admin->load('roles'))]);
    }

    public function staffUpdate(StaffRequest $request, AdminUser $admin): JsonResponse
    {
        return response()->json(['data' => V::staff($this->staff->update($request->user(), $admin, $request->fields())->load('roles'))]);
    }

    public function staffSuspend(Request $request, AdminUser $admin): JsonResponse
    {
        return response()->json(['data' => V::staff($this->staff->suspend($request->user(), $admin, $this->reason($request))->load('roles'))]);
    }

    public function staffRestore(Request $request, AdminUser $admin): JsonResponse
    {
        return response()->json(['data' => V::staff($this->staff->restore($request->user(), $admin, $this->reason($request))->load('roles'))]);
    }

    public function staffResetMfa(Request $request, AdminUser $admin): JsonResponse
    {
        return response()->json(['data' => V::staff($this->staff->resetMfa($request->user(), $admin, $this->reason($request))->load('roles'))]);
    }

    public function staffRoles(Request $request, AdminUser $admin): JsonResponse
    {
        $ids = $request->validate(['role_ids' => ['present', 'array'], 'role_ids.*' => ['integer', 'distinct']])['role_ids'];

        return response()->json(['data' => V::staff($this->staff->syncRoles($request->user(), $admin, array_map('intval', $ids)))]);
    }

    public function roleIndex(): JsonResponse
    {
        return response()->json(['data' => Role::query()->with('permissions')->orderBy('name')->get()->map(fn ($r) => V::role($r))->values()]);
    }

    public function roleStore(RoleRequest $request): JsonResponse
    {
        $role = $this->roles->create($request->user(), $request->validated('name'), $request->validated('description'), array_map('intval', $request->validated('permission_ids')));

        return response()->json(['data' => V::role($role)], 201);
    }

    public function roleUpdate(RoleRequest $request, Role $role): JsonResponse
    {
        $ids = $request->validated('permission_ids');

        return response()->json(['data' => V::role($this->roles->update($request->user(), $role, $request->validated('name'),
            $request->validated('description'), $ids !== null ? array_map('intval', $ids) : null))]);
    }

    public function roleArchive(Request $request, Role $role): JsonResponse
    {
        return response()->json(['data' => V::role($this->roles->setActive($request->user(), $role, false))]);
    }

    public function roleRestore(Request $request, Role $role): JsonResponse
    {
        return response()->json(['data' => V::role($this->roles->setActive($request->user(), $role, true))]);
    }

    public function permissions(): JsonResponse
    {
        return response()->json(['data' => StaffService::permissionCatalog()->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'module' => $p->module, 'description' => $p->description])->values()]);
    }

    private function reason(Request $request): string
    {
        return trim((string) $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']])['reason']);
    }
}
