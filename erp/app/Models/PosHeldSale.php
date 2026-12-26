<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PosHeldSale extends Model
{
    protected $fillable = ['tenant_id', 'company_id', 'branch_id', 'terminal_id', 'session_id', 'cashier_id', 'customer_id', 'held_number', 'cart_snapshot', 'status', 'held_at', 'resumed_at'];

    protected function casts(): array
    {
        return ['cart_snapshot' => 'array', 'held_at' => 'datetime', 'resumed_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PosHeldSaleItem::class, 'held_sale_id');
    }
}
