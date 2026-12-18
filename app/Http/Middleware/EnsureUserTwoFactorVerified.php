<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserTwoFactorVerified extends EnsureTwoFactorVerified
{
    public function handle(Request $request, Closure $next, string $guard = 'user'): Response
    {
        return parent::handle($request, $next, 'user');
    }
}
