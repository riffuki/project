<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Application service bindings can be registered here.
    }

    public function boot(): void
    {
        // Role-specific login and OTP throttles are enforced in GuardAuthController
        // so rejected attempts can be recorded in audit_security_logs.
    }
}
