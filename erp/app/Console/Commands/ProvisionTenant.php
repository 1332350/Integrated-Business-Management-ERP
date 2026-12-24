<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\User;
use App\Services\TenantProvisioningService;
use Database\Seeders\ErpAccessControlSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ProvisionTenant extends Command
{
    protected $signature = 'erp:provision-tenant {company_code} {owner_email} {name} {slug}';

    protected $description = 'Explicitly map one unassigned company and owner account to a new tenant';

    public function handle(TenantProvisioningService $provisioner): int
    {
        $companyCode = strtoupper(trim((string) $this->argument('company_code')));
        $ownerEmail = strtolower(trim((string) $this->argument('owner_email')));
        $name = trim((string) $this->argument('name'));
        $slug = strtolower(trim((string) $this->argument('slug')));
        $validator = Validator::make(
            compact('companyCode', 'ownerEmail', 'name', 'slug'),
            [
                'companyCode' => ['required', 'string', 'max:24'],
                'ownerEmail' => ['required', 'email', 'max:255'],
                'name' => ['required', 'string', 'max:160'],
                'slug' => ['required', 'string', 'max:160', 'alpha_dash:ascii', Rule::unique('tenants', 'slug')],
            ],
        );

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        $company = Company::query()->where('company_code', $companyCode)->first();
        $owner = User::query()->where('email', $ownerEmail)->first();

        if (! $company || ! $owner) {
            $this->error('The named company and owner account must already exist.');

            return self::FAILURE;
        }

        if ($company->tenant_id !== null) {
            $this->error('The named company is already assigned to a tenant.');

            return self::FAILURE;
        }

        app(ErpAccessControlSeeder::class)->run();
        $tenant = $provisioner->provision($company, $owner, $name, $slug);

        $this->info("Tenant {$tenant->slug} was provisioned with the explicitly named company and owner.");

        return self::SUCCESS;
    }
}
