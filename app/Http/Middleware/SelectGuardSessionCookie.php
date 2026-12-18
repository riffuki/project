<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SelectGuardSessionCookie
{
    public function handle(Request $request, Closure $next): Response
    {
        $path = '/'.ltrim($request->path(), '/');
        $matchesPrefix = static fn (string $prefix): bool => $path === $prefix || str_starts_with($path, $prefix.'/');
        $cookie = match (true) {
            $matchesPrefix('/sys-core-portal') => 'surplus_admin_session',
            $matchesPrefix('/field-ops') => 'surplus_officer_session',
            $matchesPrefix('/user-portal') => 'surplus_user_session',
            default => 'surplus_unassigned_session',
        };

        config(['session.cookie' => $cookie]);
        // Rebuild the session store with the cookie name selected for this request.
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        // Prevent a cached SessionGuard from retaining another prefix's session store
        // under long-lived workers such as Octane. Guards are recreated after StartSession.
        \Illuminate\Support\Facades\Auth::forgetGuards();

        return $next($request);
    }
}
