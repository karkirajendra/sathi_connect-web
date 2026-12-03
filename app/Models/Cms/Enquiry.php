<?php

declare(strict_types=1);

namespace App\Models\Cms;

use App\Enums\Cms\EnquiryStatus;
use App\Models\AdminUser\AdminUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Contact form enquiry. Personal data: never written to audit or logs. */
class Enquiry extends Model
{
    use SoftDeletes;

    protected $table = 'cms_enquiries';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['status' => EnquiryStatus::class, 'read_at' => 'datetime', 'replied_at' => 'datetime'];
    }

    /** @return BelongsTo<AdminUser, $this> */
    public function repliedBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'replied_by_admin_user_id');
    }
}
