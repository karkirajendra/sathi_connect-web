<?php

declare(strict_types=1);

namespace App\Support\Http;

use Illuminate\Contracts\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/**
 * Allow-listed server-side sorting for admin lists (`sort` + `direction`).
 * Only listed columns can ever reach ORDER BY; ties break on the primary key
 * so pagination is stable.
 */
final class Sorting
{
    /**
     * @param  list<string>  $allowed
     * @return array<string, mixed>
     */
    public static function rules(array $allowed): array
    {
        return [
            'sort' => ['nullable', Rule::in($allowed)],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ];
    }

    /**
     * @template TBuilder of Builder|QueryBuilder
     *
     * @param  TBuilder  $query
     * @param  array<string, mixed>  $filters  validated input
     * @param  list<string>  $allowed
     * @return TBuilder
     */
    public static function apply($query, array $filters, array $allowed, string $default, string $defaultDirection = 'desc', string $key = 'id')
    {
        $column = in_array($filters['sort'] ?? null, $allowed, true) ? $filters['sort'] : $default;
        $direction = in_array($filters['direction'] ?? null, ['asc', 'desc'], true) ? $filters['direction'] : $defaultDirection;
        $qualified = $query instanceof Builder ? $query->qualifyColumn($key) : $key;

        return $query->orderBy($column, $direction)->when($column !== $key, fn ($q) => $q->orderBy($qualified, $direction));
    }
}
