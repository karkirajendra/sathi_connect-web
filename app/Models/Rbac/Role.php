<?php

declare(strict_types=1);

namespace App\Models\Rbac;

use App\Models\AdminUser\AdminUser;
use Database\Factories\Rbac\RoleFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Admin role (`admin_roles`). Adapted from consultancy App\Models\Rbac\Role;
 * archived through `is_active` instead of soft deletes.
 */
class Role extends Model
{
    /** @use HasFactory<RoleFactory> */
    use HasFactory;

    public const string SUPER_ADMIN = 'super_admin';

    public const string ADMIN_MANAGER = 'admin_manager';

    public const string MODERATOR = 'moderator';

    protected $table = 'admin_roles';

    protected $fillable = ['name', 'description'];

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'admin_permission_role', 'admin_role_id', 'admin_permission_id')
            ->withTimestamps();
    }

    public function adminUsers(): BelongsToMany
    {
        return $this->belongsToMany(AdminUser::class, 'admin_role_user', 'admin_role_id', 'admin_user_id')
            ->withPivot('assigned_by_admin_user_id')
            ->withTimestamps();
    }

    /** @param Builder<self> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
