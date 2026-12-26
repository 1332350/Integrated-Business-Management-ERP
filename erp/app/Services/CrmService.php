<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerActivity;
use App\Models\CustomerCreditProfile;
use App\Models\CustomerCreditReview;
use App\Models\CustomerFollowup;
use App\Models\DocumentNumberSequence;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CrmService
{
    public function __construct(private readonly AuditService $audit) {}

    public function generateCode(Tenant $tenant, Company $company): string
    {
        $sequence = DocumentNumberSequence::query()
            ->where('tenant_id', $tenant->id)
            ->where('company_id', $company->id)
            ->whereNull('branch_id')
            ->where('document_type', 'customer')
            ->first();
        if ($sequence) {
            return app(SystemConfigurationService::class)->allocateDocumentNumber($sequence);
        }
        do {
            $code = 'CUS-'.$company->company_code.'-'.strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
            $exists = Customer::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->where('customer_code', $code)->exists();
        } while ($exists);

        return substr($code, 0, 24);
    }

    public function createCustomer(Tenant $tenant, Company $company, User $actor, array $data): Customer
    {
        $code = strtoupper(trim((string) ($data['customer_code'] ?? '')));
        $code = $code !== '' ? $code : $this->generateCode($tenant, $company);
        if (Customer::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->where('customer_code', $code)->exists()) {
            throw ValidationException::withMessages(['customer_code' => 'This customer code already exists for the selected company.']);
        }
        if (! empty($data['email']) && Customer::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->whereRaw('LOWER(email)=LOWER(?)', [trim($data['email'])])->exists()) {
            throw ValidationException::withMessages(['email' => 'A customer with this email already exists for the selected company.']);
        }

        return DB::transaction(function () use ($tenant, $company, $actor, $data, $code): Customer {
            Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $customer = Customer::query()->create([
                ...$data,
                'tenant_id' => $tenant->id,
                'company_id' => $company->id,
                'customer_code' => $code,
                'display_name' => trim((string) ($data['display_name'] ?? $data['name'])),
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);
            if (! empty($data['group_ids'])) {
                $customer->groups()->sync(array_map('intval', $data['group_ids']));
            }
            CustomerCreditProfile::query()->create([
                'tenant_id' => $tenant->id,
                'company_id' => $company->id,
                'customer_id' => $customer->id,
                'credit_limit' => $data['credit_limit'] ?? 0,
                'payment_terms' => $data['payment_terms'] ?? null,
                'status' => 'approved',
            ]);
            CustomerActivity::query()->create([
                'tenant_id' => $tenant->id, 'company_id' => $company->id, 'customer_id' => $customer->id,
                'actor_id' => $actor->id, 'activity_type' => 'created', 'summary' => 'Customer created',
            ]);
            $this->audit->record($tenant, $actor, 'crm.customer.created', 'crm', $customer, null, ['customer_code' => $code, 'company_id' => $company->id]);

            return $customer->load(['category', 'groups', 'contacts', 'addresses', 'creditProfile']);
        });
    }

    public function updateCustomer(Tenant $tenant, Customer $customer, User $actor, array $data): Customer
    {
        abort_unless((int) $customer->tenant_id === (int) $tenant->id, 404);
        $code = strtoupper(trim((string) $data['customer_code']));
        if (Customer::query()->whereKeyNot($customer->id)->where('tenant_id', $tenant->id)->where('company_id', $customer->company_id)->where('customer_code', $code)->exists()) {
            throw ValidationException::withMessages(['customer_code' => 'This customer code already exists for the selected company.']);
        }
        if (! empty($data['email']) && Customer::query()->whereKeyNot($customer->id)->where('tenant_id', $tenant->id)->where('company_id', $customer->company_id)->whereRaw('LOWER(email)=LOWER(?)', [trim($data['email'])])->exists()) {
            throw ValidationException::withMessages(['email' => 'A customer with this email already exists for the selected company.']);
        }
        $old = $customer->only(['customer_code', 'customer_type', 'name', 'display_name', 'email', 'status', 'credit_limit']);
        DB::transaction(function () use ($customer, $actor, $data, $code, $old, $tenant): void {
            $customer->fill([...$data, 'customer_code' => $code, 'updated_by' => $actor->id])->save();
            if (array_key_exists('group_ids', $data)) {
                $customer->groups()->sync(array_map('intval', $data['group_ids']));
            }
            $customer->creditProfile()->updateOrCreate(['tenant_id' => $tenant->id, 'company_id' => $customer->company_id, 'customer_id' => $customer->id], [
                'credit_limit' => $data['credit_limit'] ?? $customer->credit_limit,
                'payment_terms' => $data['payment_terms'] ?? null,
                'status' => ($data['credit_eligible'] ?? $customer->credit_eligible) ? 'approved' : 'inactive',
            ]);
            CustomerActivity::query()->create([
                'tenant_id' => $tenant->id, 'company_id' => $customer->company_id, 'customer_id' => $customer->id,
                'actor_id' => $actor->id, 'activity_type' => 'updated', 'summary' => 'Customer details updated',
            ]);
            $this->audit->record($tenant, $actor, 'crm.customer.updated', 'crm', $customer, $old, $customer->only(array_keys($old)));
            if (($old['status'] ?? null) !== $customer->status) {
                $this->audit->record($tenant, $actor, 'crm.customer.status_changed', 'crm', $customer, ['status' => $old['status']], ['status' => $customer->status]);
            }
        });

        return $customer->fresh();
    }

    public function archiveCustomer(Tenant $tenant, Customer $customer, User $actor): void
    {
        abort_unless((int) $customer->tenant_id === (int) $tenant->id, 404);
        DB::transaction(function () use ($tenant, $customer, $actor): void {
            $customer->forceFill(['status' => 'archived', 'archived_at' => now(), 'deleted_at' => now(), 'updated_by' => $actor->id])->save();
            $this->audit->record($tenant, $actor, 'crm.customer.archived', 'crm', $customer, ['status' => 'active'], ['status' => 'archived']);
        });
    }

    public function requestCreditReview(Tenant $tenant, Customer $customer, User $actor, array $data): CustomerCreditReview
    {
        abort_unless((int) $customer->tenant_id === (int) $tenant->id, 404);

        return DB::transaction(function () use ($tenant, $customer, $actor, $data): CustomerCreditReview {
            $previous = (string) $customer->creditProfile?->credit_limit ?? (string) $customer->credit_limit;
            $review = CustomerCreditReview::query()->create([
                'tenant_id' => $tenant->id, 'company_id' => $customer->company_id, 'customer_id' => $customer->id,
                'previous_limit' => $previous, 'new_limit' => $data['new_limit'], 'reason' => $data['reason'],
                'requested_by' => $actor->id, 'approval_status' => 'pending',
            ]);
            $this->audit->record($tenant, $actor, 'crm.credit.requested', 'crm', $customer, ['credit_limit' => $previous], ['new_limit' => $data['new_limit'], 'reason' => $data['reason']]);

            return $review;
        });
    }

    public function approveCreditReview(Tenant $tenant, CustomerCreditReview $review, User $actor): CustomerCreditReview
    {
        abort_unless((int) $review->tenant_id === (int) $tenant->id, 404);

        return DB::transaction(function () use ($tenant, $review, $actor): CustomerCreditReview {
            $review = CustomerCreditReview::query()->whereKey($review->id)->lockForUpdate()->firstOrFail();
            abort_unless($review->approval_status === 'pending', 422, 'This credit review is no longer pending.');
            $profile = CustomerCreditProfile::query()
                ->where('tenant_id', $tenant->id)
                ->where('company_id', $review->company_id)
                ->where('customer_id', $review->customer_id)
                ->lockForUpdate()
                ->first();
            if ($profile) {
                $profile->forceFill([
                    'credit_limit' => $review->new_limit,
                    'status' => 'approved',
                ])->save();
            } else {
                CustomerCreditProfile::query()->create([
                    'tenant_id' => $tenant->id,
                    'company_id' => $review->company_id,
                    'customer_id' => $review->customer_id,
                    'credit_limit' => $review->new_limit,
                    'status' => 'approved',
                ]);
            }
            Customer::query()->whereKey($review->customer_id)->update(['credit_limit' => $review->new_limit]);
            $review->forceFill([
                'approval_status' => 'approved',
                'approved_by' => $actor->id,
                'approved_at' => now(),
            ])->save();

            return $review;
        });
    }

    public function createFollowup(Tenant $tenant, Customer $customer, User $actor, array $data): CustomerFollowup
    {
        abort_unless((int) $customer->tenant_id === (int) $tenant->id, 404);
        $followup = CustomerFollowup::query()->create([...$data, 'tenant_id' => $tenant->id, 'company_id' => $customer->company_id, 'customer_id' => $customer->id]);
        CustomerActivity::query()->create([
            'tenant_id' => $tenant->id, 'company_id' => $customer->company_id, 'customer_id' => $customer->id,
            'actor_id' => $actor->id, 'activity_type' => 'followup_created', 'summary' => $followup->subject,
        ]);
        $this->audit->record($tenant, $actor, 'crm.followup.created', 'crm', $followup, null, ['customer_id' => $customer->id, 'subject' => $followup->subject]);

        return $followup;
    }
}
