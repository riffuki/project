<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditSecurityLog extends Model
{
    protected $table = 'audit_security_logs';
    public const UPDATED_AT = null;
    protected $fillable = ['guard_name', 'user_id', 'action', 'ip_address', 'user_agent', 'payload'];
    protected function casts(): array
    {
        return ['payload' => 'array', 'created_at' => 'datetime'];
    }
}
