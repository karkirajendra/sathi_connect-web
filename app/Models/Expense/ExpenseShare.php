<?php

declare(strict_types=1);

namespace App\Models\Expense;

use App\Models\User\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** OPTIONAL (Phase 7B). Shares of one expense sum exactly to its amount. */
class ExpenseShare extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer'];
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
