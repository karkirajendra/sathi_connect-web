<?php

declare(strict_types=1);

namespace App\Models\Catalog;

use App\Models\AdminUser\AdminUser;
use App\Services\Matching\NearbyLocations;
use Database\Factories\Catalog\LocationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Administrator-maintained PUBLIC meeting place; never a home address. */
class Location extends Model
{
    /** @use HasFactory<LocationFactory> */
    use HasFactory;

    protected $fillable = ['name', 'slug', 'district', 'latitude', 'longitude'];

    /** Ride matching caches coordinates; any change (move, archive, new point) refreshes it. */
    protected static function booted(): void
    {
        static::saved(static fn () => NearbyLocations::forget());
        static::deleted(static fn () => NearbyLocations::forget());
    }

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:6',
            'longitude' => 'decimal:6',
            'is_active' => 'boolean',
        ];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by_admin_user_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'updated_by_admin_user_id');
    }

    /** @param Builder<self> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
