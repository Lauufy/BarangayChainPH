<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\EmployeeProfile;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\OtpService;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    private const MAX_ATTEMPTS = 3;          // wrong attempts before a lock starts (per account + IP)

    private const MAX_IP_ATTEMPTS = 20;      // wrong attempts per IP, any account

    private const IP_LOCK_SECONDS = 300;     // IP lock: 5 minutes

    private const ATTEMPT_WINDOW = 900;      // failed attempts are forgotten after 15 min of no tries

    private const BASE_LOCK_SECONDS = 180;   // 1st lock: 3 minutes

    private const STEP_LOCK_SECONDS = 60;    // each next lock: +1 minute

    private const MAX_LOCK_SECONDS = 300;    // never more than 5 minutes

    private const STRIKE_MEMORY = 3600;      // lock count resets after 1 hour without a lock

    private const STAFF_2FA_REQUIRED = false;

    public function create()
    {
        return view('auth.login');
    }

    public function store(Request $request, OtpService $otps)
    {
        $byPhone = $request->input('mode') === 'phone';
        $field = $byPhone ? 'phone' : 'identifier';

        if ($byPhone) {
            $request->merge(['phone' => Phone::normalize($request->input('phone')) ?? $request->input('phone')]);

            $data = $request->validate([
                'phone' => ['required', 'regex:/^\+639\d{9}$/'],
                'password' => ['required', 'string'],
            ], ['phone.regex' => 'Enter a valid mobile number.']);
        } else {
            $data = $request->validate([
                'identifier' => ['required', 'string', 'max:255'],
                'password' => ['required', 'string'],
            ]);
        }

        $ip = $request->ip();
        $normalized = Str::lower(trim($data[$field]));
        $hash = sha1($normalized).'|'.$ip;

        $attemptKey = 'login|'.$hash;          // counts wrong attempts
        $lockKey = 'login-lock|'.$hash;        // holds the lock end time
        $strikeKey = 'login-strikes|'.$hash;   // how many locks so far
        $ipKey = 'login-ip|'.$ip;

        $idLog = [
            'identifier_type' => $byPhone ? 'phone' : 'email_or_employee_id',
            'identifier_ref' => substr(hash_hmac('sha256', $normalized, (string) config('app.key')), 0, 16),
        ];

        if ($locked = $this->lockedFor($lockKey, $ipKey)) {
            $this->audit('login.lockout', null, $idLog + ['seconds' => $locked]);
            $this->lockout($locked);
        }

        if ($byPhone) {
            $user = User::where('phone', $data['phone'])->first();
        } else {
            $identifier = trim($data['identifier']);

            $employee = EmployeeProfile::with('user')
                ->where('employee_id', strtoupper($identifier))
                ->first();

            $user = $employee?->user
                ?? User::whereRaw('LOWER(email) = ?', [Str::lower($identifier)])->first();
        }

        if ($user && filled($user->password)) {
            $passwordOk = Hash::check($data['password'], $user->password);
        } else {
            // Spend the same time as a real check so response time doesn't reveal the account.
            Hash::make(Str::random(16));
            $passwordOk = false;
        }

        if (! $passwordOk) {
            RateLimiter::hit($ipKey, self::IP_LOCK_SECONDS);
            RateLimiter::hit($attemptKey, self::ATTEMPT_WINDOW);

            // Reached the limit: start a lock (3 min, then 4, then 5 max).
            if (RateLimiter::attempts($attemptKey) >= self::MAX_ATTEMPTS) {
                $this->startLock($attemptKey, $lockKey, $strikeKey);
            }

            if ($locked = $this->lockedFor($lockKey, $ipKey)) {
                $this->audit('login.lockout', $user, $idLog + ['seconds' => $locked]);
                $this->lockout($locked);
            }

            $left = max(0, self::MAX_ATTEMPTS - RateLimiter::attempts($attemptKey));

            $this->audit('login.failed', $user, $idLog);

            $attemptsLeft = "You have {$left} ".Str::plural('attempt', $left).' left.';

            // Account exists -> only the password is wrong.
            if ($user) {
                $this->failLogin(['password' => 'Incorrect password.'], $attemptsLeft);
            }

            // Account not found -> highlight both fields.
            $this->failLogin([
                $field => $byPhone ? 'Incorrect mobile number.' : 'Incorrect email or employee ID.',
                'password' => 'Incorrect password.',
            ], $attemptsLeft);
        }

        RateLimiter::clear($attemptKey);
        Cache::forget($lockKey);
        Cache::forget($strikeKey);
        $request->session()->regenerate();

        if (! in_array($user->role, ['admin', 'staff', 'citizen'], true)) {
            $this->audit('auth.login_blocked', $user, ['reason' => 'invalid_role']);
            $this->fail($field, 'This account cannot log in.');
        }

        if ($user->status !== 'active') {
            $this->audit('auth.login_blocked', $user, ['reason' => 'status_'.$user->status]);
            $this->fail($field, 'This account is '.$user->status.'. Please contact the barangay office.');
        }

        $isStaff = in_array($user->role, ['admin', 'staff'], true);

        // No long-lived "remember me" cookie for privileged accounts.
        $remember = $request->boolean('remember') && ! $isStaff;
        $citizenTwoFactor = $user->isCitizen() && $user->two_factor_enabled;

        if ($byPhone && ! $user->phone_verified_at && ! $citizenTwoFactor) {
            $request->session()->put('otp', $otps->startLogin($user, 'sms', $remember));

            return redirect()->route('verification.otp.show')
                ->with('success', 'We sent a verification code to '.$otps->mask('sms', $user->phone).'.');
        }

        $needsTwoFactor = $user->two_factor_enabled || (self::STAFF_2FA_REQUIRED && $isStaff);

        if (! $needsTwoFactor) {
            Auth::login($user, $remember);

            return redirect()
                ->route($user->role === 'citizen' ? 'citizen.dashboard' : 'admin.dashboard')
                ->with('success', 'You are now logged in successfully.');
        }

        if ($byPhone && ! $citizenTwoFactor) {
            $request->session()->put('otp', $otps->startLogin($user, 'sms', $remember));

            return redirect()->route('verification.otp.show')
                ->with('success', 'We sent a verification code to '.$otps->mask('sms', $user->phone).'.');
        }

        $channels = $otps->channelsFor($user, $citizenTwoFactor);

        if (! $channels) {
            $this->fail('password', $citizenTwoFactor
                ? 'Two-factor login needs a verified email address or mobile number. Please contact the barangay office.'
                : 'No email or verified mobile number is saved for this account.');
        }

        if ($user->email && ! $user->email_verified_at && ! $citizenTwoFactor) {
            $request->session()->put('otp', $otps->startLogin($user, 'email', $remember));

            return redirect()->route('verification.otp.show')
                ->with('success', 'We sent an email verification code to '.$otps->mask('email', $user->email).'.');
        }

        if (count($channels) > 1) {
            $request->session()->put('login_pending', [
                'user_id' => $user->id,
                'remember' => $remember,
                'expires' => now()->addMinutes(10)->timestamp,
                'verified_only' => $citizenTwoFactor,
            ]);

            return redirect()->route('two-factor.choose');
        }

        $request->session()->put('otp', $otps->startLogin($user, array_key_first($channels), $remember));

        return redirect()->route('verification.otp.show')
            ->with('success', 'We sent a verification code to '.reset($channels).'.');
    }

    public function destroy(Request $request)
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()
            ->route('home')
            ->with('success', 'You have been logged out successfully.')
            ->withHeaders([
                'Cache-Control' => 'no-cache, no-store, max-age=0, must-revalidate',
                'Pragma' => 'no-cache',
                'Expires' => 'Sat, 01 Jan 1990 00:00:00 GMT',
            ]);
    }

    private function audit(string $action, ?User $user, array $values = []): void
    {
        try {
            // Adjust to your AuditLogger::log() signature. It must accept a null subject.
            app(AuditLogger::class)->log($action, $user, newValues: $values + ['ip_address' => request()->ip()]);
        } catch (\Throwable $e) {
            report($e); // A logging failure must never reveal whether an account exists.
        }
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    /**
     * Short messages go under the fields (and turn them red).
     * The attempts left use the 'login' key, which is not tied to an input, so it shows in the top summary only.
     */
    private function failLogin(array $fieldErrors, string $summary): never
    {
        throw ValidationException::withMessages($fieldErrors + ['login' => $summary]);
    }

    /** Seconds left on the account lock or the IP lock, or 0 if neither is active. */
    private function lockedFor(string $lockKey, string $ipKey): int
    {
        $seconds = 0;

        $until = (int) Cache::get($lockKey, 0);
        if ($until > time()) {
            $seconds = $until - time();
        }

        if (RateLimiter::tooManyAttempts($ipKey, self::MAX_IP_ATTEMPTS)) {
            $seconds = max($seconds, RateLimiter::availableIn($ipKey));
        }

        return $seconds;
    }

    /** 1st lock = 3 min, 2nd = 4 min, 3rd and later = 5 min. */
    private function startLock(string $attemptKey, string $lockKey, string $strikeKey): void
    {
        $strikes = (int) Cache::get($strikeKey, 0) + 1;
        Cache::put($strikeKey, $strikes, self::STRIKE_MEMORY);

        $seconds = min(
            self::BASE_LOCK_SECONDS + self::STEP_LOCK_SECONDS * ($strikes - 1),
            self::MAX_LOCK_SECONDS
        );

        Cache::put($lockKey, time() + $seconds, $seconds);
        RateLimiter::clear($attemptKey); // next round starts with 3 fresh attempts
    }

    private function lockout(int $seconds): never
    {
        // The login page reads this to disable the button and show the countdown.
        session()->flash('lockout_seconds', $seconds);

        $minutes = (int) ceil($seconds / 60);

        // 'login' is not tied to any input, so it shows only in the general error box.
        throw ValidationException::withMessages([
            'login' => 'Too many failed attempts. Please try again in '.$minutes.' '.Str::plural('minute', $minutes).'.',
        ]);
    }
}