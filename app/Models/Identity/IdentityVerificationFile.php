<?php

declare(strict_types=1);

namespace App\Models\Identity;

use App\Enums\Identity\IdentityFileKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Metadata for an encrypted document image on the private `identity` disk. The path is never exposed. */
class IdentityVerificationFile extends Model
{
    protected $guarded = ['*'];

    protected $hidden = ['path'];

    protected function casts(): array
    {
        return ['kind' => IdentityFileKind::class, 'size_bytes' => 'integer'];
    }

    public function verification(): BelongsTo
    {
        return $this->belongsTo(IdentityVerification::class, 'identity_verification_id');
    }
}
