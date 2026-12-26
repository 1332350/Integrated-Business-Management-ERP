<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PosTerminal extends Model
{
    use SoftDeletes;

    protected $fillable = ['tenant_id', 'company_id', 'branch_id', 'warehouse_id', 'terminal_code', 'terminal_name', 'receipt_settings', 'payment_methods', 'authorized_cashier_ids', 'is_active'];

    protected function casts(): array
    {
        return ['receipt_settings' => 'array', 'payment_methods' => 'array', 'authorized_cashier_ids' => 'array', 'is_active' => 'boolean'];
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(PosSession::class, 'terminal_id');
    }
}
