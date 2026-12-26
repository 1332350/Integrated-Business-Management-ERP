<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use SoftDeletes;

    protected $fillable = ['tenant_id', 'company_id', 'branch_id', 'category_id', 'assigned_salesperson_id', 'customer_code', 'customer_type', 'name', 'legal_name', 'display_name', 'registration_number', 'identification_number', 'tax_registration_number', 'email', 'telephone', 'mobile', 'website', 'payment_terms', 'currency_code', 'credit_limit', 'credit_eligible', 'credit_period_days', 'status', 'remarks', 'archived_at', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return ['credit_limit' => 'decimal:2', 'credit_eligible' => 'boolean', 'credit_period_days' => 'integer', 'archived_at' => 'datetime', 'deleted_at' => 'datetime'];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(CustomerCategory::class, 'category_id');
    }

    public function salesperson(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_salesperson_id');
    }

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(CustomerGroup::class, 'customer_group_members')->withTimestamps();
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(CustomerContact::class);
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class);
    }

    public function followups(): HasMany
    {
        return $this->hasMany(CustomerFollowup::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(CustomerActivity::class);
    }

    public function creditProfile(): HasOne
    {
        return $this->hasOne(CustomerCreditProfile::class);
    }

    public function creditReviews(): HasMany
    {
        return $this->hasMany(CustomerCreditReview::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(CustomerDocument::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(CustomerReview::class);
    }
}
