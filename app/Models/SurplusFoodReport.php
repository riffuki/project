<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SurplusFoodReport extends Model
{
    protected $fillable = ['report_code', 'partner_id', 'food_category_id', 'food_name', 'quantity_kg', 'condition', 'expired_estimate', 'pickup_schedule', 'status', 'notes'];
    protected function casts(): array
    {
        return ['quantity_kg' => 'decimal:2', 'expired_estimate' => 'datetime', 'pickup_schedule' => 'datetime'];
    }

    public function partner() { return $this->belongsTo(Partner::class); }
    public function foodCategory() { return $this->belongsTo(FoodCategory::class); }
    public function bill() { return $this->hasOne(RetributionBill::class, 'surplus_report_id'); }
    public function distributionLogs() { return $this->hasMany(DistributionLog::class, 'surplus_report_id'); }
}
