<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;

    protected $table = 'users';

    protected $fillable = [
        'user_type', 'name', 'email', 'password', 'phone', 'logo_path', 'status',
        'two_factor_secret', 'two_factor_enabled', 'is_active',
    ];

    protected $hidden = ['password', 'two_factor_secret', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'two_factor_enabled' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function partner()
    {
        return $this->hasOne(Partner::class, 'user_id');
    }

    public function recipient()
    {
        return $this->hasOne(Recipient::class, 'user_id');
    }
}
