<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PosSession extends Model
{
    protected $fillable = ['tenant_id', 'company_id', 'branch_id', 'terminal_id', 'cashier_id', 'opening_float', 'expected_cash', 'actual_cash', 'cash_difference', 'status', 'opened_at', 'closed_at', 'closed_by'];

    protected function casts(): array
    {
        return ['opening_float' => 'decimal:4', 'expected_cash' => 'decimal:4', 'actual_cash' => 'decimal:4', 'cash_difference' => 'decimal:4', 'opened_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function terminal(): BelongsTo
    {
        return $this->belongsTo(PosTerminal::class, 'terminal_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(PosSessionMovement::class, 'session_id');
    }
}
