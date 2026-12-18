<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminTwoFactorVerified extends EnsureTwoFactorVerified
{
    public function handle(Request $request, Closure $next, string $guard = 'admin'): Response
    {
        return parent::handle($request, $next, 'admin');
    }
}
