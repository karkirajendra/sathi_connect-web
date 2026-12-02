<?php

declare(strict_types=1);

namespace App\Models\Ride;

use App\Models\Catalog\Location;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ordered stop; `estimated_at` is the driver's estimate, not a GPS prediction. */
class RideStop extends Model
{
    protected $fillable = ['location_id', 'position', 'estimated_at'];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'estimated_at' => 'datetime',
        ];
    }

    public function ride(): BelongsTo
    {
        return $this->belongsTo(Ride::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
