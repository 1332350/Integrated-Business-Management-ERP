# Modules 01–30 Detailed Audit

## 1. Company, Branch & Warehouse Management

- **Status:** PARTIALLY COMPLETE
- **Tables:** `companies`, `branches`, `warehouses`
- **Models:** `Company`, `Branch`, `Warehouse`
- **Controllers:** `CompanyController`, `BranchController`, `WarehouseController`, `PlatformTenantController`
- **Services:** `TenantProvisioningService`, `TenantOnboardingService`, `LocationAccessService`
- **Routes:** `/company`, `/workspace/company`, `/branches*`, `/warehouses*`, `/platform/tenants*`
- **UI:** company profile, branch CRUD, warehouse CRUD, onboarding and location management
- **Permissions:** company profile, branch and warehouse permissions
- **Isolation:** tenant and company in tenant routes; branch and warehouse tenant ownership in models/migrations
- **Audit:** company, branch and warehouse writes use `AuditService`
- **Tests:** company/branch/warehouse and cross-tenant tests exist
- **Missing:** complete stock/warehouse operations and more consistent legacy-route removal
- **Dependencies:** tenant context, location access, permission service
- **Recommended next:** repair two failing location tests and harden branch/warehouse composite tenant validation

## 2. User Management, Roles & Permissions

- **Status:** PARTIALLY COMPLETE
- **Tables:** `users`, `tenant_memberships`, `tenant_user_profiles`, `user_profiles`, `roles`, `permissions`, `role_permissions`, `user_roles`, `user_permission_overrides`, `user_access_policies`, `user_branch_access`, `user_warehouse_access`, `user_invitations`, shop-scoped assignment tables
- **Models:** `User`, `Role`, `Permission`, `PermissionModule`, `TenantMembership`, `UserInvitation`, location and override models
- **Controllers/services:** user, role, invitation, session, override and location controllers/services
- **Routes:** `/users*`, `/roles*`, `/invitations/{token}`
- **UI:** user CRUD/profile, invitations, roles, permission overrides, sessions, branch and warehouse access
- **Permissions:** dynamic tenant permission catalogue
- **Isolation:** tenant membership and tenant-scoped role/permission assignments
- **Branch:** shop-scoped assignments exist but migration is unapplied
- **Audit:** role, user, override and invitation actions audited
- **Tests:** role, session, location, invitation and permission tests exist
- **Missing:** migration application approval, complete branch-only middleware integration, review UI consistency
- **Dependencies:** tenant context, membership, role and location services

## 3. System Configuration

- **Status:** NEEDS VERIFICATION
- **Tables:** permissions, role templates, tenant settings, companies
- **Models:** `Tenant`, `Permission`, `RoleTemplate`, `Company`
- **Controllers/routes:** role management and company settings
- **UI:** company settings and role configuration
- **Permissions:** `system_settings.*` exists in catalogue
- **Missing:** no dedicated system configuration controller, route or settings persistence UI for general ERP settings
- **Audit:** limited through specific services
- **Tests:** role and seeder tests
- **Recommended next:** implement only if tenant-level settings requirements are known

## 4. CRM & Customer Management

- **Status:** PARTIALLY COMPLETE
- **Tables:** `customers`, categories, groups, members, contacts, addresses, follow-ups, activities, credit profiles/reviews, documents
- **Models:** all CRM models listed in the project
- **Controllers/services:** `CrmController`, `CrmService`
- **Routes:** `/crm*`
- **UI:** dashboard, customer CRUD/profile, categories, groups, follow-ups, credit, statements, reports
- **Permissions:** CRM permissions in catalogue
- **Tenant/company:** enforced in CRM controller and service
- **Branch:** partial active-branch filtering and direct record checks
- **Audit:** CRM create/update/archive/follow-up/credit/document actions
- **Missing:** real statements from AR/ledger, PDF/Excel, full export, all 360-degree financial tabs depend on missing modules
- **Tests:** CRM feature tests exist

## 5. Quotation Management

- **Status:** NOT STARTED
- **Evidence:** permission catalogue only; no quote model, migration, controller, route or view

## 6. Sales Order Management

- **Status:** NOT STARTED
- **Evidence:** permission catalogue only; no model, migration, controller, route or view

## 7. Tax Invoice & Billing

- **Status:** NOT STARTED
- **Evidence:** no invoice, credit/debit note or invoice-line model/schema/controller/routes/views

## 8. POS Management

- **Status:** NOT STARTED
- **Evidence:** permission catalogue only; no POS model/controller/routes/views

## 9. Inventory & Stock Management

- **Status:** NOT STARTED
- **Evidence:** no stock tables/models/controllers/routes except location and CRM files

## 10. Warehouse Operations

- **Status:** PARTIALLY COMPLETE
- **Existing:** warehouse CRUD and location access
- **Missing:** receiving, put-away, pick, pack, stock movement, cycle count and warehouse transaction operations

## 11. Purchase Management

- **Status:** NOT STARTED
- **Evidence:** permission catalogue entries only

## 12. Supplier Management

- **Status:** NOT STARTED
- **Evidence:** permission catalogue entries only

## 13. Finance Management

- **Status:** NOT STARTED
- **Evidence:** permission catalogue entries only

## 14. Accounts Receivable / Accounts Payable

- **Status:** NOT STARTED
- **Evidence:** no financial transaction tables or controllers

## 15. General Ledger & Accounting

- **Status:** NOT STARTED
- **Evidence:** no journal, ledger or chart-of-accounts implementation

## 16. Tax Management

- **Status:** NOT STARTED
- **Evidence:** company tax fields exist, but no tax engine, tax codes or tax transactions

## 17. Budget & Cost Management

- **Status:** NOT STARTED
- **Evidence:** no models, migrations or routes

## 18. Employee Management

- **Status:** NOT STARTED
- **Evidence:** tenant user profiles contain employment fields, but no employee master module

## 19. Attendance & Leave

- **Status:** NOT STARTED
- **Evidence:** permission catalogue entries only

## 20. Payroll

- **Status:** NOT STARTED
- **Evidence:** permission catalogue entries only

## 21. Recruitment & Performance

- **Status:** NOT STARTED

## 22. Expense Management

- **Status:** NOT STARTED
- **Evidence:** permission catalogue entries only

## 23. Fixed Assets

- **Status:** NOT STARTED

## 24. Vehicle & Fleet

- **Status:** NOT STARTED

## 25. Machinery & Maintenance

- **Status:** NOT STARTED

## 26. Project & Job Management

- **Status:** NOT STARTED

## 27. Manufacturing

- **Status:** NOT STARTED

## 28. Reports & Business Intelligence

- **Status:** PARTIALLY COMPLETE
- **Existing:** CRM report list, customer master report, audit log search and basic dashboard KPIs
- **Missing:** real BI, standardized exports, PDF/Excel, aging, sales, inventory, payroll and financial reports

## 29. Approval & Workflow

- **Status:** NOT STARTED
- **Evidence:** no approval engine or workflow tables/services/routes

## 30. Notifications, Integrations & Automation

- **Status:** PARTIALLY COMPLETE
- **Existing:** Laravel notification class exists for invitation email, but manual-link work removed mail dispatch; password reset, audit and session notification UI exist
- **Missing:** notification centre persistence, automations, integrations, webhooks, jobs and API framework
