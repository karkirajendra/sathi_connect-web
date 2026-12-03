<?php

declare(strict_types=1);

namespace App\Enums\Ride;

/** How much luggage each passenger may bring. */
enum Luggage: string
{
    case None = 'none';
    case Small = 'small';
    case Medium = 'medium';
    case Large = 'large';

    public function rank(): int
    {
        return match ($this) {
            self::None => 0,
            self::Small => 1,
            self::Medium => 2,
            self::Large => 3,
        };
    }
}
