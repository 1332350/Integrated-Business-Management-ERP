<?php

namespace App\Http\Controllers;

use App\Http\Requests\CompanyProfileRequest;
use App\Http\Requests\TenantCompanyProfileRequest;
use App\Models\Company;
use App\Models\Tenant;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use RuntimeException;

class CompanyController extends Controller
{
    public function edit(): View
    {
        return view('company.edit', [
            'company' => Company::query()->first(),
        ]);
    }

    public function save(CompanyProfileRequest $request): RedirectResponse
    {
        $company = Company::query()->first() ?? new Company;
        $isNew = ! $company->exists;
        $attributes = $request->validated();

        if ($request->hasFile('logo')) {
            $logoPath = $request->file('logo')->storePublicly('company-logos', 'public');

            if (! is_string($logoPath)) {
                throw new RuntimeException('The company logo could not be stored.');
            }

            $attributes['logo_path'] = $logoPath;
        }

        unset($attributes['logo']);

        $company->fill($attributes)->save();

        return redirect()
            ->route('company.edit')
            ->with('status', $isNew ? 'Company profile created.' : 'Company profile updated.');
    }

    public function editTenant(Request $request): View
    {
        $tenant = $request->attributes->get('tenant');
        abort_unless($tenant instanceof Tenant, 403);
        $company = $tenant->companies()->orderBy('company_code')->firstOrFail();

        return view('company.edit', compact('company'));
    }

    public function saveTenant(TenantCompanyProfileRequest $request, AuditService $audit): RedirectResponse
    {
        $tenant = $request->attributes->get('tenant');
        abort_unless($tenant instanceof Tenant, 403);
        $company = $tenant->companies()->orderBy('company_code')->firstOrFail();
        $validated = $request->validated();
        unset($validated['is_active']);

        if ($request->hasFile('logo')) {
            $logoPath = $request->file('logo')->storePublicly('company-logos', 'public');
            if (! is_string($logoPath)) {
                throw new RuntimeException('The company logo could not be stored.');
            }
            $validated['logo_path'] = $logoPath;
        }
        unset($validated['logo']);

        DB::transaction(function () use ($company, $validated, $tenant, $audit, $request): void {
            $company = Company::query()
                ->where('tenant_id', $tenant->id)
                ->lockForUpdate()
                ->findOrFail($company->id);
            $oldValues = $company->only([
                'company_code', 'name', 'legal_name', 'default_language', 'registration_number', 'vat_registration_number',
                'address', 'telephone', 'email', 'website', 'currency_code',
                'tax_enabled', 'tax_name', 'tax_rate',
            ]);
            $company->fill($validated)->save();
            $audit->record($tenant, $request->user(), 'company.profile.updated', 'company', $company, $oldValues, [
                ...$company->only(array_keys($oldValues)),
                'logo_updated' => array_key_exists('logo_path', $validated),
            ]);
        });

        return redirect()->route('tenant.company.edit')->with('status', 'Company profile updated.');
    }
}
