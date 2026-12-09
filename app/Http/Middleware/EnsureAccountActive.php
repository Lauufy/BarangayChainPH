<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountActive
{
    // Logs out a signed-in user whose account is no longer active
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ($user->status !== 'active' || $user->resident_password_setup_required)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'identifier' => $user->status !== 'active'
                    ? 'This account is '.$user->status.'. Please contact the barangay office.'
                    : 'Set a new password before accessing your resident account.',
            ]);
        }

        return $next($request);
    }
}
