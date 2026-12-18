<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class Admin extends Authenticatable
{
    use Notifiable;

    protected $table = 'admins';
    protected $fillable = ['name', 'email', 'password', 'two_factor_secret', 'two_factor_enabled', 'is_active', 'last_login_ip'];
    protected $hidden = ['password', 'two_factor_secret', 'remember_token'];
    protected function casts(): array
    {
        return ['password' => 'hashed', 'two_factor_enabled' => 'boolean', 'is_active' => 'boolean'];
    }
}
