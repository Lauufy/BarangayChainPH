<?php

namespace App\Exports;

use App\Exports\Contracts\AdminExport;
use App\Models\AuditLog;
use App\Support\AdminTableQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class AuditLogsExport implements AdminExport
{
    public const CATEGORIES = [
        'all' => 'All Activities',
        'service-requests' => 'Service Requests',
        'citizens-kyc' => 'Citizens & KYC',
        'verification-ledger' => 'Verification & Ledger',
        'user-management' => 'User Management',
        'system-security' => 'System & Security',
    ];

    public function filename(): string
    {
        return 'audit-logs';
    }

    public function headings(): array
    {
        return ['Audit ID', 'Performed By', 'Role', 'Module', 'Action', 'Affected Record ID', 'Outcome', 'Date & Time (PHT)', 'Details'];
    }

    public function filters(Request $request): array
    {
        $validated = $request->validate([
            'category' => ['nullable', Rule::in(array_keys(self::CATEGORIES))],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'user_role' => ['nullable', Rule::in(['admin', 'staff', 'citizen'])],
            'action' => ['nullable', 'string', 'max:255'],
            'outcome' => ['nullable', Rule::in(['success', 'failed', 'pending', 'unknown'])],
            'date' => ['nullable', 'date'],
            ...AdminTableQuery::rules($request->query()),
            'from_time' => ['nullable', 'date_format:H:i'],
            'to_time' => ['nullable', 'date_format:H:i'],
            'search' => ['nullable', 'string', 'max:120'],
        ]);

        $validated['category'] ??= 'all';
        $validated['sort'] ??= 'newest';

        if ((isset($validated['from_time']) || isset($validated['to_time']))
            && ! (isset($validated['date']) || isset($validated['from']) || isset($validated['to']))) {
            throw ValidationException::withMessages([
                'from_time' => 'Select a date range before filtering by time.',
            ]);
        }

        return $validated;
    }

    public function query(Request $request): Builder
    {
        $filters = $this->filters($request);
        unset($filters['search']);

        return $this->queryFromFilters($filters);
    }

    public function queryFromFilters(array $filters): Builder
    {
        $query = AuditLog::query()->with('user');
        $this->applyCategory($query, $filters['category'] ?? 'all');

        $query->when($filters['user_id'] ?? null, fn (Builder $q, int|string $id) => $q->where(function (Builder $actor) use ($id): void {
            $actor->where('user_id', $id)->orWhere('actor_reference', (string) $id);
        }))
            ->when($filters['user_role'] ?? null, fn (Builder $q, string $role) => $q->where('user_role', $role))
            ->when($filters['action'] ?? null, fn (Builder $q, string $action) => $q->where('action', $action))
            ->when($filters['outcome'] ?? null, fn (Builder $q, string $outcome) => $outcome === 'unknown'
            ? $q->whereNull('outcome') : $q->where('outcome', $outcome))
            ->when(($filters['from'] ?? null) || ($filters['to'] ?? null) || ($filters['date'] ?? null), function (Builder $q) use ($filters): void {
                $from = $filters['from'] ?? $filters['date'] ?? null;
                $to = $filters['to'] ?? $filters['date'] ?? null;
                $start = $from === null ? null : Carbon::parse($from, 'Asia/Manila')->setTimeFromTimeString($filters['from_time'] ?? '00:00');
                $end = $to === null ? null : Carbon::parse($to, 'Asia/Manila')->setTimeFromTimeString($filters['to_time'] ?? '23:59')->addMinute();
                if ($start && $end && $end->lessThanOrEqualTo($start)) {
                    throw ValidationException::withMessages([
                        'to_time' => 'The end time must be after the start time.',
                    ]);
                }
                $q->where(function (Builder $timeQuery) use ($start, $end): void {
                    $timeQuery->where(function (Builder $dated) use ($start, $end): void {
                        $dated->whereNotNull('occurred_at_utc')
                            ->when($start, fn (Builder $query) => $query->where('occurred_at_utc', '>=', $start->copy()->utc()->format('Y-m-d H:i:sP')))
                            ->when($end, fn (Builder $query) => $query->where('occurred_at_utc', '<', $end->copy()->utc()->format('Y-m-d H:i:sP')));
                    })->orWhere(function (Builder $legacy) use ($start, $end): void {
                        $legacy->whereNull('occurred_at_utc')
                            ->when($start, fn (Builder $query) => $query->where('created_at', '>=', $start->copy()->setTimezone(config('app.timezone'))))
                            ->when($end, fn (Builder $query) => $query->where('created_at', '<', $end->copy()->setTimezone(config('app.timezone'))));
                    });
                });
            })
            ->when(filled($filters['search'] ?? null), fn (Builder $q) => $q->where(function (Builder $match) use ($filters): void {
                AdminTableQuery::matches($match, $filters['search'], ['action', 'actor_name', 'actor_reference', 'subject_type', 'subject_id', 'outcome']);
                $match->orWhereHas('user', fn (Builder $actor) => AdminTableQuery::matches($actor, $filters['search'], ['name']));
            }));

        $connection = $query->getModel()->getConnection();
        $timezone = $connection->getPdo()->quote(config('app.timezone'));
        $date = $connection->getDriverName() === 'pgsql'
            ? "COALESCE(occurred_at_utc, created_at AT TIME ZONE {$timezone})"
            : "COALESCE(datetime(occurred_at_utc), datetime(created_at || ' ".now(config('app.timezone'))->format('P')."'))";

        return AdminTableQuery::order($query, $filters, $date);
    }

    public function actions(string $category): array
    {
        $query = AuditLog::query();
        $this->applyCategory($query, $category);

        return $query->distinct()->orderBy('action')->pluck('action')->all();
    }

    public function tableRow(AuditLog $log): array
    {
        return [
            'id' => (string) $log->getKey(),
            'user' => $log->actorLabel(),
            'user_id' => $log->actor_reference ?? ($log->user_id === null ? '—' : (string) $log->user_id),
            'role' => $log->user_role ?: ($log->actor_type === 'system' ? 'System' : 'Unknown'),
            'module' => $log->moduleLabel(),
            'action' => $log->actionLabel(),
            'action_key' => $log->action,
            'record' => Str::headline(class_basename($log->subject_type)).' #'.$log->subject_id,
            'record_id' => $log->subject_id,
            'outcome' => $log->outcome ?? 'unknown',
            'date' => $log->displayTimestamp()?->format('F j, Y, g:i:s A').' (PHT)',
            'changes' => $this->changes($log),
        ];
    }

    public function row(Model $model): array
    {
        if (! $model instanceof AuditLog) {
            throw new InvalidArgumentException('Audit log exports require AuditLog models.');
        }

        $row = $this->tableRow($model);

        return [$row['id'], $row['user'].' (#'.$row['user_id'].')', $row['role'], $row['module'], $row['action'],
            $row['record'], Str::headline($row['outcome']), $row['date'] ?? 'Unknown', $row['changes']];
    }

    private function changes(AuditLog $log): string
    {
        $oldValues = $log->old_values ?? [];
        $newValues = $log->new_values ?? [];
        $fields = array_unique([...array_keys($oldValues), ...array_keys($newValues)]);
        $changes = [];

        foreach ($fields as $field) {
            $old = array_key_exists($field, $oldValues) ? $this->readableValue($oldValues[$field]) : 'not set';
            $new = array_key_exists($field, $newValues) ? $this->readableValue($newValues[$field]) : 'not set';
            $changes[] = Str::headline($field).': '.$old.' -> '.$new;
        }

        return implode('; ', $changes) ?: 'No field values recorded';
    }

    private function readableValue(mixed $value): string
    {
        if (is_array($value)) {
            return Str::limit((string) json_encode($value, JSON_UNESCAPED_SLASHES), 80);
        }

        return match ($value) {
            null => 'empty', true => 'yes', false => 'no', default => Str::limit((string) $value, 80),
        };
    }

    private function applyCategory(Builder $query, string $category): void
    {
        $sets = [
            'service-requests' => ['service_requests.%', '%ServiceRequest%'],
            'citizens-kyc' => ['%identity%', '%verification%', '%kyc%', '%IdentityVerification%', '%DataSubjectRequest%'],
            'verification-ledger' => ['%contract%', '%blockchain%', '%ledger%', '%IssuedDocument%', '%permit_blockchain%'],
            'user-management' => ['users.%', '%User', 'role_changed'],
        ];

        if ($category === 'all' || ! array_key_exists($category, self::CATEGORIES)) {
            return;
        }

        $patterns = $sets[$category] ?? [];
        if ($category === 'system-security') {
            $query->where(function (Builder $system) use ($sets): void {
                $system->where('action', 'like', 'admin_%')
                    ->orWhere('action', 'like', 'privacy.%')
                    ->orWhere('action', 'like', '%security%')
                    ->orWhere(function (Builder $unclassified) use ($sets): void {
                        foreach ($sets as $patterns) {
                            $unclassified->whereNot(function (Builder $exclude) use ($patterns): void {
                                $this->matchPatterns($exclude, $patterns);
                            });
                        }
                    });
            });

            return;
        }

        $this->matchPatterns($query, $patterns);
    }

    private function matchPatterns(Builder $query, array $patterns): void
    {
        $query->where(function (Builder $nested) use ($patterns): void {
            foreach ($patterns as $pattern) {
                if (str_contains($pattern, 'ServiceRequest') || str_contains($pattern, 'IdentityVerification') || str_contains($pattern, 'DataSubjectRequest') || str_contains($pattern, 'IssuedDocument') || str_contains($pattern, '\\User')) {
                    $nested->orWhere('subject_type', 'like', $pattern);
                } else {
                    $nested->orWhere('action', 'like', $pattern);
                }
            }
        });
    }
}
