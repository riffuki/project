<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Partner extends Model
{
    protected $table = 'partners';
    protected $fillable = [
        'user_id', 'business_name', 'business_type', 'nib_license', 'address', 'zone', 'email', 'phone', 'status',
    ];

    public function user() { return $this->belongsTo(User::class); }
    public function surplusReports() { return $this->hasMany(SurplusFoodReport::class); }
    public function bills() { return $this->hasMany(RetributionBill::class); }
}
