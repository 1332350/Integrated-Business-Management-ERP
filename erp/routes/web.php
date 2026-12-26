<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\BranchContextController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\CompanyBranchDashboardController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\CrmController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\PasswordLifecycleController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PlatformDashboardController;
use App\Http\Controllers\PlatformTenantController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SalesOrderController;
use App\Http\Controllers\SystemConfigurationController;
use App\Http\Controllers\TenantContextController;
use App\Http\Controllers\TenantDashboardController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserInvitationController;
use App\Http\Controllers\UserLocationAccessController;
use App\Http\Controllers\UserPermissionOverrideController;
use App\Http\Controllers\UserSessionController;
use App\Http\Controllers\WarehouseController;
use App\Services\DashboardRedirectService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', fn (DashboardRedirectService $dashboard) => $dashboard->redirect(auth()->user()));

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
Route::post('/branch-context', [BranchContextController::class, 'update'])
    ->middleware('auth')
    ->name('context.branch');
Route::post('/logout-all', [AuthenticatedSessionController::class, 'destroyAll'])
    ->middleware('auth')
    ->name('logout-all');

Route::middleware('auth')->group(function (): void {
    Route::get('/dashboard', fn (Request $request, DashboardRedirectService $dashboard) => $dashboard->redirect($request->user()))
        ->name('dashboard');
    Route::view('/account/access', 'auth.access')->name('account.access');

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
        Route::post('/{tenant}/companies/{company}/status', [PlatformTenantController::class, 'setCompanyStatus'])
            ->middleware('platform.permission:platform.tenants.edit')
            ->whereNumber(['tenant', 'company'])
            ->name('companies.status');
        Route::post('/{tenant}/owner', [PlatformTenantController::class, 'inviteInitialOwner'])
            ->middleware('platform.permission:platform.tenants.edit')
            ->whereNumber('tenant')
            ->name('owner.store');
        Route::post('/{tenant}/owner/{invitation}/revoke', [PlatformTenantController::class, 'revokeInitialOwner'])
            ->middleware('platform.permission:platform.tenants.edit')
            ->whereNumber(['tenant', 'invitation'])
            ->name('owner.revoke');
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

Route::middleware(['auth', 'tenant.context'])->prefix('pos')->name('pos.')->group(function (): void {
    Route::get('/', [PosController::class, 'dashboard'])->middleware('tenant.permission:pos.view')->name('dashboard');
    Route::get('/speed', [PosController::class, 'speed'])->middleware('tenant.permission:pos.create_sale')->name('speed');
    Route::get('/standard', [PosController::class, 'standard'])->middleware('tenant.permission:pos.create_sale')->name('standard');
    Route::post('/checkout', [PosController::class, 'checkout'])->middleware('tenant.permission:pos.create_sale')->name('checkout');
    Route::get('/terminals', [PosController::class, 'terminals'])->middleware('tenant.permission:pos.manage_terminals')->name('terminals');
    Route::post('/terminals', [PosController::class, 'storeTerminal'])->middleware('tenant.permission:pos.manage_terminals')->name('terminals.store');
    Route::get('/open', [PosController::class, 'open'])->middleware('tenant.permission:pos.open_session')->name('open');
    Route::post('/sessions/open', [PosController::class, 'openSession'])->middleware('tenant.permission:pos.open_session')->name('sessions.open');
    Route::get('/sessions/{session}', [PosController::class, 'session'])->middleware('tenant.permission:pos.view')->whereNumber('session')->name('session.show');
    Route::post('/sessions/{session}/close', [PosController::class, 'close'])->middleware('tenant.permission:pos.close_session')->whereNumber('session')->name('sessions.close');
    Route::post('/sessions/{session}/movement', [PosController::class, 'movement'])->middleware('tenant.permission:pos.cash_in')->whereNumber('session')->name('sessions.movement');
    Route::get('/held', [PosController::class, 'hold'])->middleware('tenant.permission:pos.hold_sale')->name('held');
    Route::post('/held', [PosController::class, 'holdSale'])->middleware('tenant.permission:pos.hold_sale')->name('held.store');
    Route::post('/held/{held}/resume', [PosController::class, 'resume'])->middleware('tenant.permission:pos.resume_sale')->whereNumber('held')->name('held.resume');
    Route::get('/sales/{sale}/receipt', [PosController::class, 'receipt'])->middleware('tenant.permission:pos.view')->whereNumber('sale')->name('receipt');
    Route::post('/sales/{sale}/cancel', [PosController::class, 'cancelSale'])->middleware('tenant.permission:pos.cancel_sale')->whereNumber('sale')->name('sales.cancel');
    Route::get('/reports', [PosController::class, 'reports'])->middleware('tenant.permission:pos.view_reports')->name('reports');
});

Route::middleware(['auth', 'tenant.context'])->prefix('sales-orders')->name('sales-orders.')->group(function (): void {
    Route::get('/', [SalesOrderController::class, 'dashboard'])->middleware('tenant.permission:sales_orders.view')->name('dashboard');
    Route::get('/list', [SalesOrderController::class, 'index'])->middleware('tenant.permission:sales_orders.view')->name('index');
    Route::get('/create', [SalesOrderController::class, 'create'])->middleware('tenant.permission:sales_orders.create')->name('create');
    Route::post('/', [SalesOrderController::class, 'store'])->middleware('tenant.permission:sales_orders.create')->name('store');
    Route::post('/from-quotation/{quotation}', [SalesOrderController::class, 'convert'])->middleware('tenant.permission:sales_orders.convert_quotation')->whereNumber('quotation')->name('convert');
    Route::get('/approvals/pending', [SalesOrderController::class, 'approvals'])->middleware('tenant.permission:sales_orders.approve')->name('approvals.pending');
    Route::get('/reports', [SalesOrderController::class, 'reports'])->middleware('tenant.permission:sales_orders.view_reports')->name('reports');
    Route::get('/{order}', [SalesOrderController::class, 'show'])->middleware('tenant.permission:sales_orders.view')->whereNumber('order')->name('show');
    Route::get('/{order}/edit', [SalesOrderController::class, 'edit'])->middleware('tenant.permission:sales_orders.update')->whereNumber('order')->name('edit');
    Route::put('/{order}', [SalesOrderController::class, 'update'])->middleware('tenant.permission:sales_orders.update')->whereNumber('order')->name('update');
    Route::delete('/{order}', [SalesOrderController::class, 'destroy'])->middleware('tenant.permission:sales_orders.delete')->whereNumber('order')->name('destroy');
    Route::post('/{order}/submit', [SalesOrderController::class, 'submit'])->middleware('tenant.permission:sales_orders.update')->whereNumber('order')->name('submit');
    Route::post('/{order}/approve', [SalesOrderController::class, 'approve'])->middleware('tenant.permission:sales_orders.approve')->whereNumber('order')->name('approve');
    Route::post('/{order}/reject', [SalesOrderController::class, 'reject'])->middleware('tenant.permission:sales_orders.approve')->whereNumber('order')->name('reject');
    Route::post('/{order}/confirm', [SalesOrderController::class, 'action'])->middleware('tenant.permission:sales_orders.confirm')->whereNumber('order')->defaults('action', 'confirm')->name('confirm');
    Route::post('/{order}/cancel', [SalesOrderController::class, 'action'])->middleware('tenant.permission:sales_orders.cancel')->whereNumber('order')->defaults('action', 'cancel')->name('cancel');
    Route::post('/{order}/close', [SalesOrderController::class, 'action'])->middleware('tenant.permission:sales_orders.close')->whereNumber('order')->defaults('action', 'close')->name('close');
    Route::post('/{order}/amend', [SalesOrderController::class, 'amend'])->middleware('tenant.permission:sales_orders.amend')->whereNumber('order')->name('amend');
    Route::get('/{order}/print', [SalesOrderController::class, 'print'])->middleware('tenant.permission:sales_orders.print')->whereNumber('order')->name('print');
    Route::get('/{order}/pdf', [SalesOrderController::class, 'pdf'])->middleware('tenant.permission:sales_orders.print')->whereNumber('order')->name('pdf');
});

Route::middleware(['auth', 'tenant.context'])->prefix('quotations')->name('quotations.')->group(function (): void {
    Route::get('/', [QuotationController::class, 'dashboard'])->middleware('tenant.permission:quotations.view')->name('dashboard');
    Route::get('/list', [QuotationController::class, 'index'])->middleware('tenant.permission:quotations.view')->name('index');
    Route::get('/create', [QuotationController::class, 'create'])->middleware('tenant.permission:quotations.create')->name('create');
    Route::post('/', [QuotationController::class, 'store'])->middleware('tenant.permission:quotations.create')->name('store');
    Route::get('/reports', [QuotationController::class, 'reports'])->middleware('tenant.permission:quotations.view_reports')->name('reports');
    Route::get('/approvals/pending', [QuotationController::class, 'approvals'])->middleware('tenant.permission:quotations.approve')->name('approvals.pending');
    Route::get('/{quotation}', [QuotationController::class, 'show'])->middleware('tenant.permission:quotations.view')->whereNumber('quotation')->name('show');
    Route::get('/{quotation}/edit', [QuotationController::class, 'edit'])->middleware('tenant.permission:quotations.update')->whereNumber('quotation')->name('edit');
    Route::put('/{quotation}', [QuotationController::class, 'update'])->middleware('tenant.permission:quotations.update')->whereNumber('quotation')->name('update');
    Route::delete('/{quotation}', [QuotationController::class, 'destroy'])->middleware('tenant.permission:quotations.delete')->whereNumber('quotation')->name('destroy');
    Route::post('/{quotation}/submit', [QuotationController::class, 'submit'])->middleware('tenant.permission:quotations.update')->whereNumber('quotation')->name('submit');
    Route::post('/{quotation}/approve', [QuotationController::class, 'approve'])->middleware('tenant.permission:quotations.approve')->whereNumber('quotation')->name('approve');
    Route::post('/{quotation}/reject', [QuotationController::class, 'reject'])->middleware('tenant.permission:quotations.reject')->whereNumber('quotation')->name('reject');
    Route::post('/{quotation}/send', [QuotationController::class, 'action'])->middleware('tenant.permission:quotations.send')->whereNumber('quotation')->defaults('action', 'send')->name('send');
    Route::post('/{quotation}/accept', [QuotationController::class, 'action'])->middleware('tenant.permission:quotations.accept')->whereNumber('quotation')->defaults('action', 'accept')->name('accept');
    Route::post('/{quotation}/cancel', [QuotationController::class, 'action'])->middleware('tenant.permission:quotations.cancel')->whereNumber('quotation')->defaults('action', 'cancel')->name('cancel');
    Route::post('/{quotation}/expire', [QuotationController::class, 'action'])->middleware('tenant.permission:quotations.cancel')->whereNumber('quotation')->defaults('action', 'expire')->name('expire');
    Route::post('/{quotation}/revise', [QuotationController::class, 'revise'])->middleware('tenant.permission:quotations.revise')->whereNumber('quotation')->name('revise');
    Route::get('/{quotation}/print', [QuotationController::class, 'print'])->middleware('tenant.permission:quotations.print')->whereNumber('quotation')->name('print');
    Route::get('/{quotation}/pdf', [QuotationController::class, 'pdf'])->middleware('tenant.permission:quotations.print')->whereNumber('quotation')->name('pdf');
    Route::post('/{quotation}/convert', [QuotationController::class, 'convert'])->middleware('tenant.permission:quotations.accept')->whereNumber('quotation')->name('convert');
});

Route::middleware(['auth', 'tenant.context'])->prefix('invoices')->name('invoices.')->group(function (): void {
    Route::get('/', [InvoiceController::class, 'dashboard'])->middleware('tenant.permission:invoices.view')->name('dashboard');
    Route::get('/list', [InvoiceController::class, 'index'])->middleware('tenant.permission:invoices.view')->name('index');
    Route::get('/create', [InvoiceController::class, 'create'])->middleware('tenant.permission:invoices.create')->name('create');
    Route::post('/', [InvoiceController::class, 'store'])->middleware('tenant.permission:invoices.create')->name('store');
    Route::post('/from-sales-order/{order}', [InvoiceController::class, 'convert'])->middleware('tenant.permission:invoices.convert_sales_order')->whereNumber('order')->name('convert');
    Route::get('/reports', [InvoiceController::class, 'reports'])->middleware('tenant.permission:invoices.view_reports')->name('reports');
    Route::get('/approvals/pending', [InvoiceController::class, 'approvals'])->middleware('tenant.permission:invoices.approve')->name('approvals.pending');
    Route::get('/{invoice}', [InvoiceController::class, 'show'])->middleware('tenant.permission:invoices.view')->whereNumber('invoice')->name('show');
    Route::post('/{invoice}/submit', [InvoiceController::class, 'submit'])->middleware('tenant.permission:invoices.update')->whereNumber('invoice')->name('submit');
    Route::post('/{invoice}/approve', [InvoiceController::class, 'approve'])->middleware('tenant.permission:invoices.approve')->whereNumber('invoice')->name('approve');
    Route::post('/{invoice}/reject', [InvoiceController::class, 'reject'])->middleware('tenant.permission:invoices.approve')->whereNumber('invoice')->name('reject');
    Route::post('/{invoice}/issue', [InvoiceController::class, 'issue'])->middleware('tenant.permission:invoices.issue')->whereNumber('invoice')->name('issue');
    Route::post('/{invoice}/cancel', [InvoiceController::class, 'cancel'])->middleware('tenant.permission:invoices.cancel')->whereNumber('invoice')->name('cancel');
    Route::post('/{invoice}/adjustment', [InvoiceController::class, 'createAdjustment'])->middleware('tenant.permission:invoices.create_credit_note')->whereNumber('invoice')->name('adjustment');
    Route::post('/adjustments/{adjustment}/submit', [InvoiceController::class, 'submitAdjustment'])->middleware('tenant.permission:invoices.create_credit_note')->whereNumber('adjustment')->name('adjustments.submit');
    Route::post('/adjustments/{adjustment}/approve', [InvoiceController::class, 'approveAdjustment'])->middleware('tenant.permission:invoices.approve_adjustment')->whereNumber('adjustment')->name('adjustments.approve');
    Route::post('/adjustments/{adjustment}/reject', [InvoiceController::class, 'rejectAdjustment'])->middleware('tenant.permission:invoices.approve_adjustment')->whereNumber('adjustment')->name('adjustments.reject');
    Route::post('/adjustments/{adjustment}/post', [InvoiceController::class, 'postAdjustment'])->middleware('tenant.permission:invoices.approve_adjustment')->whereNumber('adjustment')->name('adjustments.post');
    Route::post('/adjustments/{adjustment}/cancel', [InvoiceController::class, 'cancelAdjustment'])->middleware('tenant.permission:invoices.approve_adjustment')->whereNumber('adjustment')->name('adjustments.cancel');
    Route::get('/{invoice}/print', [InvoiceController::class, 'print'])->middleware('tenant.permission:invoices.print')->whereNumber('invoice')->name('print');
    Route::get('/{invoice}/pdf', [InvoiceController::class, 'pdf'])->middleware('tenant.permission:invoices.print')->whereNumber('invoice')->name('pdf');
});

Route::middleware(['auth', 'tenant.context'])->prefix('payments')->name('payments.')->group(function (): void {
    Route::get('/', [PaymentController::class, 'index'])->middleware('tenant.permission:payments.view')->name('index');
    Route::get('/create', [PaymentController::class, 'create'])->middleware('tenant.permission:payments.create')->name('create');
    Route::post('/', [PaymentController::class, 'store'])->middleware('tenant.permission:payments.create')->name('store');
    Route::get('/{payment}', [PaymentController::class, 'show'])->middleware('tenant.permission:payments.view')->whereNumber('payment')->name('show');
    Route::post('/{payment}/reverse', [PaymentController::class, 'reverse'])->middleware('tenant.permission:payments.reverse')->whereNumber('payment')->name('reverse');
    Route::get('/{payment}/receipt', [PaymentController::class, 'receipt'])->middleware('tenant.permission:payments.print_receipt')->whereNumber('payment')->name('receipt');
});

Route::middleware(['auth', 'tenant.context'])->prefix('crm')->name('crm.')->group(function (): void {
    Route::get('/', [CrmController::class, 'dashboard'])
        ->middleware('tenant.permission:crm.dashboard.view')->name('dashboard');
    Route::get('/customers', [CrmController::class, 'index'])
        ->middleware('tenant.permission:crm.customers.view')->name('customers.index');
    Route::get('/customers/create', [CrmController::class, 'create'])
        ->middleware('tenant.permission:crm.customers.create')->name('customers.create');
    Route::post('/customers', [CrmController::class, 'store'])
        ->middleware('tenant.permission:crm.customers.create')->name('customers.store');
    Route::get('/customers/{customer}', [CrmController::class, 'show'])
        ->middleware('tenant.permission:crm.customers.view')->whereNumber('customer')->name('customers.show');
    Route::get('/customers/{customer}/edit', [CrmController::class, 'edit'])
        ->middleware('tenant.permission:crm.customers.update')->whereNumber('customer')->name('customers.edit');
    Route::put('/customers/{customer}', [CrmController::class, 'update'])
        ->middleware('tenant.permission:crm.customers.update')->whereNumber('customer')->name('customers.update');
    Route::delete('/customers/{customer}', [CrmController::class, 'archive'])
        ->middleware('tenant.permission:crm.customers.archive')->whereNumber('customer')->name('customers.archive');
    Route::get('/categories', [CrmController::class, 'categories'])
        ->middleware('tenant.permission:crm.categories.manage')->name('categories.index');
    Route::post('/categories', [CrmController::class, 'storeCategory'])
        ->middleware('tenant.permission:crm.categories.manage')->name('categories.store');
    Route::put('/categories/{category}', [CrmController::class, 'updateCategory'])
        ->middleware('tenant.permission:crm.categories.manage')->whereNumber('category')->name('categories.update');
    Route::delete('/categories/{category}', [CrmController::class, 'deleteCategory'])
        ->middleware('tenant.permission:crm.categories.manage')->whereNumber('category')->name('categories.delete');
    Route::get('/groups', [CrmController::class, 'groups'])
        ->middleware('tenant.permission:crm.groups.manage')->name('groups.index');
    Route::post('/groups', [CrmController::class, 'storeGroup'])
        ->middleware('tenant.permission:crm.groups.manage')->name('groups.store');
    Route::put('/groups/{group}', [CrmController::class, 'updateGroup'])
        ->middleware('tenant.permission:crm.groups.manage')->whereNumber('group')->name('groups.update');
    Route::delete('/groups/{group}', [CrmController::class, 'deleteGroup'])
        ->middleware('tenant.permission:crm.groups.manage')->whereNumber('group')->name('groups.delete');
    Route::post('/customers/{customer}/contacts', [CrmController::class, 'storeContact'])
        ->middleware('tenant.permission:crm.contacts.manage')->whereNumber('customer')->name('contacts.store');
    Route::post('/customers/{customer}/addresses', [CrmController::class, 'storeAddress'])
        ->middleware('tenant.permission:crm.addresses.manage')->whereNumber('customer')->name('addresses.store');
    Route::put('/customers/{customer}/contacts/{contact}', [CrmController::class, 'updateContact'])
        ->middleware('tenant.permission:crm.contacts.manage')->whereNumber(['customer', 'contact'])->name('contacts.update');
    Route::delete('/customers/{customer}/contacts/{contact}', [CrmController::class, 'deleteContact'])
        ->middleware('tenant.permission:crm.contacts.manage')->whereNumber(['customer', 'contact'])->name('contacts.delete');
    Route::put('/customers/{customer}/addresses/{address}', [CrmController::class, 'updateAddress'])
        ->middleware('tenant.permission:crm.addresses.manage')->whereNumber(['customer', 'address'])->name('addresses.update');
    Route::delete('/customers/{customer}/addresses/{address}', [CrmController::class, 'deleteAddress'])
        ->middleware('tenant.permission:crm.addresses.manage')->whereNumber(['customer', 'address'])->name('addresses.delete');
    Route::put('/customers/{customer}/activities/{activity}', [CrmController::class, 'updateActivity'])
        ->middleware('tenant.permission:crm.manage_activities')->whereNumber(['customer', 'activity'])->name('activities.update');
    Route::delete('/customers/{customer}/activities/{activity}', [CrmController::class, 'deleteActivity'])
        ->middleware('tenant.permission:crm.manage_activities')->whereNumber(['customer', 'activity'])->name('activities.delete');
    Route::post('/customers/{customer}/activities', [CrmController::class, 'storeActivity'])
        ->middleware('tenant.permission:crm.manage_activities')->whereNumber('customer')->name('activities.store');
    Route::post('/customers/{customer}/reviews', [CrmController::class, 'storeReview'])
        ->middleware('tenant.permission:crm.update')->whereNumber('customer')->name('reviews.store');
    Route::get('/followups', [CrmController::class, 'followups'])
        ->middleware('tenant.permission:crm.followups.view')->name('followups.index');
    Route::post('/followups', [CrmController::class, 'storeFollowup'])
        ->middleware('tenant.permission:crm.followups.create')->name('followups.store');
    Route::post('/followups/{followup}/complete', [CrmController::class, 'completeFollowup'])
        ->middleware('tenant.permission:crm.followups.complete')->whereNumber('followup')->name('followups.complete');
    Route::post('/followups/{followup}/cancel', [CrmController::class, 'cancelFollowup'])
        ->middleware('tenant.permission:crm.manage_followups')->whereNumber('followup')->name('followups.cancel');
    Route::get('/statements', [CrmController::class, 'statementIndex'])
        ->middleware('tenant.permission:crm.statements.view')->name('statements.index');
    Route::get('/credit', [CrmController::class, 'creditIndex'])
        ->middleware('tenant.permission:crm.credit.view')->name('credit.index');
    Route::get('/customers/{customer}/credit', [CrmController::class, 'credit'])
        ->middleware('tenant.permission:crm.credit.view')->whereNumber('customer')->name('credit.show');
    Route::post('/customers/{customer}/credit', [CrmController::class, 'requestCredit'])
        ->middleware('tenant.permission:crm.credit.manage')->whereNumber('customer')->name('credit.request');
    Route::post('/credit-reviews/{review}/approve', [CrmController::class, 'approveCredit'])
        ->middleware('tenant.permission:crm.approve_credit')->whereNumber('review')->name('credit.approve');
    Route::post('/credit-reviews/{review}/reject', [CrmController::class, 'rejectCredit'])
        ->middleware('tenant.permission:crm.approve_credit')->whereNumber('review')->name('credit.reject');
    Route::get('/customers/{customer}/statements', [CrmController::class, 'statements'])
        ->middleware('tenant.permission:crm.statements.view')->whereNumber('customer')->name('statements.show');
    Route::post('/customers/{customer}/documents', [CrmController::class, 'uploadDocument'])
        ->middleware('tenant.permission:crm.documents.manage')->whereNumber('customer')->name('documents.store');
    Route::get('/customers/{customer}/documents/{document}/download', [CrmController::class, 'downloadDocument'])
        ->middleware('tenant.permission:crm.documents.manage')->whereNumber(['customer', 'document'])->name('documents.download');
    Route::delete('/customers/{customer}/documents/{document}', [CrmController::class, 'deleteDocument'])
        ->middleware('tenant.permission:crm.documents.manage')->whereNumber(['customer', 'document'])->name('documents.delete');
    Route::get('/reports', [CrmController::class, 'reports'])
        ->middleware('tenant.permission:crm.reports.view')->name('reports.index');
});

Route::middleware(['auth', 'tenant.context'])->prefix('system-settings')->name('system-settings.')->group(function (): void {
    Route::get('/', [SystemConfigurationController::class, 'index'])
        ->middleware('tenant.permission:system_settings.view')
        ->name('index');
    Route::put('/financial', [SystemConfigurationController::class, 'saveFinancial'])
        ->middleware('tenant.permission:system_settings.manage')
        ->name('financial.update');
    Route::post('/periods', [SystemConfigurationController::class, 'savePeriod'])
        ->middleware('tenant.permission:system_settings.manage')
        ->name('periods.store');
    Route::post('/periods/{period}/lock', [SystemConfigurationController::class, 'lockPeriod'])
        ->middleware('tenant.permission:system_settings.manage')
        ->whereNumber('period')
        ->name('periods.lock');
    Route::put('/regional', [SystemConfigurationController::class, 'saveRegional'])
        ->middleware('tenant.permission:system_settings.manage')
        ->name('regional.update');
    Route::put('/quotation-approval', [SystemConfigurationController::class, 'saveQuotationApproval'])
        ->middleware('tenant.permission:system_settings.manage')
        ->name('quotation-approval.update');
    Route::put('/sales-order-approval', [SystemConfigurationController::class, 'saveSalesOrderApproval'])
        ->middleware('tenant.permission:system_settings.manage')
        ->name('sales-order-approval.update');
    Route::put('/invoice-approval', [SystemConfigurationController::class, 'saveInvoiceApproval'])
        ->middleware('tenant.permission:system_settings.manage')
        ->name('invoice-approval.update');
    Route::put('/documents', [SystemConfigurationController::class, 'saveDocuments'])
        ->middleware('tenant.permission:system_settings.documents.manage')
        ->name('documents.update');
    Route::put('/pos', [SystemConfigurationController::class, 'savePos'])
        ->middleware('tenant.permission:system_settings.manage')
        ->name('pos.update');
    Route::put('/security', [SystemConfigurationController::class, 'saveSecurity'])
        ->middleware('tenant.permission:system_settings.security.manage')
        ->name('security.update');
    Route::post('/tax', [SystemConfigurationController::class, 'saveTax'])
        ->middleware('tenant.permission:system_settings.tax.manage')
        ->name('tax.store');
    Route::delete('/tax/{tax}', [SystemConfigurationController::class, 'deleteTax'])
        ->middleware('tenant.permission:system_settings.tax.manage')
        ->whereNumber('tax')
        ->name('tax.delete');
    Route::put('/numbering', [SystemConfigurationController::class, 'saveNumbering'])
        ->middleware('tenant.permission:system_settings.numbering.manage')
        ->name('numbering.update');
    Route::post('/numbering/preview', [SystemConfigurationController::class, 'previewNumber'])
        ->middleware('tenant.permission:system_settings.numbering.manage')
        ->name('numbering.preview');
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
    Route::put('/{user}/branch-permissions', [UserPermissionOverrideController::class, 'updateBranchPermissions'])
        ->middleware('tenant.permission:permission_overrides.manage')
        ->whereNumber('user')
        ->name('branch-permissions.update');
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
    Route::get('/legacy/dashboard', CompanyBranchDashboardController::class)->name('erp.dashboard');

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
    Route::post('/branches/{branch}/status', [BranchController::class, 'setStatus'])
        ->middleware('location.access:branch,update')
        ->whereNumber('branch')
        ->name('branches.status');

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
    Route::post('/warehouses/{warehouse}/status', [WarehouseController::class, 'setStatus'])
        ->middleware('location.access:warehouse,update')
        ->whereNumber('warehouse')
        ->name('warehouses.status');
});
