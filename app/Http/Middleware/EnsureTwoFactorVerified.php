<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureTwoFactorVerified
{
    public function handle(Request $request, Closure $next, string $guard): Response
    {
        abort_unless(in_array($guard, ['admin', 'officer', 'user'], true), 404);

        $currentUser = Auth::guard($guard)->user();
        $accountActive = $currentUser && match ($guard) {
            'admin', 'officer' => (bool) $currentUser->is_active,
            'user' => (bool) $currentUser->is_active && (
                ($currentUser->user_type === 'mitra' && $currentUser->partner && $currentUser->partner->status === 'verified') ||
                ($currentUser->user_type === 'penerima' && $currentUser->recipient && $currentUser->recipient->is_active)
            ),
            default => false,
        };
        if (! $accountActive) {
            Auth::guard($guard)->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            return redirect()->route($guard.'.login');
        }

        $verified = (bool) $request->session()->get('2fa.verified.'.$guard, false);
        $pendingGuard = $request->session()->get('2fa.pending.guard');

        if ($verified && Auth::guard($guard)->check()) {
            Auth::shouldUse($guard);
            return $next($request);
        }

        if (Auth::guard($guard)->check() && $pendingGuard === $guard) {
            return redirect()->route($guard.'.two-factor.show');
        }

        Auth::guard($guard)->logout();
        $request->session()->forget(['2fa.verified.'.$guard, '2fa.pending.guard', '2fa.pending.user_id', '2fa.otp_hash', '2fa.otp_expires_at']);
        return redirect()->route($guard.'.login');
    }
}
