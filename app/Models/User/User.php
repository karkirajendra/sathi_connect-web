<?php

declare(strict_types=1);

namespace App\Models\User;

use App\Models\Activity\Activity;
use App\Models\Activity\ActivityMember;
use App\Models\Activity\JoinRequest;
use App\Models\Catalog\ActivityCategory;
use App\Models\Catalog\Interest;
use App\Models\Chat\ConversationMember;
use App\Models\Chat\Message;
use App\Models\Concerns\HasAuthIdentity;
use App\Models\Identity\IdentityVerification;
use App\Models\Ride\RideReservation;
use App\Models\Safety\Report;
use App\Models\Safety\Review;
use App\Models\Social\Block;
use App\Models\Social\Connection;
use App\Notifications\Auth\ResetPasswordNotification;
use App\Notifications\Auth\VerifyEmailNotification;
use Database\Factories\User\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Public/user-portal identity (`users`, guard `web`). Never an administrator:
 * admins are AdminUser\AdminUser in `admin_users`.
 *
 * Credentials, activation, MFA state and auth_version are NOT fillable; the
 * auth services assign them explicitly.
 */
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasAuthIdentity, HasFactory, Notifiable, SoftDeletes;

    protected $table = 'users';

    protected $fillable = [
        'first_name',
        'middle_name',
        'last_name',
        'username',
        'mobile',
        'image',
    ];

    /** Merged with the identity casts from HasAuthIdentity. */
    protected function casts(): array
    {
        return ['identity_verified_at' => 'datetime', 'password_must_change' => 'boolean'];
    }

    public function identityVerifications(): HasMany
    {
        return $this->hasMany(IdentityVerification::class)->orderByDesc('id');
    }

    public function isIdentityVerified(): bool
    {
        return $this->identity_verified_at !== null;
    }

    /** Portal-specific signed link (never the framework default URL). */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmailNotification);
    }

    /** Portal-specific reset link on this identity's own broker. */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class);
    }

    public function interests(): BelongsToMany
    {
        return $this->belongsToMany(Interest::class, 'user_interests')->withTimestamps();
    }

    public function preferredCategories(): BelongsToMany
    {
        return $this->belongsToMany(ActivityCategory::class, 'user_category_preferences')->withTimestamps();
    }

    public function availabilities(): HasMany
    {
        return $this->hasMany(Availability::class);
    }

    public function hostedActivities(): HasMany
    {
        return $this->hasMany(Activity::class, 'host_user_id');
    }

    public function activityMemberships(): HasMany
    {
        return $this->hasMany(ActivityMember::class);
    }

    public function joinRequests(): HasMany
    {
        return $this->hasMany(JoinRequest::class, 'requester_user_id');
    }

    public function rideReservations(): HasMany
    {
        return $this->hasMany(RideReservation::class, 'passenger_user_id');
    }

    /** Connections where this user is the canonical low endpoint. */
    public function connectionsAsLow(): HasMany
    {
        return $this->hasMany(Connection::class, 'user_low_id');
    }

    /** Connections where this user is the canonical high endpoint. */
    public function connectionsAsHigh(): HasMany
    {
        return $this->hasMany(Connection::class, 'user_high_id');
    }

    /** @return Builder<Connection> every connection row this user is an endpoint of */
    public function connections(): Builder
    {
        return Connection::query()->involving($this->getKey());
    }

    public function blocksMade(): HasMany
    {
        return $this->hasMany(Block::class, 'blocker_user_id');
    }

    public function blocksReceived(): HasMany
    {
        return $this->hasMany(Block::class, 'blocked_user_id');
    }

    public function blockedUsers(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'blocks', 'blocker_user_id', 'blocked_user_id')->withTimestamps();
    }

    public function conversationMemberships(): HasMany
    {
        return $this->hasMany(ConversationMember::class);
    }

    public function sentMessages(): HasMany
    {
        return $this->hasMany(Message::class, 'sender_user_id');
    }

    public function reportsFiled(): HasMany
    {
        return $this->hasMany(Report::class, 'reporter_user_id');
    }

    public function reviewsWritten(): HasMany
    {
        return $this->hasMany(Review::class, 'reviewer_user_id');
    }

    public function reviewsReceived(): HasMany
    {
        return $this->hasMany(Review::class, 'reviewee_user_id');
    }

    /** @param Builder<self> $query */
    public function scopeActiveAccounts(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
