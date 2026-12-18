<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureOfficerTwoFactorVerified extends EnsureTwoFactorVerified
{
    public function handle(Request $request, Closure $next, string $guard = 'officer'): Response
    {
        return parent::handle($request, $next, 'officer');
    }
}
