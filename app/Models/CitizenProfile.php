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
use Illuminate\Http\Request;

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

    public const GENDER_OPTIONS = [
        'Male' => 'Male',
        'Female' => 'Female',
        'Others' => 'Others',
    ];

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

    public function canVerifyInPerson(): bool
    {
        return $this->superseded_by_profile_id === null && ($this->user_id === null || $this->user?->hasBarangayCredentials())
            && $this->registered_by !== null && filled($this->full_name) && $this->date_of_birth !== null;
    }

    public function directoryUrl(User $staff, array $parameters = []): string
    {
        return $staff->hasPermission('users.view')
            ? route('admin.users.index', ['users_tab' => 'citizens'] + $parameters)
            : route('admin.residents.index', $parameters);
    }

    public static function focusedDirectoryRecord(Request $request, string $parameter, string $permission): ?self
    {
        $id = $request->integer($parameter);
        if ($parameter === 'edit_resident' && $request->session()->get('errors')?->getBag('editResident')->any()) {
            $id = (int) $request->old('edit_resident_id', $id);
        }

        return $id > 0 && $request->user()->hasPermission($permission)
            && $request->user()->hasPermission('residents.view')
            ? self::query()->activeInRegistry()->with(['user', 'latestIdentityVerification.reviewer'])->find($id)
            : null;
    }

    public function inPersonVerificationVersion(): string
    {
        return hash_hmac('sha256', serialize([
            $this->id,
            $this->full_name,
            $this->date_of_birth?->toDateString(),
            $this->latestIdentityVerification?->id,
        ]), (string) config('app.key'));
    }

    public function registrationIssuanceToken(User $staff): string
    {
        return hash_hmac('sha256', 'registration-issuance:'.$staff->id.':'.$this->inPersonVerificationVersion(), (string) config('app.key'));
    }

    public function acceptsRegistrationIssuance(User $staff, mixed $token): bool
    {
        return is_string($token) && $staff->hasPermission('residents.issue-sign-in')
            && $this->registered_by === $staff->id && $this->user_id === null
            && $this->latestIdentityVerification === null && hash_equals($this->registrationIssuanceToken($staff), $token);
    }

    public function canIssueSignInDetails(): bool
    {
        if ($this->user_id !== null || ! $this->canVerifyInPerson()) {
            return false;
        }

        $verification = $this->latestIdentityVerification;
        if (! $verification?->isInPerson() || ! $verification->isVerified() || blank($verification->selfie_path)) {
            return false;
        }

        $checked = $verification->approved_identity ?? $verification->observed_identity;

        return ($checked['name'] ?? null) === $this->full_name
            && ($checked['date_of_birth'] ?? null) === $this->date_of_birth->toDateString()
            && ! ResidentLinkRequest::query()->where('resident_id', $this->id)
                ->where('status', ResidentLinkRequest::APPROVED)->exists();
    }

    public function identityStatus(): string
    {
        $status = $this->user_id !== null && ! $this->user?->hasBarangayCredentials()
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
