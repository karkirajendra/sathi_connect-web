<?php

declare(strict_types=1);

namespace App\Models\User;

use App\Enums\Activity\ExperienceLevel;
use App\Models\Catalog\Location;
use Database\Factories\User\ProfileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Private profile settings. Public projections (API Resources) must never
 * expose budget, exact area when `show_area` is false, or availability.
 */
class Profile extends Model
{
    /** @use HasFactory<ProfileFactory> */
    use HasFactory;

    protected $fillable = [
        'bio',
        'location_id',
        'timezone',
        'experience_level',
        'preferred_radius_km',
        'budget_max_minor',
    ];

    protected function casts(): array
    {
        return [
            'adult_confirmed_at' => 'datetime',
            'experience_level' => ExperienceLevel::class,
            'discovery_enabled' => 'boolean',
            'show_area' => 'boolean',
            'preferred_radius_km' => 'decimal:2',
            'budget_max_minor' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function isAdultConfirmed(): bool
    {
        return $this->adult_confirmed_at !== null;
    }
}
