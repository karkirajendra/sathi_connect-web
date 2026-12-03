<?php

declare(strict_types=1);

namespace App\Models\Activity;

use Illuminate\Database\Eloquent\Model;

final class PollOption extends Model
{
    public $timestamps = false;

    protected $table = 'activity_poll_options';

    protected $fillable = ['poll_id', 'label', 'starts_at', 'position'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'position' => 'integer'];
    }
}
