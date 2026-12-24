<?php

namespace Database\Seeders;

use App\Models\RoleTemplate;
use Illuminate\Database\Seeder;

class RoleTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $templates = [
            ['company-owner', 'Company Owner', 'Ownership', ['*']],
            ['company-administrator', 'Company Administrator', 'Administration', [
                'dashboard.view', 'company.profile.view', 'company.profile.edit',
                'branches.view', 'branches.create', 'branches.edit',
                'warehouses.view', 'warehouses.create', 'warehouses.edit',
                'users.view', 'users.create', 'users.edit', 'users.activate',
                'users.deactivate', 'users.suspend', 'users.assign_roles',
                'users.reset_password', 'users.view_activity', 'users.sessions.revoke',
                'roles.view', 'roles.create', 'roles.edit', 'roles.assign_permissions',
                'permission_overrides.view', 'permission_overrides.manage',
                'audit_logs.view', 'system_settings.view',
            ]],
            ['general-manager', 'General Manager', 'Management', [
                'dashboard.view', 'branches.view', 'warehouses.view', 'users.view',
                'inventory.stock.view', 'purchasing.purchase_orders.view',
                'purchasing.purchase_orders.approve', 'sales.orders.view',
                'sales.orders.approve', 'reports.view',
            ]],
            ['branch-manager', 'Branch Manager', 'Operations', [
                'dashboard.view', 'branches.view', 'warehouses.view',
                'inventory.stock.view', 'inventory.stock.count',
                'inventory.stock.transfer.view', 'inventory.stock.transfer.create',
                'sales.orders.view', 'sales.orders.create', 'reports.view',
            ]],
            ['finance-manager', 'Finance Manager', 'Finance', [
                'dashboard.view', 'finance.view', 'finance.manage_settings',
                'accounting.journals.view', 'accounting.journals.create',
                'accounting.journals.approve', 'accounting.journals.post',
                'accounting.accounts_payable.view', 'accounting.accounts_receivable.view',
                'reports.view', 'reports.export',
            ]],
            ['accountant', 'Accountant', 'Finance', [
                'dashboard.view', 'finance.view', 'accounting.journals.view',
                'accounting.journals.create', 'accounting.accounts_payable.view',
                'accounting.accounts_receivable.view', 'reports.view',
            ]],
            ['purchasing-officer', 'Purchasing Officer', 'Purchasing', [
                'dashboard.view', 'suppliers.view', 'suppliers.create', 'suppliers.edit',
                'purchasing.purchase_orders.view', 'purchasing.purchase_orders.create',
                'purchasing.purchase_orders.edit', 'purchasing.purchase_orders.submit',
                'purchasing.purchase_requisitions.view', 'purchasing.purchase_requisitions.create',
            ]],
            ['warehouse-manager', 'Warehouse Manager', 'Inventory', [
                'dashboard.view', 'warehouses.view', 'inventory.stock.view',
                'inventory.stock.adjust', 'inventory.stock.count',
                'inventory.stock.transfer.view', 'inventory.stock.transfer.create',
                'purchasing.grn.view', 'purchasing.grn.create', 'purchasing.grn.post',
            ]],
            ['sales-manager', 'Sales Manager', 'Sales', [
                'dashboard.view', 'customers.view', 'customers.create', 'customers.edit',
                'sales.quotations.view', 'sales.quotations.create', 'sales.quotations.approve',
                'sales.orders.view', 'sales.orders.create', 'sales.orders.approve',
                'sales.discounts.approve', 'reports.view',
            ]],
            ['cashier', 'Cashier', 'Sales', [
                'dashboard.view', 'pos.sales.view', 'pos.sales.create',
                'pos.cash.manage', 'customers.view',
            ]],
            ['hr-manager', 'HR Manager', 'Human Resources', [
                'dashboard.view', 'hr.employees.view', 'hr.employees.create',
                'hr.employees.edit', 'hr.attendance.view', 'hr.leave.view',
                'hr.leave.approve', 'hr.payroll.view', 'reports.view',
            ]],
            ['hr-officer', 'HR Officer', 'Human Resources', [
                'hr.employees.view', 'hr.employees.create', 'hr.employees.edit',
                'hr.attendance.view', 'hr.attendance.create', 'hr.leave.view',
                'hr.leave.create',
            ]],
            ['auditor', 'Auditor', 'Audit', [
                'dashboard.view', 'audit_logs.view', 'reports.view',
                'accounting.journals.view', 'inventory.stock.view',
                'purchasing.purchase_orders.view', 'sales.orders.view',
            ]],
        ];

        foreach ($templates as [$code, $name, $category, $permissionCodes]) {
            RoleTemplate::query()->updateOrCreate(
                ['code' => $code],
                [
                    'name' => $name,
                    'category' => $category,
                    'description' => "Starting permission set for the {$name} role.",
                    'permission_codes' => $permissionCodes,
                    'is_system' => true,
                ],
            );
        }
    }
}
