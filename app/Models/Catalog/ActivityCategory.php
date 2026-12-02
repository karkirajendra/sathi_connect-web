<?php

declare(strict_types=1);

namespace App\Models\Catalog;

use App\Enums\Catalog\CategoryKind;
use App\Models\Activity\Activity;
use App\Models\AdminUser\AdminUser;
use Database\Factories\Catalog\ActivityCategoryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** `kind` (local/trip/ride) selects the workflow and is immutable once used. */
class ActivityCategory extends Model
{
    /** @use HasFactory<ActivityCategoryFactory> */
    use HasFactory;

    protected $fillable = ['name', 'slug', 'kind'];

    protected function casts(): array
    {
        return [
            'kind' => CategoryKind::class,
            'is_active' => 'boolean',
        ];
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by_admin_user_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'updated_by_admin_user_id');
    }

    public function isRide(): bool
    {
        return $this->kind === CategoryKind::Ride;
    }

    /** @param Builder<self> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
