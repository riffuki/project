<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureGuardAuthenticated
{
    public function handle(Request $request, Closure $next, string $guard): Response
    {
        abort_unless(in_array($guard, ['admin', 'officer', 'user'], true), 404);

        if (! Auth::guard($guard)->check()) {
            return redirect()->route($guard.'.login');
        }

        Auth::shouldUse($guard);
        return $next($request);
    }
}
