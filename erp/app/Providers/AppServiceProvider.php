<?php

namespace App\Providers;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantContextService;
use App\Services\LocationAccessService;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('manage-erp-settings', fn (User $user): bool => (bool) $user->is_admin && ! $user->tenantMemberships()->exists());

        Paginator::useBootstrapFive();

        View::composer('layouts.app', function ($view): void {
            $user = auth()->user();
            $layoutCompany = null;
            $layoutBranches = collect();
            $activeBranch = null;
            $layoutTenant = null;

            if ($user) {
                $tenantContextRoute = request()->routeIs('tenant.*', 'roles.*', 'users.*', 'approvals.*', 'audit-logs.*');
                $platformRoute = request()->routeIs('platform.*');
                $layoutTenant = app(TenantContextService::class)->current($user);
                $useTenantContext = $layoutTenant instanceof Tenant && (! $user->is_admin || $tenantContextRoute);

                if ($platformRoute) {
                    $layoutTenant = null;
                } elseif ($useTenantContext) {
                    $layoutCompany = $layoutTenant->companies()->orderBy('company_code')->first();
                    $authorizedBranches = Branch::query()
                        ->whereHas('company', fn ($query) => $query->where('tenant_id', $layoutTenant->id))
                        ->where('is_active', true)
                        ->orderBy('branch_code')
                        ->get(['id', 'company_id', 'branch_code', 'branch_name']);
                    $locations = app(LocationAccessService::class);
                    $layoutBranches = $authorizedBranches->filter(
                        fn (Branch $branch) => $locations->canAccessBranch($user, $layoutTenant, $branch),
                    )->values();
                } elseif ($user->is_admin) {
                    $layoutCompany = Company::query()->first();
                    $layoutBranches = Branch::query()
                        ->where('is_active', true)
                        ->orderBy('branch_code')
                        ->get(['id', 'company_id', 'branch_code', 'branch_name']);
                }

                $activeBranch = $layoutBranches->firstWhere('id', (int) session('active_branch_id'));

                if (session()->has('active_branch_id') && ! $activeBranch) {
                    session()->forget('active_branch_id');
                }
            }

            $view->with(compact('layoutCompany', 'layoutBranches', 'activeBranch', 'layoutTenant'));
        });
    }
}
