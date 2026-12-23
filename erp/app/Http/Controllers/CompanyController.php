<?php

namespace App\Http\Controllers;

use App\Http\Requests\CompanyProfileRequest;
use App\Models\Company;
use Illuminate\Http\RedirectResponse;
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
}
