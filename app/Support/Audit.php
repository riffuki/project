<?php

namespace App\Support;

use App\Models\AuditSecurityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class Audit
{
    public static function record(Request $request, string $guard, string $action, array $payload = [], ?int $userId = null): void
    {
        $userId ??= Auth::guard($guard)->id();
        AuditSecurityLog::create([
            'guard_name' => $guard,
            'user_id' => $userId,
            'action' => $action,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 2000),
            'payload' => $payload,
        ]);
    }
}
