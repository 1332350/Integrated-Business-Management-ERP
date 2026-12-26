<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PosSessionMovement extends Model
{
    protected $fillable = ['tenant_id', 'company_id', 'session_id', 'movement_type', 'amount', 'reason', 'actor_id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4'];
    }
}
