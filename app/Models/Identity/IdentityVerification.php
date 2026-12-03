<?php

declare(strict_types=1);

namespace App\Models\Identity;

use App\Enums\Identity\IdentityDocumentType;
use App\Enums\Identity\IdentityStatus;
use App\Models\AdminUser\AdminUser;
use App\Models\User\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One identity submission. Personal fields are encrypted at rest with the
 * application key and hidden from serialization; only the owner and staff
 * with `identity.review` read them, through explicit resources.
 */
class IdentityVerification extends Model
{
    /** Personal fields: never serialized implicitly, never logged. */
    public const array PERSONAL = [
        'document_number', 'issuing_district', 'date_of_birth', 'father_name', 'mother_name',
        'grandfather_name', 'spouse_name', 'emergency_contact_name', 'emergency_contact_phone',
    ];

    protected $guarded = ['*'];

    protected $hidden = self::PERSONAL;

    protected function casts(): array
    {
        return [
            'status' => IdentityStatus::class,
            'document_type' => IdentityDocumentType::class,
            'document_number' => 'encrypted',
            'issuing_district' => 'encrypted',
            'date_of_birth' => 'encrypted',
            'father_name' => 'encrypted',
            'mother_name' => 'encrypted',
            'grandfather_name' => 'encrypted',
            'spouse_name' => 'encrypted',
            'emergency_contact_name' => 'encrypted',
            'emergency_contact_phone' => 'encrypted',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'reviewed_by_admin_user_id')->withTrashed();
    }

    public function files(): HasMany
    {
        return $this->hasMany(IdentityVerificationFile::class)->orderBy('id');
    }
}
