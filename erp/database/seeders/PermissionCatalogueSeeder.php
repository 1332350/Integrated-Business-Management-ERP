<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\PermissionModule;
use Illuminate\Database\Seeder;

class PermissionCatalogueSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['tenant' => $this->catalogue(), 'platform' => $this->platformCatalogue()] as $scope => $modules) {
            foreach ($modules as $moduleCode => [$moduleName, $permissionDescriptions]) {
                $module = PermissionModule::query()->updateOrCreate(
                    ['scope' => $scope, 'code' => $moduleCode],
                    ['name' => $moduleName],
                );

                foreach ($permissionDescriptions as $code => $description) {
                    $action = substr($code, strrpos($code, '.') + 1);
                    Permission::query()->updateOrCreate(
                        ['scope' => $scope, 'code' => $code],
                        [
                            'permission_module_id' => $module->id,
                            'name' => ucfirst(str_replace('_', ' ', $action)),
                            'action' => $action,
                            'description' => $description,
                            'is_restricted' => in_array($action, [
                                'approve', 'assign_roles', 'assign_permissions', 'manage_settings',
                                'post', 'reverse', 'export', 'delete', 'suspend',
                            ], true),
                            'is_owner_protected' => in_array($code, [
                                'company.ownership.transfer',
                                'users.owner.transfer',
                            ], true),
                        ],
                    );
                }
            }
        }
    }

    /**
     * @return array<string, array{string, array<string, string>}>
     */
    private function catalogue(): array
    {
        return [
            'dashboard' => ['Dashboard', [
                'dashboard.view' => 'View tenant dashboard and summary information.',
            ]],
            'company' => ['Company Management', [
                'company.profile.view' => 'View company profiles.',
                'company.profile.create' => 'Create company profiles.',
                'company.profile.edit' => 'Update company profiles.',
                'company.profile.manage_settings' => 'Manage company settings.',
                'company.ownership.transfer' => 'Transfer protected company ownership.',
            ]],
            'branches' => ['Branch Management', [
                'branches.view' => 'View authorized branches.',
                'branches.create' => 'Create branches.',
                'branches.edit' => 'Update branches.',
                'branches.delete' => 'Delete eligible branches.',
                'branches.manage_access' => 'Manage branch access.',
                'branches.switch' => 'Switch to an assigned branch context.',
            ]],
            'warehouses' => ['Warehouse Management', [
                'warehouses.view' => 'View authorized warehouses.',
                'warehouses.create' => 'Create warehouses.',
                'warehouses.edit' => 'Update warehouses.',
                'warehouses.delete' => 'Delete eligible warehouses.',
                'warehouses.manage_access' => 'Manage warehouse access.',
            ]],
            'users' => ['User Management', [
                'users.view' => 'View tenant users.',
                'users.create' => 'Invite and create tenant users.',
                'users.edit' => 'Update tenant user profiles.',
                'users.activate' => 'Activate tenant accounts.',
                'users.deactivate' => 'Deactivate tenant accounts.',
                'users.suspend' => 'Suspend tenant accounts.',
                'users.reset_password' => 'Request tenant user password resets.',
                'users.assign_roles' => 'Assign roles the actor is authorized to delegate.',
                'users.view_activity' => 'View user activity and login history.',
                'users.sessions.revoke' => 'Revoke tenant user sessions.',
                'users.owner.transfer' => 'Transfer the protected Company Owner assignment.',
            ]],
            'roles' => ['Role Management', [
                'roles.view' => 'View tenant roles.',
                'roles.create' => 'Create and duplicate tenant roles.',
                'roles.edit' => 'Edit eligible tenant roles.',
                'roles.delete' => 'Delete unused custom tenant roles.',
                'roles.assign_permissions' => 'Assign permissions the actor is authorized to delegate.',
            ]],
            'permission_overrides' => ['Permission Overrides', [
                'permission_overrides.view' => 'View user permission overrides.',
                'permission_overrides.manage' => 'Create and change user permission overrides.',
            ]],
            'products' => ['Product Management', [
                'products.view' => 'View products.',
                'products.create' => 'Create products.',
                'products.edit' => 'Update products.',
                'products.delete' => 'Delete eligible products.',
                'products.import' => 'Import products.',
                'products.export' => 'Export products.',
            ]],
            'services' => ['Service Management', [
                'services.view' => 'View services.',
                'services.create' => 'Create services.',
                'services.edit' => 'Update services.',
                'services.delete' => 'Delete eligible services.',
            ]],
            'inventory' => ['Inventory', [
                'inventory.stock.view' => 'View authorized inventory stock.',
                'inventory.stock.adjust' => 'Adjust inventory stock.',
                'inventory.stock.export' => 'Export inventory stock.',
                'inventory.stock.count' => 'Perform stock counts.',
            ]],
            'stock_transfers' => ['Stock Transfers', [
                'inventory.stock.transfer.view' => 'View authorized stock transfers.',
                'inventory.stock.transfer.create' => 'Create stock transfers.',
                'inventory.stock.transfer.approve' => 'Approve stock transfers.',
                'inventory.stock.transfer.cancel' => 'Cancel eligible stock transfers.',
            ]],
            'suppliers' => ['Suppliers', [
                'suppliers.view' => 'View suppliers.',
                'suppliers.create' => 'Create suppliers.',
                'suppliers.edit' => 'Update suppliers.',
                'suppliers.delete' => 'Delete eligible suppliers.',
            ]],
            'purchasing' => ['Purchasing', [
                'purchasing.purchase_orders.view' => 'View purchase orders.',
                'purchasing.purchase_orders.create' => 'Create purchase orders.',
                'purchasing.purchase_orders.edit' => 'Update draft purchase orders.',
                'purchasing.purchase_orders.approve' => 'Approve purchase orders within assigned limits.',
                'purchasing.purchase_orders.reject' => 'Reject purchase orders.',
                'purchasing.purchase_orders.submit' => 'Submit purchase orders.',
                'purchasing.purchase_orders.cancel' => 'Cancel eligible purchase orders.',
                'purchasing.purchase_orders.export' => 'Export purchase orders.',
                'purchasing.purchase_requisitions.view' => 'View purchase requisitions.',
                'purchasing.purchase_requisitions.create' => 'Create purchase requisitions.',
                'purchasing.purchase_requisitions.approve' => 'Approve purchase requisitions.',
            ]],
            'grn' => ['Goods Received Notes', [
                'purchasing.grn.view' => 'View goods received notes.',
                'purchasing.grn.create' => 'Create goods received notes.',
                'purchasing.grn.edit' => 'Update eligible goods received notes.',
                'purchasing.grn.post' => 'Post goods received notes.',
                'purchasing.grn.reverse' => 'Reverse posted goods received notes.',
            ]],
            'customers' => ['Customers', [
                'customers.view' => 'View customers.',
                'customers.create' => 'Create customers.',
                'customers.edit' => 'Update customers.',
                'customers.delete' => 'Delete eligible customers.',
                'customers.export' => 'Export customers.',
            ]],
            'crm' => ['CRM', [
                'crm.view' => 'View CRM information.',
                'crm.create' => 'Create CRM records.',
                'crm.update' => 'Update CRM records.',
                'crm.delete' => 'Delete or archive eligible CRM records.',
                'crm.export' => 'Export CRM records.',
                'crm.manage_categories' => 'Manage customer categories.',
                'crm.manage_groups' => 'Manage customer groups.',
                'crm.manage_contacts' => 'Manage customer contacts.',
                'crm.manage_addresses' => 'Manage customer addresses.',
                'crm.manage_followups' => 'Manage customer follow-ups.',
                'crm.manage_activities' => 'Manage customer activities.',
                'crm.manage_credit' => 'Manage customer credit profiles.',
                'crm.approve_credit' => 'Approve or reject customer credit reviews.',
                'crm.manage_documents' => 'Manage customer documents.',
                'crm.view_reports' => 'View CRM reports.',
                'crm.dashboard.view' => 'View CRM dashboard information.',
                'crm.customers.view' => 'View CRM customers.',
                'crm.customers.create' => 'Create CRM customers.',
                'crm.customers.update' => 'Update CRM customers.',
                'crm.customers.archive' => 'Archive CRM customers.',
                'crm.customers.export' => 'Export CRM customers.',
                'crm.categories.manage' => 'Manage customer categories.',
                'crm.groups.manage' => 'Manage customer groups.',
                'crm.contacts.manage' => 'Manage customer contacts.',
                'crm.addresses.manage' => 'Manage customer addresses.',
                'crm.history.view' => 'View customer history.',
                'crm.followups.view' => 'View customer follow-ups.',
                'crm.followups.create' => 'Create customer follow-ups.',
                'crm.followups.assign' => 'Assign customer follow-ups.',
                'crm.followups.complete' => 'Complete customer follow-ups.',
                'crm.credit.view' => 'View customer credit.',
                'crm.credit.manage' => 'Manage credit limit change requests.',
                'crm.credit.override' => 'Approve authorized credit overrides.',
                'crm.statements.view' => 'View customer statements.',
                'crm.statements.export' => 'Export customer statements.',
                'crm.documents.manage' => 'Manage secure customer documents.',
                'crm.reports.view' => 'View CRM reports.',
            ]],
            'quotations' => ['Quotations', [
                'sales.quotations.view' => 'View sales quotations.',
                'sales.quotations.create' => 'Create sales quotations.',
                'sales.quotations.edit' => 'Update eligible quotations.',
                'sales.quotations.approve' => 'Approve sales quotations.',
                'sales.quotations.reject' => 'Reject sales quotations.',
                'sales.quotations.submit' => 'Submit sales quotations.',
                'sales.quotations.export' => 'Export sales quotations.',
                'quotations.view' => 'View quotations.',
                'quotations.create' => 'Create quotations.',
                'quotations.update' => 'Update draft quotations.',
                'quotations.delete' => 'Delete draft quotations.',
                'quotations.approve' => 'Approve quotations.',
                'quotations.send' => 'Send approved quotations.',
                'quotations.accept' => 'Accept sent quotations.',
                'quotations.reject' => 'Reject quotations.',
                'quotations.cancel' => 'Cancel eligible quotations.',
                'quotations.revise' => 'Create quotation revisions.',
                'quotations.print' => 'Print and preview quotations.',
                'quotations.export' => 'Export quotation reports.',
                'quotations.view_reports' => 'View quotation reports.',
            ]],
            'sales_orders' => ['Sales Orders', [
                'sales_orders.view' => 'View Sales Orders.',
                'sales_orders.create' => 'Create direct or quotation-derived Sales Orders.',
                'sales_orders.update' => 'Update draft Sales Orders.',
                'sales_orders.delete' => 'Delete draft Sales Orders.',
                'sales_orders.approve' => 'Approve pending Sales Orders.',
                'sales_orders.confirm' => 'Confirm approved Sales Orders.',
                'sales_orders.cancel' => 'Cancel eligible Sales Orders.',
                'sales_orders.close' => 'Close eligible Sales Orders.',
                'sales_orders.amend' => 'Amend authorized Sales Orders.',
                'sales_orders.print' => 'Print and export Sales Order documents.',
                'sales_orders.export' => 'Export Sales Order reports.',
                'sales_orders.view_reports' => 'View Sales Order reports.',
                'sales_orders.convert_quotation' => 'Convert accepted quotations into Sales Orders.',
            ]],
            'invoices' => ['Tax Invoices & Billing', [
                'invoices.view' => 'View invoices.',
                'invoices.create' => 'Create direct or Sales Order invoices.',
                'invoices.update' => 'Update draft invoices.',
                'invoices.delete_draft' => 'Delete draft invoices.',
                'invoices.approve' => 'Approve invoices.',
                'invoices.issue' => 'Issue approved invoices.',
                'invoices.cancel' => 'Cancel eligible invoices.',
                'invoices.print' => 'Print and download invoices.',
                'invoices.export' => 'Export invoice reports.',
                'invoices.view_reports' => 'View invoice reports.',
                'invoices.convert_sales_order' => 'Convert confirmed Sales Orders into invoices.',
                'invoices.create_credit_note' => 'Create credit note adjustments.',
                'invoices.create_debit_note' => 'Create debit note adjustments.',
                'invoices.approve_adjustment' => 'Approve invoice adjustments.',
            ]],
            'pos' => ['Point of Sale', [
                'pos.view' => 'View POS dashboard and sales.',
                'pos.manage_terminals' => 'Create and configure POS terminals.',
                'pos.open_session' => 'Open a POS cashier session.',
                'pos.close_session' => 'Close a POS cashier session.',
                'pos.create_sale' => 'Create POS sales.',
                'pos.hold_sale' => 'Hold POS sales.',
                'pos.resume_sale' => 'Resume held POS sales.',
                'pos.cancel_sale' => 'Cancel POS sales.',
                'pos.apply_discount' => 'Apply POS discounts and overrides.',
                'pos.accept_cash' => 'Accept cash payments.',
                'pos.accept_card' => 'Accept card payments.',
                'pos.accept_bank_payment' => 'Accept bank payments.',
                'pos.cash_in' => 'Add cash to a POS session.',
                'pos.cash_out' => 'Remove cash from a POS session.',
                'pos.view_reports' => 'View POS reports.',
                'pos.export' => 'Export POS reports.',
                'pos.process_returns' => 'Process POS returns and credits.',
                'pos.override_price' => 'Override POS prices.',
                'pos.sales.view' => 'View point-of-sale transactions.',
                'pos.sales.create' => 'Create point-of-sale transactions.',
                'pos.sales.cancel' => 'Cancel eligible transactions.',
                'pos.sales.refund' => 'Process authorized refunds.',
                'pos.cash.manage' => 'Manage point-of-sale cash operations.',
            ]],
            'sales' => ['Sales', [
                'sales.orders.view' => 'View sales orders.',
                'sales.orders.create' => 'Create sales orders.',
                'sales.orders.edit' => 'Update eligible sales orders.',
                'sales.orders.approve' => 'Approve sales orders.',
                'sales.orders.cancel' => 'Cancel eligible sales orders.',
                'sales.orders.export' => 'Export sales orders.',
                'sales.discounts.approve' => 'Approve discounts within assigned limits.',
            ]],
            'payments' => ['Payments', [
                'payments.view' => 'View payments.',
                'payments.create' => 'Create payments.',
                'payments.allocate' => 'Allocate payments to invoices or advances.',
                'payments.print_receipt' => 'Print payment receipts.',
                'payments.export' => 'Export payment records.',
                'payments.approve' => 'Approve payments.',
                'payments.cancel' => 'Cancel eligible payments.',
                'payments.post' => 'Post payments.',
                'payments.reverse' => 'Reverse posted payments.',
            ]],
            'cash_management' => ['Cash Management', [
                'cash_management.view' => 'View cash management records.',
                'cash_management.create' => 'Create cash transactions.',
                'cash_management.approve' => 'Approve cash transactions.',
                'cash_management.post' => 'Post cash transactions.',
                'cash_management.reverse' => 'Reverse posted cash transactions.',
            ]],
            'bank_management' => ['Bank Management', [
                'bank_management.view' => 'View bank accounts and transactions.',
                'bank_management.manage_settings' => 'Manage bank settings.',
                'bank_management.reconcile' => 'Reconcile bank transactions.',
                'bank_management.export' => 'Export bank information.',
            ]],
            'finance' => ['Finance', [
                'finance.view' => 'View finance information.',
                'finance.manage_settings' => 'Manage finance settings.',
                'finance.export' => 'Export finance information.',
            ]],
            'accounting' => ['Accounting', [
                'accounting.journals.view' => 'View journal entries.',
                'accounting.journals.create' => 'Create journal entries.',
                'accounting.journals.edit' => 'Update eligible journal entries.',
                'accounting.journals.approve' => 'Approve journal entries.',
                'accounting.journals.post' => 'Post journal entries.',
                'accounting.journals.reverse' => 'Reverse posted journal entries.',
                'accounting.journals.export' => 'Export journal entries.',
            ]],
            'general_ledger' => ['General Ledger', [
                'accounting.general_ledger.view' => 'View general ledger activity.',
                'accounting.general_ledger.export' => 'Export general ledger activity.',
                'accounting.general_ledger.manage_settings' => 'Manage general ledger settings.',
            ]],
            'accounts_payable' => ['Accounts Payable', [
                'accounting.accounts_payable.view' => 'View accounts payable.',
                'accounting.accounts_payable.create' => 'Create accounts payable entries.',
                'accounting.accounts_payable.approve' => 'Approve accounts payable entries.',
                'accounting.accounts_payable.post' => 'Post accounts payable entries.',
                'accounting.accounts_payable.export' => 'Export accounts payable.',
            ]],
            'accounts_receivable' => ['Accounts Receivable', [
                'accounting.accounts_receivable.view' => 'View accounts receivable.',
                'accounting.accounts_receivable.create' => 'Create accounts receivable entries.',
                'accounting.accounts_receivable.approve' => 'Approve accounts receivable entries.',
                'accounting.accounts_receivable.post' => 'Post accounts receivable entries.',
                'accounting.accounts_receivable.export' => 'Export accounts receivable.',
            ]],
            'hr' => ['Human Resources', [
                'hr.employees.view' => 'View employee records.',
                'hr.employees.create' => 'Create employee records.',
                'hr.employees.edit' => 'Update employee records.',
                'hr.employees.delete' => 'Delete eligible employee records.',
                'hr.employees.export' => 'Export employee records.',
            ]],
            'payroll' => ['Payroll', [
                'hr.payroll.view' => 'View payroll records.',
                'hr.payroll.create' => 'Create payroll runs.',
                'hr.payroll.approve' => 'Approve payroll runs.',
                'hr.payroll.post' => 'Post payroll runs.',
                'hr.payroll.export' => 'Export payroll records.',
            ]],
            'attendance' => ['Attendance', [
                'hr.attendance.view' => 'View attendance.',
                'hr.attendance.create' => 'Record attendance.',
                'hr.attendance.edit' => 'Update attendance.',
                'hr.attendance.export' => 'Export attendance.',
            ]],
            'leave_management' => ['Leave Management', [
                'hr.leave.view' => 'View leave requests.',
                'hr.leave.create' => 'Create leave requests.',
                'hr.leave.approve' => 'Approve leave requests.',
                'hr.leave.reject' => 'Reject leave requests.',
                'hr.leave.cancel' => 'Cancel eligible leave requests.',
            ]],
            'reports' => ['Reports', [
                'reports.view' => 'View reports.',
                'reports.export' => 'Export reports.',
                'reports.print' => 'Print reports.',
            ]],
            'audit_logs' => ['Audit Logs', [
                'audit_logs.view' => 'View tenant audit logs.',
                'audit_logs.export' => 'Export tenant audit logs.',
            ]],
            'system_settings' => ['System Settings', [
                'system_settings.view' => 'View tenant system settings.',
                'system_settings.manage_settings' => 'Manage tenant system settings.',
                'system_settings.manage' => 'Manage tenant system configuration.',
                'system_settings.tax.manage' => 'Manage tenant tax configuration.',
                'system_settings.numbering.manage' => 'Manage document numbering configuration.',
                'system_settings.documents.manage' => 'Manage document and print configuration.',
                'system_settings.security.manage' => 'Manage tenant security configuration.',
            ]],
        ];
    }

    /**
     * @return array<string, array{string, array<string, string>}>
     */
    private function platformCatalogue(): array
    {
        return [
            'platform_tenants' => ['Customer Tenants', [
                'platform.dashboard.view' => 'View the platform administration dashboard.',
                'platform.tenants.view' => 'View customer tenants.',
                'platform.tenants.create' => 'Create customer tenants.',
                'platform.tenants.edit' => 'Update customer tenant settings.',
                'platform.tenants.suspend' => 'Suspend customer tenants.',
            ]],
            'platform_subscriptions' => ['Subscriptions', [
                'platform.subscriptions.view' => 'View SaaS subscriptions.',
                'platform.subscriptions.manage' => 'Manage SaaS subscriptions.',
            ]],
            'platform_users' => ['Platform Users', [
                'platform.users.view' => 'View platform users.',
                'platform.users.create' => 'Create platform users.',
                'platform.users.edit' => 'Update platform users.',
                'platform.users.suspend' => 'Suspend platform users.',
            ]],
            'platform_access_control' => ['Platform Access Control', [
                'platform.roles.manage' => 'Manage platform roles.',
                'platform.permissions.manage' => 'Manage platform permissions.',
            ]],
            'platform_configuration' => ['Platform Configuration', [
                'platform.configuration.manage_settings' => 'Manage platform configuration.',
            ]],
            'platform_audit' => ['Platform Audit', [
                'platform.audit_logs.view' => 'View platform audit logs.',
                'platform.audit_logs.export' => 'Export platform audit logs.',
            ]],
        ];
    }
}
