<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RetributionBill extends Model
{
    protected $fillable = ['invoice_number', 'surplus_report_id', 'partner_id', 'officer_id', 'total_weight_kg', 'rate_applied', 'total_amount', 'payment_status', 'payment_method', 'paid_at'];
    protected function casts(): array
    {
        return ['total_weight_kg' => 'decimal:2', 'rate_applied' => 'decimal:2', 'total_amount' => 'decimal:2', 'paid_at' => 'datetime'];
    }

    public function surplusReport() { return $this->belongsTo(SurplusFoodReport::class, 'surplus_report_id'); }
    public function partner() { return $this->belongsTo(Partner::class); }
    public function officer() { return $this->belongsTo(Officer::class); }
}
