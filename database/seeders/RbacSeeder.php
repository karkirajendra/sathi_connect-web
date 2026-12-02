<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Rbac\Permission;
use App\Models\Rbac\Role;
use App\Support\Rbac\AdminPermissions;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Reference data: fixed permissions and built-in roles. Idempotent; no accounts. */
class RbacSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            foreach (AdminPermissions::all() as $name => $meta) {
                Permission::query()->updateOrCreate(['name' => $name], $meta);
            }

            foreach (AdminPermissions::roles() as $name => $definition) {
                $role = Role::query()->firstOrNew(['name' => $name]);
                $role->description = $definition['description'];
                $role->is_system = true;
                $role->is_active = true;
                $role->save();

                $role->permissions()->sync(
                    Permission::query()->whereIn('name', $definition['permissions'])->pluck('id')->all(),
                );
            }
        });
    }
}
