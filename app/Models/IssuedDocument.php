<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\PermitStatusCache;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'service_request_id',
    'document_uuid',
    'document_number',
    'version',
    'disk',
    'file_path',
    'file_hash',
    'issued_at',
    'expires_at',
    'qr_code_generated_at',
    'revoked_at',
    'canonical_fields',
    'replaced_by',
    'release_method',
    'released_by',
    'released_at',
])]
/** Stores an issued certificate and its verification metadata. */
class IssuedDocument extends Model
{
    use Auditable, HasFactory;

    public const BETA_PREFIX = 'PERMIT-BETA-';

    public function isBeta(): bool
    {
        return str_starts_with((string) $this->document_number, self::BETA_PREFIX);
    }

    public const RELEASE_METHODS = [
        'resident_pickup' => 'Resident pickup',
        'authorized_representative' => 'Authorized representative',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'issued_at' => 'datetime',
            'expires_at' => 'datetime',
            'qr_code_generated_at' => 'datetime',
            'revoked_at' => 'datetime',
            'released_at' => 'datetime',
            'canonical_fields' => 'array',
        ];
    }

    public function serviceRequest(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class);
    }

    public function blockchainRecord(): HasOne
    {
        return $this->hasOne(BlockchainRecord::class);
    }

    public function replacement(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaced_by');
    }

    public function releaser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by');
    }

    public function isValid(): bool
    {
        return $this->revoked_at === null;
    }

    protected static function booted(): void
    {
        static::saved(function (IssuedDocument $document) {
            if ($document->wasChanged('revoked_at')) {
                PermitStatusCache::forget($document->document_uuid);
            }
        });
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
