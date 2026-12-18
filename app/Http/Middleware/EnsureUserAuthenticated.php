<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserAuthenticated extends EnsureGuardAuthenticated
{
    public function handle(Request $request, Closure $next, string $guard = 'user'): Response
    {
        return parent::handle($request, $next, 'user');
    }
}
