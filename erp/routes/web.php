<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\BranchContextController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\CompanyBranchDashboardController;
use App\Http\Controllers\CompanyController;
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
});

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::middleware(['auth', 'can:manage-erp-settings'])->group(function (): void {
    Route::get('/dashboard', CompanyBranchDashboardController::class)->name('erp.dashboard');
    Route::post('/branch-context', [BranchContextController::class, 'update'])->name('context.branch');

    Route::get('/company', [CompanyController::class, 'edit'])->name('company.edit');
    Route::post('/company', [CompanyController::class, 'save'])->name('company.save');

    Route::resource('branches', BranchController::class);
    Route::resource('warehouses', WarehouseController::class);
});
