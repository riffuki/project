<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DistributionLog extends Model
{
    protected $fillable = ['surplus_report_id', 'officer_id', 'recipient_id', 'recipient_name', 'recipient_type', 'distributed_weight_kg', 'proof_photo_path', 'distributed_at', 'received_confirmed_at', 'received_confirmation_user_id', 'confirmation_required'];
    protected function casts(): array
    {
        return ['distributed_weight_kg' => 'decimal:2', 'distributed_at' => 'datetime', 'received_confirmed_at' => 'datetime', 'confirmation_required' => 'boolean'];
    }

    public function surplusReport() { return $this->belongsTo(SurplusFoodReport::class, 'surplus_report_id'); }
    public function officer() { return $this->belongsTo(Officer::class); }
    public function recipient() { return $this->belongsTo(Recipient::class); }
    public function confirmedByUser() { return $this->belongsTo(User::class, 'received_confirmation_user_id'); }
}
