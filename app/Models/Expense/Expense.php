<?php

declare(strict_types=1);

namespace App\Models\Expense;

use App\Enums\Expense\ExpenseStatus;
use App\Models\Activity\Activity;
use App\Models\User\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** OPTIONAL (Phase 7B). A record only — no payment processing. */
class Expense extends Model
{
    protected $fillable = ['title', 'amount_minor', 'incurred_at'];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'incurred_at' => 'datetime',
            'status' => ExpenseStatus::class,
            'voided_at' => 'datetime',
        ];
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function paidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by_user_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function shares(): HasMany
    {
        return $this->hasMany(ExpenseShare::class);
    }
}
