<?php

declare(strict_types=1);

namespace App\Models\AdminUser;

use App\Models\Concerns\HasAuthIdentity;
use App\Models\Rbac\Concerns\HasAdminRoles;
use App\Models\Safety\ModerationAction;
use App\Models\Safety\Report;
use App\Notifications\Auth\ResetPasswordNotification;
use App\Notifications\Auth\VerifyEmailNotification;
use Database\Factories\AdminUser\AdminUserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Administrator identity (`admin_users`, guard `admin`). Namespace and
 * conventions follow the consultancy AdminUser; consultancy-only fields and
 * relationships (branch, bank, applicants, education, payments, mailbox
 * access, access_type, duplicate last-login columns) are removed.
 *
 * An admin never participates in public activities, chats or connections:
 * there are deliberately no such relationships here.
 */
class AdminUser extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<AdminUserFactory> */
    use HasAdminRoles, HasAuthIdentity, HasFactory, Notifiable, SoftDeletes;

    protected $table = 'admin_users';

    protected $fillable = [
        'first_name',
        'middle_name',
        'last_name',
        'username',
        'mobile',
        'image',
    ];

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

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'created_by_admin_user_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'updated_by_admin_user_id');
    }

    public function assignedReports(): HasMany
    {
        return $this->hasMany(Report::class, 'assigned_admin_user_id');
    }

    public function moderationActions(): HasMany
    {
        return $this->hasMany(ModerationAction::class, 'admin_user_id');
    }
}
