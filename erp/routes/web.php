<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\BranchContextController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\CompanyBranchDashboardController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\PlatformDashboardController;
use App\Http\Controllers\PlatformTenantController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\TenantDashboardController;
use App\Http\Controllers\TenantContextController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserInvitationController;
use App\Http\Controllers\UserLocationAccessController;
use App\Http\Controllers\UserPermissionOverrideController;
use App\Http\Controllers\UserSessionController;
use App\Http\Controllers\PasswordLifecycleController;
use App\Http\Controllers\WarehouseController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route(auth()->check() ? 'erp.dashboard' : 'login');
});

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('login.store');
    Route::get('/forgot-password', [PasswordResetController::class, 'forgot'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'send'])
        ->middleware('throttle:5,1')
        ->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'resetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])
        ->middleware('throttle:5,1')
        ->name('password.update');
    Route::get('/invitations/{token}', [UserInvitationController::class, 'acceptForm'])
        ->where('token', '[A-Za-z0-9]{64}')
        ->name('user-invitations.accept');
    Route::post('/invitations/{token}', [UserInvitationController::class, 'accept'])
        ->middleware('throttle:5,1')
        ->where('token', '[A-Za-z0-9]{64}')
        ->name('user-invitations.accept.store');
});

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');
Route::post('/logout-all', [AuthenticatedSessionController::class, 'destroyAll'])
    ->middleware('auth')
    ->name('logout-all');

Route::middleware('auth')->group(function (): void {
    Route::get('/change-password', [PasswordLifecycleController::class, 'change'])->name('password.change');
    Route::put('/change-password', [PasswordLifecycleController::class, 'update'])
        ->middleware('throttle:5,1')
        ->name('password.change.update');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/tenant-context', [TenantContextController::class, 'index'])->name('tenant.context.index');
    Route::post('/tenant-context', [TenantContextController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('tenant.context.store');
});

Route::get('/workspace', TenantDashboardController::class)
    ->middleware(['auth', 'tenant.context', 'tenant.permission:dashboard.view'])
    ->name('tenant.dashboard');
Route::get('/workspace/company', [CompanyController::class, 'editTenant'])
    ->middleware(['auth', 'tenant.context', 'tenant.permission:company.profile.view', 'tenant.permission:company.profile.edit'])
    ->name('tenant.company.edit');
Route::post('/workspace/company', [CompanyController::class, 'saveTenant'])
    ->middleware(['auth', 'tenant.context', 'tenant.permission:company.profile.edit'])
    ->name('tenant.company.save');

Route::get('/platform/dashboard', PlatformDashboardController::class)
    ->middleware(['auth', 'platform.permission:platform.dashboard.view'])
    ->name('platform.dashboard');

Route::middleware(['auth', 'platform.permission:platform.tenants.view'])
    ->prefix('platform/tenants')
    ->name('platform.tenants.')
    ->group(function (): void {
        Route::get('/', [PlatformTenantController::class, 'index'])->name('index');
        Route::get('/create', [PlatformTenantController::class, 'create'])
            ->middleware('platform.permission:platform.tenants.create')
            ->name('create');
        Route::post('/', [PlatformTenantController::class, 'store'])
            ->middleware('platform.permission:platform.tenants.create')
            ->name('store');
        Route::get('/{tenant}', [PlatformTenantController::class, 'show'])
            ->whereNumber('tenant')
            ->name('show');
        Route::post('/{tenant}/status', [PlatformTenantController::class, 'setStatus'])
            ->middleware('platform.permission:platform.tenants.suspend')
            ->whereNumber('tenant')
            ->name('status');
        Route::post('/{tenant}/companies', [PlatformTenantController::class, 'storeCompany'])
            ->middleware('platform.permission:platform.tenants.edit')
            ->whereNumber('tenant')
            ->name('companies.store');
        Route::post('/{tenant}/owner', [PlatformTenantController::class, 'inviteInitialOwner'])
            ->middleware('platform.permission:platform.tenants.edit')
            ->whereNumber('tenant')
            ->name('owner.store');
        Route::post('/{tenant}/companies/{company}/head-office', [PlatformTenantController::class, 'storeHeadOffice'])
            ->middleware('platform.permission:platform.tenants.edit')
            ->whereNumber(['tenant', 'company'])
            ->name('companies.head-office.store');
        Route::post('/{tenant}/companies/{company}/branches', [PlatformTenantController::class, 'storeBranch'])
            ->middleware('platform.permission:platform.tenants.edit')
            ->whereNumber(['tenant', 'company'])
            ->name('companies.branches.store');
        Route::post('/{tenant}/companies/{company}/branches/{branch}/warehouses', [PlatformTenantController::class, 'storeWarehouse'])
            ->middleware('platform.permission:platform.tenants.edit')
            ->whereNumber(['tenant', 'company', 'branch'])
            ->name('companies.branches.warehouses.store');
    });

Route::get('/audit-logs', [AuditLogController::class, 'index'])
    ->middleware(['auth', 'tenant.context', 'tenant.permission:audit_logs.view'])
    ->name('audit-logs.index');

Route::middleware(['auth', 'tenant.context'])->prefix('roles')->name('roles.')->group(function (): void {
    Route::get('/', [RoleController::class, 'index'])
        ->middleware('tenant.permission:roles.view')
        ->name('index');
    Route::get('/create', [RoleController::class, 'create'])
        ->middleware('tenant.permission:roles.create')
        ->name('create');
    Route::post('/', [RoleController::class, 'store'])
        ->middleware('tenant.permission:roles.create')
        ->name('store');
    Route::post('/{role}/duplicate', [RoleController::class, 'duplicate'])
        ->middleware('tenant.permission:roles.create')
        ->whereNumber('role')
        ->name('duplicate');
    Route::post('/{role}/status', [RoleController::class, 'setActive'])
        ->middleware('tenant.permission:roles.edit')
        ->whereNumber('role')
        ->name('status');
    Route::get('/{role}/permissions', [RoleController::class, 'editPermissions'])
        ->middleware('tenant.permission:roles.assign_permissions')
        ->whereNumber('role')
        ->name('permissions.edit');
    Route::put('/{role}/permissions', [RoleController::class, 'updatePermissions'])
        ->middleware('tenant.permission:roles.assign_permissions')
        ->whereNumber('role')
        ->name('permissions.update');
    Route::get('/{role}/edit', [RoleController::class, 'edit'])
        ->middleware('tenant.permission:roles.edit')
        ->whereNumber('role')
        ->name('edit');
    Route::put('/{role}', [RoleController::class, 'update'])
        ->middleware('tenant.permission:roles.edit')
        ->whereNumber('role')
        ->name('update');
    Route::delete('/{role}', [RoleController::class, 'destroy'])
        ->middleware('tenant.permission:roles.delete')
        ->whereNumber('role')
        ->name('destroy');
    Route::get('/{role}', [RoleController::class, 'show'])
        ->middleware('tenant.permission:roles.view')
        ->whereNumber('role')
        ->name('show');
});

Route::middleware(['auth', 'tenant.context'])->prefix('users')->name('users.')->group(function (): void {
    Route::get('/dashboard', [UserController::class, 'dashboard'])
        ->middleware('tenant.permission:users.view')
        ->name('dashboard');
    Route::get('/invitations', [UserInvitationController::class, 'index'])
        ->middleware('tenant.permission:users.view')
        ->name('invitations.index');
    Route::post('/invitations/{invitation}/resend', [UserInvitationController::class, 'resend'])
        ->middleware('tenant.permission:users.edit')
        ->whereNumber('invitation')
        ->name('invitations.resend');
    Route::post('/invitations/{invitation}/revoke', [UserInvitationController::class, 'revoke'])
        ->middleware('tenant.permission:users.edit')
        ->whereNumber('invitation')
        ->name('invitations.revoke');
    Route::get('/', [UserController::class, 'index'])
        ->middleware('tenant.permission:users.view')
        ->name('index');
    Route::get('/create', [UserController::class, 'create'])
        ->middleware('tenant.permission:users.create')
        ->name('create');
    Route::post('/', [UserController::class, 'store'])
        ->middleware('tenant.permission:users.create')
        ->name('store');
    Route::get('/{user}/activity', [UserController::class, 'activity'])
        ->middleware('tenant.permission:users.view_activity')
        ->whereNumber('user')
        ->name('activity');
    Route::get('/{user}/login-history', [UserController::class, 'loginHistory'])
        ->middleware('tenant.permission:users.view_activity')
        ->whereNumber('user')
        ->name('login-history');
    Route::get('/{user}/sessions', [UserSessionController::class, 'index'])
        ->middleware('tenant.permission:users.view_activity')
        ->whereNumber('user')
        ->name('sessions.index');
    Route::post('/{user}/sessions/revoke-others', [UserSessionController::class, 'revokeOthers'])
        ->middleware('tenant.permission:users.sessions.revoke')
        ->whereNumber('user')
        ->name('sessions.revoke-others');
    Route::delete('/{user}/sessions/{session}', [UserSessionController::class, 'revoke'])
        ->middleware('tenant.permission:users.sessions.revoke')
        ->whereNumber('user')
        ->whereNumber('session')
        ->name('sessions.revoke');
    Route::get('/{user}/edit', [UserController::class, 'edit'])
        ->middleware('tenant.permission:users.edit')
        ->whereNumber('user')
        ->name('edit');
    Route::put('/{user}', [UserController::class, 'update'])
        ->middleware('tenant.permission:users.edit')
        ->whereNumber('user')
        ->name('update');
    Route::post('/{user}/status', [UserController::class, 'changeStatus'])
        ->middleware('tenant.permission:users.view')
        ->whereNumber('user')
        ->name('status');
    Route::post('/{user}/password-reset', [UserController::class, 'sendPasswordReset'])
        ->middleware('tenant.permission:users.reset_password')
        ->whereNumber('user')
        ->name('password-reset');
    Route::post('/{user}/lock', [UserController::class, 'changeLock'])
        ->middleware('tenant.permission:users.suspend')
        ->whereNumber('user')
        ->name('lock');
    Route::post('/{user}/roles', [UserController::class, 'assignRole'])
        ->middleware('tenant.permission:users.assign_roles')
        ->whereNumber('user')
        ->name('roles.assign');
    Route::delete('/{user}/roles/{role}', [UserController::class, 'removeRole'])
        ->middleware('tenant.permission:users.assign_roles')
        ->whereNumber('user')
        ->whereNumber('role')
        ->name('roles.remove');
    Route::get('/{user}/permission-overrides', [UserPermissionOverrideController::class, 'edit'])
        ->middleware('tenant.permission:permission_overrides.view')
        ->whereNumber('user')
        ->name('permission-overrides.edit');
    Route::put('/{user}/permission-overrides', [UserPermissionOverrideController::class, 'update'])
        ->middleware('tenant.permission:permission_overrides.manage')
        ->whereNumber('user')
        ->name('permission-overrides.update');
    Route::get('/{user}/branch-access', [UserLocationAccessController::class, 'editBranches'])
        ->middleware('tenant.permission:branches.manage_access')
        ->whereNumber('user')
        ->name('branch-access.edit');
    Route::put('/{user}/branch-access', [UserLocationAccessController::class, 'updateBranches'])
        ->middleware('tenant.permission:branches.manage_access')
        ->whereNumber('user')
        ->name('branch-access.update');
    Route::get('/{user}/warehouse-access', [UserLocationAccessController::class, 'editWarehouses'])
        ->middleware('tenant.permission:warehouses.manage_access')
        ->whereNumber('user')
        ->name('warehouse-access.edit');
    Route::put('/{user}/warehouse-access', [UserLocationAccessController::class, 'updateWarehouses'])
        ->middleware('tenant.permission:warehouses.manage_access')
        ->whereNumber('user')
        ->name('warehouse-access.update');
    Route::get('/{user}', [UserController::class, 'show'])
        ->middleware('tenant.permission:users.view')
        ->whereNumber('user')
        ->name('show');
});

Route::middleware(['auth', 'can:manage-erp-settings'])->group(function (): void {
    Route::get('/dashboard', CompanyBranchDashboardController::class)->name('erp.dashboard');
    Route::post('/branch-context', [BranchContextController::class, 'update'])->name('context.branch');

    Route::get('/company', [CompanyController::class, 'edit'])->name('company.edit');
    Route::post('/company', [CompanyController::class, 'save'])->name('company.save');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/branches', [BranchController::class, 'index'])
        ->middleware('location.access:branch,view')
        ->name('branches.index');
    Route::get('/branches/create', [BranchController::class, 'create'])
        ->middleware('location.access:branch,create')
        ->name('branches.create');
    Route::post('/branches', [BranchController::class, 'store'])
        ->middleware('location.access:branch,create')
        ->name('branches.store');
    Route::get('/branches/{branch}', [BranchController::class, 'show'])
        ->middleware('location.access:branch,view')
        ->whereNumber('branch')
        ->name('branches.show');
    Route::get('/branches/{branch}/edit', [BranchController::class, 'edit'])
        ->middleware('location.access:branch,update')
        ->whereNumber('branch')
        ->name('branches.edit');
    Route::put('/branches/{branch}', [BranchController::class, 'update'])
        ->middleware('location.access:branch,update')
        ->whereNumber('branch')
        ->name('branches.update');
    Route::patch('/branches/{branch}', [BranchController::class, 'update'])
        ->middleware('location.access:branch,update')
        ->whereNumber('branch');
    Route::delete('/branches/{branch}', [BranchController::class, 'destroy'])
        ->middleware('location.access:branch,delete')
        ->whereNumber('branch')
        ->name('branches.destroy');

    Route::get('/warehouses', [WarehouseController::class, 'index'])
        ->middleware('location.access:warehouse,view')
        ->name('warehouses.index');
    Route::get('/warehouses/create', [WarehouseController::class, 'create'])
        ->middleware('location.access:warehouse,create')
        ->name('warehouses.create');
    Route::post('/warehouses', [WarehouseController::class, 'store'])
        ->middleware('location.access:warehouse,create')
        ->name('warehouses.store');
    Route::get('/warehouses/{warehouse}', [WarehouseController::class, 'show'])
        ->middleware('location.access:warehouse,view')
        ->whereNumber('warehouse')
        ->name('warehouses.show');
    Route::get('/warehouses/{warehouse}/edit', [WarehouseController::class, 'edit'])
        ->middleware('location.access:warehouse,update')
        ->whereNumber('warehouse')
        ->name('warehouses.edit');
    Route::put('/warehouses/{warehouse}', [WarehouseController::class, 'update'])
        ->middleware('location.access:warehouse,update')
        ->whereNumber('warehouse')
        ->name('warehouses.update');
    Route::patch('/warehouses/{warehouse}', [WarehouseController::class, 'update'])
        ->middleware('location.access:warehouse,update')
        ->whereNumber('warehouse');
    Route::delete('/warehouses/{warehouse}', [WarehouseController::class, 'destroy'])
        ->middleware('location.access:warehouse,delete')
        ->whereNumber('warehouse')
        ->name('warehouses.destroy');
});
