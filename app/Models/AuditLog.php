<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use LogicException;

#[Fillable([
    'user_id',
    'user_role',
    'actor_reference',
    'actor_name',
    'actor_type',
    'action',
    'outcome',
    'subject_type',
    'subject_id',
    'old_values',
    'new_values',
    'ip_address',
    'user_agent',
    'created_at',
    'occurred_at_utc',
])]
/** Stores append-only audit events. */
class AuditLog extends Model
{
    public $timestamps = false;

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Audit logs are append-only.'));
        static::deleting(fn (): never => throw new LogicException('Audit logs are append-only.'));
    }

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'created_at' => 'datetime',
            'occurred_at_utc' => 'immutable_datetime',
        ];
    }

    public function setOccurredAtUtcAttribute(mixed $value): void
    {
        $this->attributes['occurred_at_utc'] = $value === null
            ? null
            : Carbon::parse($value)->utc()->format('Y-m-d H:i:sP');
    }

    public function actorLabel(): string
    {
        return $this->actor_name
            ?: ($this->actor_type === 'system'
                ? 'System'
                : ($this->actor_type === 'anonymous'
                    ? 'Unauthenticated user'
                    : ($this->user?->name ? $this->user->name.' (current account name)' : 'Unknown actor')));
    }

    public function moduleLabel(): string
    {
        $type = strtolower(class_basename($this->subject_type));
        $action = strtolower($this->action);

        return match (true) {
            str_starts_with($action, 'admin_'), str_starts_with($action, 'privacy.'), str_contains($action, 'security') => 'System & Security',
            str_contains($type, 'servicerequest'), str_starts_with($action, 'service_requests.') => 'Service Requests',
            str_contains($type, 'identityverification'), str_contains($type, 'datasubject'), str_contains($action, 'identity'), str_contains($action, 'verification') => 'Citizens & KYC',
            str_contains($type, 'issuedocument'), str_contains($type, 'blockchain'), str_contains($action, 'contract'), str_contains($action, 'ledger'), str_contains($action, 'permit_blockchain') => 'Verification & Ledger',
            str_contains($type, 'user'), str_starts_with($action, 'users.'), $action === 'role_changed' => 'User Management',
            default => 'System & Security',
        };
    }

    public function actionLabel(): string
    {
        $labels = [
            'status_changed' => 'Status changed',
            'role_changed' => 'Role or permissions changed',
            'contract_operation_failed' => 'Blockchain operation failed',
            'permit_blockchain_retry' => 'Blockchain retry requested',
            'admin_audit-logs_csv_exported' => 'Audit log CSV exported',
            'admin_audit-logs_pdf_exported' => 'Audit log PDF exported',
        ];
        $label = $labels[$this->action] ?? str_replace('.', ' ', $this->action);

        return Str::headline($label);
    }

    public function displayTimestamp()
    {
        return $this->occurred_at_utc?->setTimezone('Asia/Manila')
            ?? $this->created_at?->timezone(config('app.timezone', 'Asia/Manila'))?->setTimezone('Asia/Manila');
    }

    /** Return the user who caused this audit event, when one was signed in. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeForSubject(Builder $query, Model $subject): Builder
    {
        return $query
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', (string) $subject->getKey());
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
