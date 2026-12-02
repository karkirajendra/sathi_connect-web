<?php

declare(strict_types=1);

namespace App\Models\Rbac;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Server-defined admin capability (`admin_permissions`), seeded from
 * App\Support\Rbac\AdminPermissions. Not creatable through any API.
 */
class Permission extends Model
{
    protected $table = 'admin_permissions';

    protected $fillable = ['name', 'module', 'description'];

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'admin_permission_role', 'admin_permission_id', 'admin_role_id')
            ->withTimestamps();
    }
}
