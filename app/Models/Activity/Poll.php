<?php

declare(strict_types=1);

namespace App\Models\Activity;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Poll extends Model
{
    protected $table = 'activity_polls';

    protected $fillable = ['activity_id', 'created_by_user_id', 'question', 'multiple'];

    protected function casts(): array
    {
        return ['multiple' => 'boolean', 'closed_at' => 'datetime'];
    }

    /** @return HasMany<PollOption, $this> */
    public function options(): HasMany
    {
        return $this->hasMany(PollOption::class, 'poll_id')->orderBy('position');
    }

    /** @return HasMany<PollVote, $this> */
    public function votes(): HasMany
    {
        return $this->hasMany(PollVote::class, 'poll_id');
    }
}
