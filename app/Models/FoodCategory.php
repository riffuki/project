<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FoodCategory extends Model
{
    protected $fillable = ['name', 'base_retribution_rate_per_kg', 'description'];
    protected function casts(): array
    {
        return ['base_retribution_rate_per_kg' => 'decimal:2'];
    }

    public function surplusReports() { return $this->hasMany(SurplusFoodReport::class); }
}
