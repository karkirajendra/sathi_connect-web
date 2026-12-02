<?php

declare(strict_types=1);

namespace App\Models\Activity;

use App\Models\Catalog\Location;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Local/trip itinerary stop (not a ride route stop). */
class ItineraryStop extends Model
{
    protected $fillable = ['location_id', 'position', 'planned_at', 'notes'];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'planned_at' => 'datetime',
        ];
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
