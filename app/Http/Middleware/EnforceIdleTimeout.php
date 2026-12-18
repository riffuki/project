<?php

namespace App\Http\Middleware;

use App\Support\Audit;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnforceIdleTimeout
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = str_starts_with($request->path(), 'sys-core-portal') ? 'admin'
            : (str_starts_with($request->path(), 'field-ops') ? 'officer'
                : 'user');

        if (Auth::guard($guard)->check() && $request->session()->get('2fa.verified.'.$guard)) {
            $now = now()->timestamp;
            $last = (int) $request->session()->get('security.last_activity.'.$guard, $now);
            $idleLimit = max(60, (int) config('security.idle_timeout_seconds', 900));

            if (($now - $last) >= $idleLimit) {
                $userId = (int) Auth::guard($guard)->id();
                Audit::record($request, $guard, 'idle_timeout_logout', [
                    'idle_seconds' => $now - $last,
                ], $userId);

                Auth::guard($guard)->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                if ($request->expectsJson()) {
                    return response()->json([
                        'message' => 'Sesi berakhir karena tidak ada aktivitas selama 15 menit.',
                        'redirect' => route($guard.'.login'),
                    ], 401);
                }

                return redirect()->route($guard.'.login')->withErrors([
                    'email' => 'Sesi berakhir karena tidak ada aktivitas selama 15 menit. Silakan login kembali.',
                ]);
            }

            $request->session()->put('security.last_activity.'.$guard, $now);
        }

        return $next($request);
    }
}
