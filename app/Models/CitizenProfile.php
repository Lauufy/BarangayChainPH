<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'user_id',
    'resident_number',
    'full_name',
    'contact_phone',
    'contact_email',
    'registered_by',
    'date_of_birth',
    'address',
    'barangay',
    'civil_status',
    'nationality',
    'religion',
    'gender',
    'house_number',
    'street',
    'city_municipality',
    'province',
    'zip_code',
    'place_of_birth',
    'occupation',
    'photo_path',
])]
class CitizenProfile extends Model
{
    // Records every profile change in the audit log.
    use Auditable;

    protected static function booted(): void
    {
        static::creating(function (self $profile): void {
            if ($profile->resident_number !== null) {
                return;
            }

            $createdAt = $profile->created_at ?? $profile->freshTimestamp();
            if ($profile->usesTimestamps() && ! $profile->isDirty($profile->getCreatedAtColumn())) {
                $profile->setCreatedAt($createdAt);
            }
            $year = $createdAt->copy()->setTimezone('Asia/Manila')->year;

            $number = $profile->getConnection()->scalar(<<<'SQL'
                INSERT INTO resident_number_counters (registration_year, last_number)
                VALUES (?, 1)
                ON CONFLICT (registration_year)
                    DO UPDATE SET last_number = resident_number_counters.last_number + 1
                RETURNING last_number
                SQL, [$year], useReadPdo: false);

            $suffix = '';
            for ($index = 0; $index < 4; $index++) {
                $suffix .= chr(random_int(ord('A'), ord('Z')));
            }

            $profile->resident_number = sprintf('CTZ-%04d-%02d-%s', $year, $number, $suffix);
        });
    }

    private const REQUIRED_FIELDS = [
        'date_of_birth',
        'gender',
        'civil_status',
        'nationality',
        'place_of_birth',
        'barangay',
        'city_municipality',
        'province',
        'zip_code',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            // Saved scrambled in the database, readable in the app.
            'religion' => 'encrypted',
            'address' => 'encrypted',
            'place_of_birth' => 'encrypted',
            'occupation' => 'encrypted',
            'house_number' => 'encrypted',
            'street' => 'encrypted',
            'contact_phone' => 'encrypted',
            'contact_email' => 'encrypted',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeActiveInRegistry(Builder $query): Builder
    {
        return $query->whereNull('superseded_by_profile_id');
    }

    public function registrar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by');
    }

    public function serviceRequests(): HasMany
    {
        return $this->hasMany(ServiceRequest::class);
    }

    public function identityVerifications(): HasMany
    {
        return $this->hasMany(IdentityVerification::class);
    }

    public function latestIdentityVerification(): HasOne
    {
        return $this->hasOne(IdentityVerification::class)->latestOfMany();
    }

    public function identityStatus(): string
    {
        $status = $this->user_id !== null
            ? $this->user?->latestIdentityVerification?->status
            : $this->latestIdentityVerification?->status;

        return $status === IdentityVerification::DRAFT ? 'unverified' : ($status ?? 'unverified');
    }

    public function hasCompleteDetails(): bool
    {
        return collect(self::REQUIRED_FIELDS)->every(fn ($field) => filled($this->$field));
    }

    public function age(): ?int
    {
        return $this->date_of_birth?->age;
    }

    protected function fullAddress(): Attribute
    {
        return Attribute::get(fn () => implode(', ', array_filter([
            $this->house_number,
            $this->street,
            $this->barangay,
            $this->city_municipality,
            $this->province,
        ])));
    }
}
