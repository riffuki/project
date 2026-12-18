<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserType
{
    public function handle(Request $request, Closure $next, string $type): Response
    {
        abort_unless(in_array($type, ['mitra', 'penerima'], true), 404);
        $user = Auth::guard('user')->user();
        abort_unless($user && $user->user_type === $type, 404);

        if ($type === 'mitra') {
            abort_unless($user->partner && $user->partner->status === 'verified', 403);
        } else {
            abort_unless($user->recipient && $user->recipient->is_active, 403);
        }

        return $next($request);
    }
}
