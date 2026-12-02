<?php

declare(strict_types=1);

namespace App\Enums\Activity;

/**
 * Values mirror the CHECK constraint in the corresponding migration;
 * tests/Feature/Database/EnumSchemaParityTest.php keeps them in sync.
 */
enum ExperienceLevel: string
{
    case Beginner = 'beginner';
    case Intermediate = 'intermediate';
    case Advanced = 'advanced';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** Ordinal used by the experience hard-check (0 < 1 < 2). */
    public function rank(): int
    {
        return match ($this) {
            self::Beginner => 0,
            self::Intermediate => 1,
            self::Advanced => 2,
        };
    }

    public function satisfies(self $required): bool
    {
        return $this->rank() >= $required->rank();
    }
}
