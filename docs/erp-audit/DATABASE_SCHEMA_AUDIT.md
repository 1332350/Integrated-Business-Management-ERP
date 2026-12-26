# Database Schema Audit

## Safe audit scope

The audit is based on migration definitions and test SQLite execution. No Supabase credentials or live business data were accessed, and no migration or destructive database operation was run.

## Core tables

### Users and identity

- `users`: conventional `id`, email unique, password, admin flag
- `user_profiles`: composite? primary key is `user_id`
- `tenant_memberships`: `id`, unique tenant/user, tenant membership status
- `tenant_user_profiles`: composite primary key `[tenant_id, user_id]`
- `user_security_settings`: primary key `user_id`
- `user_sessions`: `id`, unique session hash
- `user_login_histories`: `id`

### Platform and tenants

- `tenants`: `id`, unique slug
- `companies`: `id`, tenant `tenant_id`, tenant/company code unique
- `branches`: `id`, company and optional tenant, tenant/branch code unique
- `warehouses`: `id`, branch and optional tenant, tenant/warehouse code unique

Composite and uniqueness evidence:

- tenant-scoped company code: `[tenant_id, company_code]`
- tenant-scoped branch code: `[tenant_id, branch_code]`
- tenant-scoped warehouse code: `[tenant_id, warehouse_code]`
- branch/warehouse composite foreign-key constraints exist in the location-access migration

### Roles and permissions

- `permission_modules`: `[scope, code]` unique
- `permissions`: `id`, `[scope, code]` unique
- `roles`: `id`, `[tenant_id, code]` unique
- `role_permissions`: composite primary `[role_id, permission_id]`
- `user_roles`: composite primary `[tenant_id, user_id, role_id]`
- `user_permission_overrides`: `id`, unique `[tenant_id, user_id, permission_id]`
- `platform_roles`, `platform_role_permissions`, `platform_role_user`

### Location access

- `user_access_policies`: unique `[tenant_id, user_id]`
- `user_branch_access`: composite primary `[tenant_id, user_id, branch_id]`
- `user_warehouse_access`: composite primary `[tenant_id, user_id, warehouse_id]`
- Default branch/warehouse fields are tenant/company-aware in the migration

### Invitations

- `user_invitations`: `id`, unique token hash
- `user_invitation_roles`: composite invitation/tenant/role foreign-key design
- `user_invitation_permission_assignments`: proposed and un-applied migration
- `user_branch_permission_assignments`: proposed and un-applied migration

### Audit

- `audit_logs`: conventional `id`, tenant, actor, target, action, module and append-only model protection

### CRM

- `customers`: `id`, tenant/company and tenant/company/code uniqueness
- `customer_categories`, `customer_groups`
- `customer_group_members`: composite primary `[customer_id, customer_group_id]`
- `customer_contacts`, `customer_addresses`
- `customer_followups`, `customer_activities`
- `customer_credit_profiles`: customer unique; tenant/company/customer unique
- `customer_credit_reviews`
- `customer_documents`

## Foreign-key and ownership observations

- Tenant ownership exists across core identity, role, invitation and CRM tables.
- Company ownership exists for companies and CRM/customer records.
- Branch relationships exist for branches and warehouses.
- CRM `customers.branch_id` is not protected by a migration-level composite tenant/company/branch foreign key.
- CRM category/group/customer tables use tenant/company foreign keys but application scoping remains the primary guard.
- Shop-scoped assignment migration uses ordinary foreign keys, without composite tenant/company/branch constraints.
- Warehouse `tenant_id` is added by a later migration and populated from branches.

## Potential inconsistencies

1. The project has both a legacy unassigned-company route model and tenant-scoped company routes.
2. The CRM customer code migration is tenant/company scoped, but its migration implementation is separate from existing sales data.
3. `user_permission_overrides` is global within a tenant; the separate shop table is required for branch scope.
4. Shop assignment migration is not applied.
5. CRM statements refer to nonexistent invoice/payment/ledger transactions.
6. No foreign-key relationships exist for any missing sales, purchasing, finance or HR modules.

## Live database status

No live PostgreSQL/Supabase read was performed. Live table, index and constraint status must be verified through an approved read-only connection before deployment.
