<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Notifications\BlockchainHealthAlert;
use App\Services\SupabaseStorage;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable([
    'name',
    'email',
    'email_verified_at',
    'consent_given_at',
    'privacy_policy_version',
    'consent_ip',
    'phone',
    'phone_verified_at',
    'password',
    'google_id',
    'role',
    'status',
])]
#[Hidden([
    'password',
    'remember_token',
])]

/** Represents an authenticated citizen or staff account. */
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasFactory, Notifiable;

    public const DEACTIVATION_GRACE_DAYS = 30;

    protected $attributes = [
        'status' => 'active',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'consent_given_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'password' => 'hashed',
            'google_password_setup_required' => 'boolean',
            'permissions' => 'array',
            'two_factor_enabled' => 'boolean',
            'deactivated_at' => 'datetime',
            'barangay_credentials_issued_at' => 'datetime',
            'resident_password_setup_required' => 'boolean',
        ];
    }

    public function isCitizen(): bool
    {
        return $this->role === 'citizen';
    }

    public function requiresTwoFactor(): bool
    {
        if ($this->hasBarangayCredentials() && blank($this->email) && blank($this->phone)) {
            return false;
        }

        return (bool) $this->two_factor_enabled || ($this->isCitizen() && (
            (filled($this->email) && $this->email_verified_at)
            || (filled($this->phone) && $this->phone_verified_at)
        ));
    }

    public function hasBarangayCredentials(): bool
    {
        return $this->isCitizen() && $this->barangay_credentials_issued_at !== null;
    }

    protected function barangayCredentialsIssuedAt(): Attribute
    {
        return Attribute::set(fn (CarbonInterface $date) => $date->format('Y-m-d H:i:sP'));
    }

    protected function deactivatedAt(): Attribute
    {
        return Attribute::set(fn (?CarbonInterface $date) => $date?->format('Y-m-d H:i:sP'));
    }

    public function isSelfDeactivated(): bool
    {
        return $this->status === 'inactive' && $this->deactivated_at !== null && ($this->isCitizen() || $this->isStaff());
    }

    public function reactivationDeadline(): CarbonInterface
    {
        return $this->deactivated_at->copy()->utc()->addDays(self::DEACTIVATION_GRACE_DAYS);
    }

    public function isStaff(): bool
    {
        return $this->role === 'staff';
    }

    public function adminNotifications(): MorphMany
    {
        $notifications = $this->notifications();
        if (! $this->hasPermission('contracts.view')) {
            $notifications->where('type', '!=', BlockchainHealthAlert::class);
        }

        return $notifications;
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    // Admins can do everything. Staff can only do what was granted to them.
    public function hasPermission(string $permission): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        foreach (config('permissions.actions') as $module => $actions) {
            if (isset($actions[$permission]) && ! in_array($module, $this->permissions ?? [], true)) {
                return false;
            }
        }

        return $this->isStaff() && in_array($permission, $this->permissions ?? [], true);
    }

    public function citizenProfile(): HasOne
    {
        return $this->hasOne(CitizenProfile::class);
    }

    public function employeeProfile(): HasOne
    {
        return $this->hasOne(EmployeeProfile::class);
    }

    // All identity verification applications of this user
    public function identityVerifications(): HasMany
    {
        return $this->hasMany(IdentityVerification::class);
    }

    // The most recent application (or null if the citizen never submitted)
    public function latestIdentityVerification(): HasOne
    {
        return $this->hasOne(IdentityVerification::class)->latestOfMany();
    }

    public function currentIdentityVerification(): ?IdentityVerification
    {
        if (! $this->hasBarangayCredentials()) {
            return $this->latestIdentityVerification;
        }

        $profile = $this->citizenProfile;
        $verification = $profile?->latestIdentityVerification;

        return $profile?->superseded_by_profile_id === null && $verification?->isInPerson() ? $verification : null;
    }

    // Returns: unverified, pending, verified, or rejected
    public function identityStatus(): string
    {
        $status = $this->currentIdentityVerification()?->status;

        return $status === IdentityVerification::DRAFT ? 'unverified' : ($status ?? 'unverified');
    }

    // True only after staff or admin approved the application
    public function isIdentityVerified(): bool
    {
        return $this->identityStatus() === IdentityVerification::VERIFIED;
    }

    protected function avatarUrl(): Attribute
    {
        return Attribute::get(function () {
            $path = $this->employeeProfile?->photo_path ?? $this->citizenProfile?->photo_path;

            return app(SupabaseStorage::class)->url($path);
        });
    }
}
