<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePartnerTwoFactorVerified extends EnsureTwoFactorVerified
{
    public function handle(Request $request, Closure $next, string $guard = 'partner'): Response
    {
        return parent::handle($request, $next, 'partner');
    }
}
