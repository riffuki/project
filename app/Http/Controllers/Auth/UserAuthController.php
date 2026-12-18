<?php

namespace App\Http\Controllers\Auth;

class UserAuthController extends GuardAuthController
{
    protected function guardName(): string
    {
        return 'user';
    }
}
