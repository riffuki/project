<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Recipient extends Model
{
    protected $fillable = [
        'user_id', 'name', 'recipient_type', 'address', 'contact_person', 'phone', 'zone', 'is_active',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function user() { return $this->belongsTo(User::class); }

    public function distributionLogs()
    {
        return $this->hasMany(DistributionLog::class);
    }
}
