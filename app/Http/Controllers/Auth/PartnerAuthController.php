<?php

namespace App\Http\Controllers\Auth;

class PartnerAuthController extends GuardAuthController
{
    protected function guardName(): string
    {
        return 'partner';
    }
}
