<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\PlatformRole;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\View\View;

class PlatformDashboardController extends Controller
{
    public function __invoke(): View
    {
        return view('platform.dashboard', [
            'tenantCount' => Tenant::query()->count(),
            'activeTenantCount' => Tenant::query()->where('status', 'active')->count(),
            'platformUserCount' => User::query()->whereHas('platformRoles', fn ($query) => $query->where('is_active', true))->count(),
            'platformRoleCount' => PlatformRole::query()->where('is_active', true)->count(),
            'recentActivities' => AuditLog::query()
                ->whereNull('tenant_id')
                ->with('actor:id,name')
                ->latest('occurred_at')
                ->limit(8)
                ->get(),
        ]);
    }
}
