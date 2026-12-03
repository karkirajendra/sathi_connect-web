<?php

declare(strict_types=1);

namespace App\Models\Activity;

use App\Enums\Activity\ActivityStatus;
use App\Enums\Activity\ExperienceLevel;
use App\Enums\Activity\MemberStatus;
use App\Models\Catalog\ActivityCategory;
use App\Models\Catalog\Interest;
use App\Models\Catalog\Location;
use App\Models\Chat\Conversation;
use App\Models\Expense\Expense;
use App\Models\Expense\Settlement;
use App\Models\Ride\Ride;
use App\Models\Safety\Report;
use App\Models\Safety\Review;
use App\Models\User\User;
use Database\Factories\Activity\ActivityFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Shared aggregate for local activities, trips and rides. `host_user_id` is
 * the source of ownership and, like `status` and lifecycle timestamps, is set
 * only by ActivityService — never mass assigned from a request.
 */
class Activity extends Model
{
    /** @use HasFactory<ActivityFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'activity_category_id',
        'title',
        'description',
        'meeting_location_id',
        'destination_location_id',
        'starts_at',
        'ends_at',
        'capacity',
        'estimated_cost_minor',
        'experience_required',
    ];

    /** A rescheduled plan gets its reminders again. */
    protected static function booted(): void
    {
        self::saving(static function (self $activity): void {
            if (! $activity->exists) {
                return;
            }
            if ($activity->isDirty('starts_at')) {
                $activity->reminded_day_at = null;
                $activity->reminded_hour_at = null;
            }
            if ($activity->isDirty('ends_at')) {
                $activity->completion_nudged_at = null;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'capacity' => 'integer',
            'estimated_cost_minor' => 'integer',
            'experience_required' => ExperienceLevel::class,
            'status' => ActivityStatus::class,
            'published_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'completed_at' => 'datetime',
            'reminded_day_at' => 'datetime',
            'reminded_hour_at' => 'datetime',
            'completion_nudged_at' => 'datetime',
        ];
    }

    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_user_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ActivityCategory::class, 'activity_category_id');
    }

    public function meetingLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'meeting_location_id');
    }

    public function destinationLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'destination_location_id');
    }

    public function interests(): BelongsToMany
    {
        return $this->belongsToMany(Interest::class, 'activity_interests')->withTimestamps();
    }

    public function itineraryStops(): HasMany
    {
        return $this->hasMany(ItineraryStop::class)->orderBy('position');
    }

    public function joinRequests(): HasMany
    {
        return $this->hasMany(JoinRequest::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(ActivityMember::class);
    }

    public function activeMembers(): HasMany
    {
        return $this->members()->where('status', MemberStatus::Active->value);
    }

    public function ride(): HasOne
    {
        return $this->hasOne(Ride::class);
    }

    public function conversation(): HasOne
    {
        return $this->hasOne(Conversation::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(Report::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function settlements(): HasMany
    {
        return $this->hasMany(Settlement::class);
    }

    public function isHostedBy(User $user): bool
    {
        return (int) $this->host_user_id === (int) $user->getKey();
    }

    /** @param Builder<self> $query */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', ActivityStatus::Published->value);
    }

    /** @param Builder<self> $query */
    public function scopeUpcoming(Builder $query): void
    {
        $query->where('starts_at', '>', now());
    }
}
