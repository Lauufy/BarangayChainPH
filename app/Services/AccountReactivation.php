<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AccountReactivation
{
    public const SESSION = 'account_reactivation';

    public const EXPIRED_MESSAGE = 'Your account can no longer be reactivated. Please contact the admin/staff.';

    public function __construct(private AuditLogger $audit) {}

    public function begin(Request $request, User $user, string $field, bool $remember = false): RedirectResponse
    {
        if ($user->isStaff()) {
            return redirect()->route('login')->withErrors([$field => 'Your staff account is deactivated. Please contact an administrator to reactivate it.']);
        }

        $deadline = $user->reactivationDeadline();
        if ($deadline->timestamp <= now()->timestamp) {
            return redirect()->route('login')->withErrors([$field => self::EXPIRED_MESSAGE]);
        }

        if ($user->resident_password_setup_required || $user->google_password_setup_required) {
            return redirect()->route('login')->withErrors([$field => 'Please contact the barangay office to reactivate your account.']);
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->put(self::SESSION, [
            'user_id' => $user->id,
            'proof' => $this->proof($user),
            'deadline' => $deadline->timestamp,
            'expires' => now()->addMinutes(20)->timestamp,
            'remember' => $remember,
        ]);

        return redirect()->route('account.reactivation.show');
    }

    public function forget(Request $request): void
    {
        $request->session()->forget(self::SESSION);
        if ($request->session()->get('otp.purpose') === 'reactivation') {
            $request->session()->forget('otp');
        }
    }

    public function user(Request $request, bool $lock = false): User
    {
        if ($request->user()) {
            $this->reject($request, 'Sign out before reactivating another account.');
        }

        $pending = $request->session()->get(self::SESSION);
        $now = now()->timestamp;
        if ($pending && $pending['deadline'] <= $now) {
            $this->reject($request, self::EXPIRED_MESSAGE);
        }
        if (! $pending || $pending['expires'] <= $now) {
            $this->reject($request, 'Your reactivation session expired. Please sign in again.');
        }

        $query = User::query();
        $user = ($lock ? $query->lockForUpdate() : $query)->find($pending['user_id']);
        if (! $user?->isCitizen() || ! $user->isSelfDeactivated() || ! hash_equals($pending['proof'], $this->proof($user))) {
            $this->reject($request, 'Your reactivation session ended. Please sign in again.');
        }
        if ($user->reactivationDeadline()->timestamp <= now()->timestamp) {
            $this->reject($request, self::EXPIRED_MESSAGE);
        }

        return $user;
    }

    public function otpUser(Request $request, array $otp, bool $lock = false): User
    {
        $user = $this->user($request, $lock);
        $target = $otp['channel'] === 'email'
            ? ($user->email_verified_at ? $user->email : null)
            : ($user->phone_verified_at ? $user->phone : null);

        if ($otp['payload']['user_id'] !== $user->id || $target !== $otp['to']) {
            $this->reject($request, 'Your reactivation session ended. Please sign in again.');
        }

        return $user;
    }

    public function finish(Request $request, array $otp): RedirectResponse
    {
        $user = DB::transaction(function () use ($request, $otp): User {
            $user = $this->otpUser($request, $otp, lock: true);
            if ($otp['expires'] < now()->timestamp) {
                throw ValidationException::withMessages(['otp' => 'The verification code is invalid or expired.']);
            }
            $user->forceFill(['status' => 'active', 'deactivated_at' => null])->saveQuietly();
            $this->audit->logStatusChange($user, 'inactive', 'active', 'Citizen reactivated their account using a verified code.', $user);

            return $user;
        });

        $remember = (bool) $request->session()->get(self::SESSION.'.remember', false);
        $this->forget($request);
        Auth::login($user, $remember);
        $request->session()->regenerate();

        return redirect()->route('citizen.dashboard')->with('success', 'Your account has been reactivated.');
    }

    private function proof(User $user): string
    {
        return hash_hmac('sha256', json_encode([
            $user->id, $user->password, $user->getRememberToken(), $user->google_id, $user->role, $user->deactivated_at->timestamp,
            $user->resident_password_setup_required, $user->google_password_setup_required,
        ], JSON_THROW_ON_ERROR), (string) config('app.key'));
    }

    private function reject(Request $request, string $message): never
    {
        $this->forget($request);

        throw new HttpResponseException(redirect()->route('login')->withErrors(['identifier' => $message]));
    }
}
