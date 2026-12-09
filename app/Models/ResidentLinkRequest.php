<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'resident_id', 'verification_id', 'reviewed_by', 'status', 'rejection_reason', 'reviewed_at'])]
class ResidentLinkRequest extends Model
{
    use HasFactory;

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const REASONS = [
        'check_id' => 'Check your Resident ID with the barangay office, then submit a new request.',
        'identity' => 'Contact the barangay office to confirm your identity details before submitting another request.',
        'profile_conflict' => 'Contact the barangay office so staff can review the records associated with your account.',
    ];

    protected $dateFormat = 'Y-m-d H:i:sP';

    public function freshTimestamp(): CarbonInterface
    {
        return now('UTC');
    }

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function resident(): BelongsTo
    {
        return $this->belongsTo(CitizenProfile::class, 'resident_id');
    }
}
