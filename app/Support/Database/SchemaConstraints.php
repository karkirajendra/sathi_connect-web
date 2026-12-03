<?php

declare(strict_types=1);

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;

/**
 * Adds database-level CHECK constraints from migrations.
 *
 * MySQL 8.0.16+ enforces CHECK constraints; the blueprint names MySQL as the
 * acceptance environment. Other drivers (e.g. a developer's ad-hoc SQLite
 * run) skip the constraint, so services must still validate the same rules.
 */
final class SchemaConstraints
{
    public static function check(string $table, string $name, string $expression): void
    {
        if (! self::supportsChecks()) {
            return;
        }

        DB::statement(sprintf('ALTER TABLE `%s` ADD CONSTRAINT `%s` CHECK (%s)', $table, $name, $expression));
    }

    /** Removes a CHECK constraint added by check() (for migration rollbacks). */
    public static function drop(string $table, string $name): void
    {
        if (! self::supportsChecks()) {
            return;
        }

        DB::statement(sprintf('ALTER TABLE `%s` DROP CHECK `%s`', $table, $name));
    }

    /**
     * Builds `column IN ('a','b')`. Migrations pass literal lists so that an
     * old migration never changes when an application enum gains a case.
     *
     * @param  list<string>  $values
     */
    public static function in(string $column, array $values, bool $nullable = false): string
    {
        $quoted = implode(',', array_map(
            static fn (string $value): string => "'".str_replace("'", "''", $value)."'",
            $values,
        ));

        $expression = sprintf('`%s` IN (%s)', $column, $quoted);

        return $nullable ? sprintf('(`%s` IS NULL OR %s)', $column, $expression) : $expression;
    }

    public static function supportsChecks(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
    }
}
