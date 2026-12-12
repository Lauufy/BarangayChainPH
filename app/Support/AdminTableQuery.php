<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;

class AdminTableQuery
{
    public static function rules(array $input, string $from = 'from', string $to = 'to'): array
    {
        $date = ['nullable', 'date_format:Y-m-d', 'after_or_equal:0001-01-02', 'before_or_equal:9999-12-30'];
        $end = filled($input[$from] ?? null) ? [...$date, "after_or_equal:{$from}"] : $date;

        return [$from => $date, $to => $end, 'sort' => ['nullable', 'in:newest,oldest,asc,desc']];
    }

    public static function filters(Request $request): array
    {
        return $request->validate(self::rules($request->query()));
    }

    public static function fullPage(Request $request, array $dateFields = ['from', 'to', 'sort']): bool
    {
        return $request->boolean('full') || $request->session()->get('errors')?->hasAny($dateFields);
    }

    public static function direction(array $filters): string
    {
        return in_array($filters['sort'] ?? null, ['oldest', 'asc'], true) ? 'asc' : 'desc';
    }

    public static function dates(Builder|EloquentBuilder $query, array $filters, string $column): void
    {
        self::bound($query, $column, $filters['from'] ?? null, false);
        self::bound($query, $column, $filters['to'] ?? null, true);
    }

    private static function bound(Builder|EloquentBuilder $query, string $column, ?string $date, bool $upper): void
    {
        if ($date === null) {
            return;
        }

        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, 'Asia/Manila');
        $boundary = ($upper ? $day->addDay() : $day)->setTimezone(config('app.timezone'));
        $query->whereRaw("{$column} ".($upper ? '<' : '>=').' ?', [$boundary]);
    }

    public static function order(Builder|EloquentBuilder $query, array $filters, string $column, string $tie = 'id'): Builder|EloquentBuilder
    {
        $direction = self::direction($filters);

        return $query->reorder()
            ->orderByRaw("CASE WHEN {$column} IS NULL THEN 1 ELSE 0 END")
            ->orderByRaw("{$column} {$direction}")
            ->orderBy($tie, $direction);
    }

    public static function search(Request $request): string
    {
        $search = $request->query('search');

        return is_string($search) ? mb_substr(trim($search), 0, 120) : '';
    }

    public static function like(string $search): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)).'%';
    }

    public static function matches(Builder|EloquentBuilder $query, string $search, array $columns): void
    {
        $like = self::like($search);
        $query->where(function (Builder|EloquentBuilder $matches) use ($columns, $like): void {
            foreach ($columns as $column) {
                $matches->orWhereRaw("LOWER(CAST({$column} AS TEXT)) LIKE ? ESCAPE '!'", [$like]);
            }
        });
    }
}
