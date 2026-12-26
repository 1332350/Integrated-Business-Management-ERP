# ERP Foundation Stabilization Report

## Summary

The branch-context warehouse prefill and assigned-user warehouse authorization failures were reproduced and fixed.
The ERP foundation now applies tenant, branch, warehouse, role, individual permission, and shop-scoped permission checks consistently.
No database migration was applied and no destructive database operation was run.

## Root Causes

### Branch-context warehouse prefill

- `BranchContextController` assumed every branch switch had an active tenant and queried only tenant-owned branches.
- Legacy `is_admin` users therefore received `403` before setting `active_branch_id`.
- The warehouse index also mixed active-session filtering with explicit `branch_id` filters.

### Assigned-user warehouse read-only access

- The warehouse view route resolved `warehouses.view` through `PermissionService::allowsForBranch()`.
- That method applied the branch-assignment gate before checking warehouse assignments.
- A read-only user with valid `user_warehouse_access` could therefore be denied a warehouse they were directly assigned to.

## Files Modified

- `erp/app/Http/Controllers/BranchContextController.php`
- `erp/app/Http/Controllers/WarehouseController.php`
- `erp/app/Http/Middleware/RequireTenantPermission.php`
- `erp/app/Services/PermissionService.php`
- `docs/erp-audit/FOUNDATION_STABILIZATION_REPORT.md`

## Branch Access Changes

- Branch switching supports tenant users and legacy unassigned-company administrators separately.
- Tenant branch switching validates tenant ownership, active status, location assignment, and switch permission.
- Clearing branch context is forbidden for users who are neither a tenant member nor a legacy administrator.
- Revoked branch assignment is reflected immediately by `LocationAccessService::canAccessBranch()`.
- Tenant branch lists, warehouse branch lists, and warehouse creation/edit selections exclude unauthorized branches for non-owner users.

## Warehouse Access Changes

- Warehouse index filtering now distinguishes an explicit `branch_id` filter from active session context.
- Clearing or explicitly filtering the branch context no longer retains a hidden active-branch warehouse filter.
- Tenant warehouse lists remain restricted by tenant ownership and direct warehouse assignment unless all-warehouse access is granted.
- Warehouse creation and edit branch lists are restricted to assigned branches for non-owner users.
- Warehouse permissions no longer require an unrelated branch-assignment gate before direct warehouse assignment is evaluated.
- Direct warehouse show/edit routes still combine permission checks with `LocationAccessService` read/manage checks.

## Shop-Scoped Permission Integration

- `RequireTenantPermission` now uses `allowsForBranch()` when an active branch context exists.
- A branch-specific allow is effective only in that branch and a branch-specific deny remains effective immediately.
- Branch permission checks now verify branch assignment or all-branch access before role fallback.
- Individual permission allows work without a role when the user is assigned to that branch.
- Existing role permissions remain compatible through the role fallback in `PermissionService`.
- Company Owner and owner-protected permissions retain existing owner-role protection.
- Platform Super Admin remains isolated through platform middleware and platform permission services.

## Routes Secured

The route audit covers the existing Company, Branch, Warehouse, User, Invitation, CRM, role, audit, report, and platform routes.

- Branch and warehouse direct-resource routes use `RequireLocationAccess` for tenant ownership and read/write scope.
- User branch and warehouse assignment routes use branch/warehouse location management permissions.
- Tenant-wide routes use `RequireTenantPermission`, now branch-context aware.
- CRM and report routes use tenant permission middleware and tenant/company/active-branch scoping.
- Customer, follow-up, document, credit, statement, category, and report resources are tenant/company scoped and cross-tenant direct IDs are rejected.
- Platform tenant/onboarding routes remain protected by platform permission middleware and are separate from tenant permissions.

## Tests

The following validation passed:

- Previously failing branch-context warehouse prefill test.
- Previously failing assigned-user warehouse read-only test.
- Focused authorization suite: 44 tests, 294 assertions.
- Complete PHPUnit suite: 103 tests, 655 assertions.
- PHP syntax checks across `app`, `routes`, `database`, `tests`, and `config`.
- Laravel route list compiled successfully: 121 routes.
- Blade view compilation succeeded.
- npm production build succeeded.
- The modified authorization files passed Pint formatting.

Pint `--test` for the whole project reported existing formatting differences in files outside this focused change, including many CRM, test, and migration files. It did not alter unrelated files.

## Remaining Security Gaps

- Shop-scoped assignment tables do not yet have dedicated Eloquent models or repository services; the current integration uses scoped database-table access in services/controllers.
- Branch and warehouse code uniqueness is still tenant scoped in request rules, but migration/schema-level uniqueness should be reviewed before live deployment.
- CRM customer detail checks enforce active branch only when the customer has a non-null branch ID; branch-null records remain tenant/company-wide.
- Some legacy unassigned-company routes remain intentionally retained for legacy `is_admin` users.
- The live database and pending migrations have not been applied or inspected against Supabase.

## Database Safety and Pending Migrations

- No Supabase migration was applied.
- No `migrate:fresh`, `db:wipe`, truncate, or drop operation was run.
- `.env` and database credentials were not modified.
- No commit or push was created.
- Existing migration files, including the shop-scoped permission migration, remain unapplied until explicit approval.
- Relevant pending migration files are:
  - `database/migrations/2026_12_25_000001_add_tenant_scoped_business_codes.php`
  - `database/migrations/2026_12_25_000002_add_warehouse_type.php`
  - `database/migrations/2026_12_25_000003_create_crm_module.php`
  - `database/migrations/2026_12_25_000004_create_shop_scoped_permission_assignments.php`
