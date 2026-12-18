<?php

namespace App\Http\Controllers\Auth;

class OfficerAuthController extends GuardAuthController
{
    protected function guardName(): string
    {
        return 'officer';
    }
}
