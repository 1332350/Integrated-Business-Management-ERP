<?php

namespace App\Providers;

use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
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
        Gate::define('manage-erp-settings', fn (User $user): bool => (bool) $user->is_admin);

        Paginator::useBootstrapFive();

        View::composer('layouts.app', function ($view): void {
            $user = auth()->user();
            $layoutCompany = null;
            $layoutBranches = collect();
            $activeBranch = null;

            if ($user) {
                $layoutCompany = Company::query()->first();
                $layoutBranches = Branch::query()
                    ->where('is_active', true)
                    ->orderBy('branch_code')
                    ->get(['id', 'company_id', 'branch_code', 'branch_name']);
                $activeBranch = $layoutBranches->firstWhere('id', (int) session('active_branch_id'));

                if (session()->has('active_branch_id') && ! $activeBranch) {
                    session()->forget('active_branch_id');
                }
            }

            $view->with(compact('layoutCompany', 'layoutBranches', 'activeBranch'));
        });
    }
}
