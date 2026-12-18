<?php

namespace App\Http\Controllers\Auth;

class AdminAuthController extends GuardAuthController
{
    protected function guardName(): string
    {
        return 'admin';
    }
}
