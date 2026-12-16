<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BumpsSyncVersion;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * Stores a citizen's request for a barangay service or certificate.
 *
 * @property int $id
 * @property string $reference_number
 * @property string $status
 * @property string|null $rejection_reason
 */
#[Fillable([
    'user_id',
    'citizen_profile_id',
    'submission_channel',
    'submitted_by',
    'verification_method',
    'identity_checked_by',
    'identity_checked_at',
    'consent_method',
    'consent_confirmed_by',
    'consent_confirmed_at',
    'civil_status',
    'details',
    'contact_number',
    'reference_number',
    'service_type',
    'request_type',
    'original_issued_document_id',
    'applicant_name',
    'address',
    'age',
    'purpose',
    'status',
    'processed_by',
    'processed_at',
    'approved_at',
    'cancellation_reason',
    'cancelled_at',
    'rejection_reason',
    'permit_number',
    'print_count',
    'print_limit',
])]
class ServiceRequest extends Model
{
    use Auditable, BumpsSyncVersion, HasFactory;

    // Service types (must match 'type' in config/barangay_services.php)
    public const CERTIFICATE_OF_INDIGENCY = 'certificate_of_indigency';

    public const BARANGAY_CLEARANCE = 'barangay_clearance';

    public const CERTIFICATE_OF_RESIDENCY = 'certificate_of_residency';

    public const BUSINESS_CLEARANCE = 'business_clearance';

    public const COMMUNITY_TAX_CERTIFICATE = 'community_tax_certificate';

    public const TYPE_NEW = 'new';

    public const TYPE_REISSUE = 'reissue';

    // Statuses
    public const PENDING = 'pending';

    public const RESUBMISSION_REQUIRED = 'resubmission_required';

    public const PROCESSING = 'processing';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const CANCELLED = 'cancelled';

    // Default number of prints allowed per approved request
    public const MAX_PRINTS = 2;

    protected function casts(): array
    {
        return [
            'original_fee' => 'integer',
            'discount_amount' => 'integer',
            'total_due' => 'integer',
            'age' => 'integer',
            'details' => 'array',
            'print_count' => 'integer',
            'print_limit' => 'integer',
            'processed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'approved_at' => 'datetime',
            'identity_checked_at' => 'datetime',
            'consent_confirmed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function citizenProfile(): BelongsTo
    {
        return $this->belongsTo(CitizenProfile::class);
    }

    public function scopeVisibleToCitizen(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $owned) use ($user): void {
            $owned->where('service_requests.user_id', $user->id);

            if ($user->isIdentityVerified()) {
                $owned->orWhere(function (Builder $walkIn) use ($user): void {
                    $walkIn->whereNull('service_requests.user_id')
                        ->where('service_requests.submission_channel', 'walk_in')
                        ->whereHas('citizenProfile', fn (Builder $profile) => $profile->activeInRegistry()->where('user_id', $user->id));

                    if ($user->hasBarangayCredentials() && ! $user->resident_password_setup_required) {
                        return;
                    }

                    $walkIn->whereExists(ResidentLinkRequest::query()->selectRaw('1')
                        ->whereColumn('resident_link_requests.resident_id', 'service_requests.citizen_profile_id')
                        ->where('resident_link_requests.user_id', $user->id)
                        ->where('resident_link_requests.status', ResidentLinkRequest::APPROVED));
                });
            }
        });
    }

    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function identityChecker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'identity_checked_by');
    }

    public function consentConfirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'consent_confirmed_by');
    }

    public function verificationLogs(): HasMany
    {
        return $this->hasMany(VerificationLog::class);
    }

    public function ticket(): HasOne
    {
        return $this->hasOne(Ticket::class);
    }

    public function issuedDocuments(): HasMany
    {
        return $this->hasMany(IssuedDocument::class);
    }

    public function originalIssuedDocument(): BelongsTo
    {
        return $this->belongsTo(IssuedDocument::class);
    }

    public function isReissue(): bool
    {
        return $this->request_type === self::TYPE_REISSUE;
    }

    public function hasConfirmedDocument(): bool
    {
        if ($this->status !== self::APPROVED) {
            return false;
        }

        $record = $this->issuedDocuments()->whereNull('revoked_at')->latest('version')
            ->with('blockchainRecord')->first()?->blockchainRecord;

        return $record?->recorded_at !== null && $record->revoked_at === null;
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(PermitRevision::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ServiceRequestDocument::class);
    }

    public static function generatePermitNumber(): string
    {
        $prefix = config('app.permit_mode') === 'official' ? 'PERMIT-' : IssuedDocument::BETA_PREFIX;

        return $prefix.now('Asia/Manila')->format('Ymd').'-'.Str::upper(Str::random(8));
    }

    /** This request's entry in config/barangay_services.php (empty if the service was removed). */
    public function serviceConfig(): array
    {
        return collect(config('barangay_services.services'))->firstWhere('type', $this->service_type) ?? [];
    }

    public function serviceTitle(): string
    {
        return $this->serviceConfig()['title'] ?? 'Barangay Document';
    }

    /** Citizens can cancel only while pending and within two hours of submitting. */
    public function isCancellable(): bool
    {
        return $this->status === self::PENDING
            && (bool) $this->created_at?->gt(now()->subHours(2));
    }

    public function qualifiesForSeniorCedula(): bool
    {
        if ($this->service_type !== self::COMMUNITY_TAX_CERTIFICATE) {
            return false;
        }

        // Compare calendar dates in Manila, even if the application is approved on a birthday.
        $birth = $this->citizenProfile?->date_of_birth;
        if ($birth) {
            return $birth->toDateString() <= now('Asia/Manila')->subYearsNoOverflow(Discount::SENIOR_AGE)->toDateString();
        }

        // Accountless walk-ins and legacy records only have the recorded age.
        return $this->age !== null && $this->age >= Discount::SENIOR_AGE;
    }

    public function paymentCleared(): bool
    {
        return ($this->payment_status === 'free' && $this->total_due === 0)
            || ($this->payment_status === 'paid' && $this->total_due > 0);
    }

    public function discount(): BelongsTo
    {
        return $this->belongsTo(Discount::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function canPrint(): bool
    {
        if (! $this->paymentCleared()) {
            return false;
        }

        return $this->status === self::APPROVED
            && $this->print_count < $this->effectivePrintLimit();
    }

    public function printsRemaining(): int
    {
        return max(0, $this->effectivePrintLimit() - $this->print_count);
    }

    public function effectivePrintLimit(): int
    {
        return $this->print_limit ?? self::MAX_PRINTS;
    }
}
