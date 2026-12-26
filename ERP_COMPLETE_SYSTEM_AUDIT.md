# ERP Complete System Audit

Audit scope: `/workspaces/Integrated-Business-Management-ERP`
Laravel application: `/workspaces/Integrated-Business-Management-ERP/erp`
Audit date: 2026-12-24
Audit mode: Read-only static and local capability review

## 1. Executive Summary

The repository contains a substantial Laravel foundation for Platform Administration, tenant context, dynamic RBAC, invitations, password lifecycle, sessions, audit logging, company/branch/warehouse management, and tenant-aware location access. It is not a complete ERP system and is not ready for production.

The immediate reported incident is confirmed:

- `/` redirects guests to `login`.
- `/login` renders the login page.
- `/dashboard` is a legacy route protected by `auth` and `can:manage-erp-settings`.
- `manage-erp-settings` requires `is_admin === true` and no tenant membership.
- Root `/` redirects every authenticated user to `/dashboard`.
- A Platform Super Admin is created with `is_admin = false` and no tenant membership. It is therefore authorized for `/platform/dashboard`, but denied by `/dashboard`.
- A tenant user is normally `is_admin = false` and has tenant membership, so `/dashboard` also denies access.
- The exact 403 is therefore a route/redirect architecture mismatch: the system has moved from one legacy administrator dashboard to separate platform and tenant dashboards, but authenticated root redirect and `/dashboard` legacy routing were not updated consistently.

The recommended fix is to redirect `/` by effective account type and remove or deprecate `/dashboard` as a universal route:

1. If Platform Super Admin/any active platform role: redirect to `platform.dashboard`.
2. Else if an active tenant context is selected or one tenant is available: redirect to `tenant.dashboard`/tenant context.
3. Else if the legacy `is_admin` account exists: redirect to the intentionally retained legacy ERP dashboard, but migrate it to explicit tenant/platform semantics.
4. Guests redirect to `login`.

No database or source changes were made.

## 2. Project Architecture

The application follows a conventional Laravel MVC structure with Form Requests, services, middleware, models, Blade views, seeders, migrations, and console commands. Important architectural areas include:

- Tenant context is session-backed in `TenantContextService`.
- Tenant authorization is split across `TenantContextService`, `PermissionService`, and `RequireTenantPermission`.
- Platform authorization is isolated in `PlatformPermissionService` and platform middleware.
- Location access is isolated in `LocationAccessService` and `RequireLocationAccess`.
- Company, branch, and warehouse CRUD is implemented directly in controllers.
- Audit events are centralized in `AuditService`.
- Password lifecycle and session management are centralized in dedicated services.

Architecture strengths:

- Separation of tenant and platform permissions.
- Composite database constraints for tenant-aware roles and location access.
- Service-based authorization and provisioning.
- Audit hooks around sensitive operations.
- Middleware aliases and route grouping are mostly clear.

Architecture concerns:

- Legacy and modern dashboard models coexist.
- `is_admin` remains a parallel authorization mechanism instead of being retired.
- Tenant context resolution and route protection are partially duplicated.
- Some controllers query tenant data explicitly, while middleware also checks it, creating inconsistent enforcement patterns.
- There are no repository classes despite the Laravel service-oriented structure; this is not inherently incorrect but the service layer is mixed with direct database access.
- Platform, tenant, and legacy company models are not separated consistently.

## 3. Technology Stack

- Laravel: `^13.17`
- PHP requirement: `^8.3`
- Audit runtime: PHP `8.3.33`; the requested stack says PHP `8.4`, but no PHP 8.4 runtime was available for verification.
- Blade
- Bootstrap `5.3.9`
- Alpine.js `3.17.6`
- Tailwind CSS `4`
- Vite `8`
- PostgreSQL/Supabase configuration in `.env.example`
- PHPUnit `^12.5.12`
- Pint `^1.27`
- Laravel Tinker/Pail/Ping

The application uses Bootstrap as the primary UI library while also loading Tailwind CSS. This is a possible duplicate styling strategy, not necessarily a defect, but must be kept coherent. `@popperjs/core` and Supabase server packages are present; no active use was established from static inspection.

## 4. Authentication Audit

### Route behavior

| Access | `/` | `/login` | `/dashboard` |
|---|---|---|---|
| Guest | 302 to `login` | 200 login view | `auth` redirects to `login` |
| Platform Super Admin | 302 to `erp.dashboard`, then 403 | guest middleware redirects when authenticated | 403 because `is_admin=false` and no tenant membership |
| Tenant user | 302 to `erp.dashboard`, then 403 | guest middleware redirects when authenticated | 403 because `is_admin=false` |
| Legacy `is_admin=true` no membership | 302 to `erp.dashboard`, allowed | guest middleware redirects when authenticated | Allowed only for legacy Gate |

Evidence: `routes/web.php`, `AuthenticatedSessionController.php`, `AppServiceProvider.php`, `LoginRequest.php`.

### Authentication findings

- Login is implemented with normalized email, authentication, remember-me, rate limiting, lockout, and authorization after credentials.
- Logout and logout-all are implemented.
- Password reset uses Laravel's password broker and custom policy.
- Password lifecycle middleware forces password changes except on password-change/logout routes.
- Invitation acceptance uses hashed tokens and throttling.
- Account status, membership expiry, and account expiry are checked.
- Session tracking records hashes, IP, user agent, and tenant context.
- Revoked sessions are denied on the next request.
- `TrackUserSession` and `EnsurePasswordLifecycle` are appended to the web middleware group.
- Login uses a 5-attempt per email/IP limiter and a lockout service.

### Missing or weak areas

- `/` does not distinguish Platform, Tenant, or legacy admins.
- `/dashboard` is not a compatibility redirect and remains a legacy authorization boundary.
- Platform Super Admin and tenant login already redirect correctly after authentication; only root routing and direct legacy-route use are inconsistent.
- The root cause is not guest middleware or login rendering.
- No two-factor authentication implementation was found.
- Forced password change is membership-backed and works for tenant users; legacy/global users rely on security settings.
- Password reset may be exposed to any existing user account without an explicit status check.
- Session revocation does not appear to revoke Laravel session data itself, only match session hash on subsequent requests.

## 5. Platform Administration Audit

Platform roles exist for Super Admin, Support Admin, Billing Manager, and Auditor. Platform permissions are separate in the `platform` scope. Super Admin seeding grants all platform permissions.

The Super Admin command creates `is_admin=false`, attaches `platform-super-admin`, and creates no tenant membership. This is the intended separation model.

Account `cmanodya@proton.me` was not found in source seeders or static repository data. Its actual role assignment cannot be verified because no configured `.env` or live database was present. Static authorization logic proves that, if assigned the active `platform-super-admin` role and no tenant memberships, it should have platform access and be denied `/dashboard`.

Platform coverage includes:

- Platform dashboard.
- Tenant list/create/show/status.
- Company/branch/warehouse provisioning.
- Initial owner invitation.
- Platform permission middleware.
- Platform audit event hooks.

Missing platform features:

- No subscription table or code implementation was found.
- No platform security configuration UI.
- No platform user administration UI beyond tenant owner provisioning.
- No explicit platform audit log UI route.
- Tenant subscription architecture is absent.

## 6. Multi-Tenant Architecture Audit

The hierarchy is partially implemented:

- Platform: platform roles and platform permissions.
- Customer tenant: `Tenant` and active memberships.
- Company profile: `Company.tenant_id`.
- Head Office/branches: `Branch.branch_type`.
- Warehouses: `Warehouse.branch_id`.
- Company owner/users: owner role and tenant memberships.

Positive controls:

- Tenant context is stored in session and restricted to active memberships.
- Composite role and membership constraints bind roles/users to the tenant.
- Branch and warehouse services validate tenant ownership.
- Direct resource routes run ownership checks in `RequireLocationAccess`.
- Platform provisioning validates parent tenant/company relationships.

Architectural gaps:

- `Company.tenant_id` is nullable. Legacy unassigned companies and tenant companies share the table.
- `company_code`, `branch_code`, and `warehouse_code` are globally unique, preventing equal codes across tenants.
- Multiple companies per tenant are not first-class in the legacy dashboard.
- No explicit company ownership model identifies a company owner beyond tenant membership/roles.
- Branch and warehouse access are tenant + company/branch aware but have no direct owner relationship.
- The active tenant may omit a company; the tenant company routes require one and fail with `firstOrFail`.
- Legacy routes assume a single unassigned company and global data counts.
- Layout user context still checks `is_admin` and tenant routes separately.

Cross-tenant protection appears generally strong for implemented routes. Tests include explicit foreign tenant and super-admin legacy-route checks.

## 7. Database Audit

All migrations use conventional Laravel `id` primary keys except:

- `user_profiles.user_id` is a foreign key primary key.
- `tenant_user_profiles` uses composite `[tenant_id, user_id]`.
- `user_security_settings.user_id` is a foreign key primary key.
- Pivot tables use composite primary keys.

This is deliberate and compatible with PostgreSQL. No `id`-less conventional model was found.

Database strengths:

- Foreign keys and cascade/restrict behavior are extensive.
- Composite tenant constraints prevent cross-tenant role/location records.
- Unique constraints, indexes, and nullable fields are generally explicit.
- Migration order is coherent.

Migrations needing review:

- `companies.tenant_id` is nullable while tenant companies should likely be required for customer tenants.
- Company, branch, and warehouse code uniqueness is global rather than tenant/company scoped.
- `company_code` is unique at schema level despite tenant-aware provisioning.
- `branch_code` and `warehouse_code` are unique globally.
- Audit log target IDs are polymorphic numbers without a polymorphic foreign key, which is normal but can allow stale/orphaned target references.
- Session and audit records do not restrict tenant_id consistency beyond application logic.
- Password reset and Laravel cache/session/job tables are standard migrations.

Configured live database/schema verification was not performed: no `.env` file exists and no safe read-only database credentials were available. PHPUnit config is SQLite in memory, while `.env.example` declares PostgreSQL/Supabase. No migrations were run and no database records were accessed.

## 8. Module 01 Audit

### Implemented

- Company create/edit for legacy and tenant contexts.
- Branch CRUD.
- Warehouse CRUD.
- Search, status/type filters, pagination.
- Tenant-aware direct URL protection.
- Location-level access checks.
- Head Office branch type.
- Active branch context.
- Audit fields for branches and company updates.
- Empty states and table UI.

### Gaps

- No company CRUD in the tenant route; only a first company profile edit.
- No dedicated company list for tenants.
- Legacy dashboard is unscoped and only suitable for unassigned legacy data.
- Branch and warehouse code uniqueness is global.
- Warehouse delete lacks a dependency check; branch delete blocks warehouses.
- Company deletion is not implemented.
- No warehouse movement/transfer workflow.
- No branch opening/closure lifecycle workflow.
- No dedicated warehouse type hierarchy.
- No audit logging for branch/warehouse create, update, and delete was found.
- Direct route IDs are protected in middleware, and tests cover foreign resources.

Severity: Medium overall; cross-tenant isolation is mostly protected, but schema semantics and audit coverage are incomplete.

## 9. Module 02 Audit

Implemented:

- Tenant users and memberships.
- Dynamic tenant roles.
- Custom role create/edit/delete/duplicate/status.
- Role templates.
- Multiple role assignments.
- Individual Allow/Deny overrides.
- Branch and warehouse access.
- Invitations and acceptance.
- Password expiry/forced-change support.
- Manual lock and lockout fields.
- Session listing/revoke.
- Login history.
- Audit log UI.
- Role protection and owner-role protections.

Partial or missing:

- No two-factor enrollment UI/implementation.
- No profile photo upload handler audit was found.
- No company-level administrator role UI separate from tenant owner role.
- No invitation expiration customization UI.
- No complete session revocation verification from database session state.
- No bulk user operations.
- No account deactivation schedule UI.
- No delegated role-creation policy beyond owner-protected/permission checks.
- No user import/export.
- No password history prevention or breached-password checks.
- No security settings UI beyond change password/status/lock.

## 10. UI/UX Audit

Existing Blade coverage includes login, reset/change password, legacy and tenant dashboards, platform pages, company, branch, warehouse, role, user, session, invitation, override, access, and audit pages.

Positive:

- Consistent Bootstrap 5 layout and components.
- Responsive sidebar/offcanvas.
- Breadcrumbs and flash alerts.
- Validation error summaries.
- Loading states and confirmation dialogs.
- Empty table states.
- Paginator component.

Gaps:

- Browser testing was not performed.
- Vite build could not run because `node_modules` and dependencies are absent.
- Blade compilation could not run because Laravel vendor dependencies are absent.
- Mobile behavior needs actual browser validation.
- Sidebar labels and route behavior differ for platform/tenant/legacy.
- Footer is hard-coded to "Company & Branch Management", even on platform or user pages.
- Notifications are only flash status/error, not persistent notifications.
- The login says "administrator credentials" for tenant and platform users, potentially misleading.
- Several pages only expose actions based on permissions, but UI completeness depends on browser and real data testing.
- No observable loading skeleton, toast subsystem, or global 404/403 UX inspection.

Pages requiring browser testing: login, password flows, tenant switcher, platform dashboard, tenant dashboard, company, branch/warehouse CRUD, role matrix, user management, invitations, overrides, access pages, sessions, audit logs, and mobile navigation.

## 11. Security Audit

### Critical

- **SEC-001: Root redirect mismatch.** Authenticated Platform and tenant users can land on a route that returns 403. Severity Critical for availability, but not data exposure. Root cause in `routes/web.php`, `AppServiceProvider.php`, and `AuthenticatedSessionController.php`.

### High

- **SEC-002: Multi-authorization model.** `is_admin` and platform roles coexist. This can create inconsistent behavior, wrong redirects, and accidental privilege assumptions. Severity High.
- **SEC-003: Legacy unscoped dashboard queries.** `/dashboard` and legacy company/branch/warehouse paths use first/global Company/Branch/Warehouse queries unless middleware identifies an unassigned company. The platform super admin is blocked, and tenant routes are separate, but legacy mode may represent a cross-tenant risk if misconfigured. Severity High.

### Medium

- **SEC-004: Direct resource authorization relies on middleware.** Branch and warehouse show/edit/update/delete are protected in `RequireLocationAccess`, which is generally good. Severity Medium for defense-in-depth.
- **SEC-005: Tenant global code uniqueness.** Company/branch/warehouse codes may permit or reject valid cross-tenant operations inconsistently. Severity Medium.
- **SEC-006: Session revocation semantics.** Session rows are checked only by hash on each web request. Severity Medium.
- **SEC-007: Audit log tampering.** Audit writes are application-only; database-level append-only controls or tamper-evident mechanisms were not found. Severity Medium.
- **SEC-008: File upload security.** Company logos are stored publicly. No MIME validation, size validation, or image transformation audit was established. Severity Medium.

### Low

- **SEC-009: Trust proxy configuration.** Trusting all proxies plus forwarding headers can be risky outside a known proxy topology. Severity Medium/Low depending deployment.
- **SEC-010: Debug/error configuration.** `.env.example` enables debug locally, which is safe if not deployed; production configuration must enforce `APP_DEBUG=false`.
- **SEC-011: No CAPTCHA or progressive lockout UI.** Rate limiting exists. Severity Low.

No SQL injection patterns were found in direct code: dynamic database operations use parameter binding or Eloquent. CSRF protection is inherited from Laravel web middleware and forms include `@csrf`. Mass assignment is constrained by Fillable attributes and Form Request validation. No obvious authentication bypass or privilege escalation was found in static tenant/platform middleware.

## 12. Test Results

### Automated test results

- PHPUnit/Pest suite not executed: `/erp/vendor/autoload.php` and vendor binaries are absent.
- Pint not executed: `vendor/bin/pint` absent.
- Laravel route list not executed: `php artisan` blocked by missing vendor autoload.
- Vite build not executed: `node_modules` absent.
- Blade compilation not executed: Laravel dependencies absent.

### Static inspection results

- PHP syntax check passed for all inspected `app`, `routes`, `database`, and `tests` PHP files.
- 21 Feature test files and 1 Unit test file were discovered.
- Tests cover:
  - Platform Super Admin creation.
  - Platform tenant management.
  - Tenant provisioning.
  - RBAC and role management.
  - Company/branch management.
  - Location access.
  - Invitations.
  - Sessions.
  - Security fixes.
  - Tenant audit logs.
- Test database is SQLite in-memory according to `phpunit.xml`.
- These tests would not verify PostgreSQL/Supabase-specific constraints.

### Not performed

- Browser testing.
- Supabase database verification.
- Live account verification for `cmanodya@proton.me`.
- Live login/403 reproduction.
- Migration execution.
- Data reads or writes against Supabase.

## 13. Known Bugs

| ID | Bug | Evidence | Severity |
|---|---|---|---|
| BUG-001 | Authenticated users redirected to `/dashboard` can receive 403 | `/` and `/dashboard` route definitions | Critical |
| BUG-002 | Platform Super Admin cannot open `/dashboard` | Gate and account command set `is_admin=false` | Critical |
| BUG-003 | Tenant users cannot open `/dashboard` | Gate requires no tenant membership | Critical |
| BUG-004 | Footer incorrectly says Company & Branch Management on every page | `layouts/app.blade.php` | Low |
| BUG-005 | Login copy says administrator even for tenant/platform accounts | `auth/login.blade.php` | Low |
| BUG-006 | Legacy and modern account routing coexist | `is_admin` plus platform/tenant routes | High |

## 14. Missing Features

- ERP modules 03-30 are absent or have no implementation evidence.
- Platform subscriptions are absent.
- Platform audit UI is absent.
- Platform user management UI is incomplete.
- File upload validation is incomplete.
- 2FA is absent.
- Full tenant/company owner model is incomplete.
- Tenant-scoped code uniqueness is absent.
- Branch/warehouse delete audit logging is absent.
- Persistent notifications/workflow engine are absent.
- Integration framework is absent.
- Reports/BI module is absent.
- Global approvals are absent.
- Tests cannot execute in the current checkout because dependencies are absent.

## 15. Technical Debt

- Parallel legacy and modern authorization architectures.
- Global `is_admin` alongside platform roles.
- Legacy dashboard and unassigned-company assumptions.
- Global unique codes.
- Direct model queries in controllers and dashboard views.
- Mixed framework styling libraries.
- Hard-coded UI labels.
- No service coverage for modules beyond identity, users, and locations.
- Lack of executable validation in this checkout due missing `vendor` and `node_modules`.
- DatabaseSeeder creates only a generic test user.
- No API layer or API authentication inspection.

## 16. ERP Module Readiness Matrix

| Module | Classification | Evidence |
|---|---|---|
| 01 Company, Branch & Warehouse Management | Partially Implemented | CRUD, location access, tenant separation |
| 02 User Management, Roles & Permissions | Partially Implemented | RBAC, invitations, sessions, overrides |
| 03 System Configuration | Not Started | No configuration module |
| 04 Customer Management (CRM) | Not Started | No customer entities/routes/UI |
| 05 Quotation Management | Not Started | None |
| 06 Sales Order Management | Not Started | None |
| 07 Tax Invoice & Billing | Not Started | None |
| 08 Point of Sale | Not Started | None |
| 09 Inventory & Stock Management | Not Started | None |
| 10 Warehouse Operations | Not Started | None |
| 11 Purchase Management | Not Started | None |
| 12 Supplier Management | Not Started | None |
| 13 Finance Management | Not Started | None |
| 14 Accounts Receivable & Payable | Not Started | None |
| 15 General Ledger & Accounting | Not Started | None |
| 16 Tax Management | Partially Implemented | Tax fields exist on Company only |
| 17 Budget & Cost Management | Not Started | None |
| 18 Employee Management | Not Started | None |
| 19 Attendance & Leave Management | Not Started | None |
| 20 Payroll Management | Not Started | None |
| 21 Recruitment & Performance | Not Started | None |
| 22 Expense Management | Not Started | None |
| 23 Fixed Asset Management | Not Started | None |
| 24 Vehicle & Fleet Management | Not Started | None |
| 25 Machinery & Maintenance Management | Not Started | None |
| 26 Project & Job Management | Not Started | None |
| 27 Manufacturing & Production | Not Started | None |
| 28 Reports & Business Intelligence | Not Started | No reporting module |
| 29 Approval & Workflow Management | Not Started | None |
| 30 Notifications, Integrations & Automation | Not Started | Flash notifications only |

## 17. Critical Issues and Root Causes

### CRI-001 - Incorrect authenticated root redirect

- **Finding ID:** CRI-001
- **Description:** `/` redirects every authenticated account to `erp.dashboard`, not account-specific dashboards.
- **Severity:** Critical
- **Affected files:** `routes/web.php`, `AuthenticatedSessionController.php`
- **Evidence:** Authenticated login is platform/tenant-aware, but root route is not.
- **Business impact:** Platform Super Admin and tenant users encounter an unauthorized 403 at direct root or login fallback.
- **Recommended solution:** Add a central post-login redirect service based on platform role, tenant membership/context, and legacy mode.
- **Priority:** P0

### CRI-002 - Legacy dashboard Gate conflict

- **Finding ID:** CRI-002
- **Description:** `/dashboard` requires `is_admin=true` and no tenant membership.
- **Severity:** Critical
- **Affected files:** `routes/web.php`, `AppServiceProvider.php`, `MakeAdmin.php`, `CreatePlatformSuperAdmin.php`
- **Evidence:** Super Admin intentionally sets `is_admin=false`; tenant users are not legacy admins.
- **Business impact:** Both primary account types receive 403.
- **Recommended solution:** Remove `/dashboard` from primary routing or replace it with redirects and/or a tenant-scoped dashboard. Preserve only explicit legacy compatibility.
- **Priority:** P0

### CRI-003 - Tenant master data code uniqueness

- **Finding ID:** CRI-003
- **Description:** Company, branch, and warehouse codes are globally unique.
- **Severity:** High
- **Affected files:** migrations `000002`, `000003`, `000004`
- **Evidence:** `$table->unique(...)` on code columns.
- **Business impact:** Prevents independent tenants from using common codes and may require globally coordinated naming.
- **Recommended solution:** Define uniqueness per tenant/company/branch and update validation rules.
- **Priority:** P1

### CRI-004 - Legacy and tenant company coexistence

- **Finding ID:** CRI-004
- **Description:** `companies.tenant_id` is nullable and legacy routes use the first/global company.
- **Severity:** High
- **Affected files:** company migration/model/controller/provider
- **Evidence:** Legacy `Company::query()->first()` and tenant `tenant_id` scoping.
- **Business impact:** Risk of wrong company data if legacy and tenant data coexist.
- **Recommended solution:** Explicitly separate legacy migration mode or require tenant_id for all customer tenant records and deprecate legacy records.
- **Priority:** P1

## 18. Recommended Fixes

P0:

1. Replace root `/` logic with account-aware dashboard routing.
2. Change direct legacy `/dashboard` behavior to redirect rather than require the legacy Gate.
3. Ensure Platform Super Admin, tenant owner, tenant admin, and tenant standard user each receive a valid destination.
4. Verify the account record for `cmanodya@proton.me` by safe read-only database inspection before production login troubleshooting.

P1:

5. Migrate code unique constraints to tenant-scoped uniqueness.
6. Retire `is_admin` from new authorization decisions and migrate legacy accounts explicitly.
7. Add tenant_id enforcement for tenant company records.
8. Audit and test branch/warehouse create/update/delete logs.
9. Add logo MIME/size validation and public storage protections.
10. Add 2FA for platform and privileged tenant accounts.
11. Add database append-only/tamper-evident audit controls.
12. Replace hard-coded UI labels and improve login copy.

P2:

13. Add persistent notification architecture.
14. Add approvals/workflows.
15. Add ERP modules progressively.
16. Define API version and API authentication if integration is planned.

## 19. Prioritized Development Roadmap

1. **Stabilize authentication and routing** (P0)
2. **Install dependencies and run the test suite** (P0)
3. **Verify PostgreSQL/Supabase schema safely** (P1)
4. **Finalize tenant/company constraints** (P1)
5. **Complete Module 01 and Module 02 tests** (P1)
6. **Complete security hardening** (P1)
7. **Add browser testing and CI build gates** (P1)
8. **Implement system configuration and tax** (P2)
9. **Implement procurement, inventory, sales, and finance in dependency order** (P2-P3)
10. **Implement reporting, approvals, notifications, integrations, HR, assets, fleet, maintenance, projects, and manufacturing** (P3)
11. **Production readiness certification** (P4)

## 20. Final Production Readiness Assessment

**Production readiness: Not Ready**

Key blockers:

- Authentication redirect mismatch can prevent normal account access.
- Super-admin account separation is implemented but root routing is not.
- Live database schema and account assignment are unverified.
- Dependencies are absent, so tests, route inspection, Blade compilation, Pint, and Vite build could not execute.
- No Supabase verification was performed.
- Only Modules 01 and 02 have substantial implementation evidence.
- Core ERP transactions, accounting, inventory, HR, payroll, CRM, sales, purchasing, reporting, workflows, notifications, and integrations are absent.
- Browser testing has not been performed.

### Numerical completion estimate

Evidence-supported estimate: **approximately 8-12% complete, midpoint 10%**.

Calculation:

- Two modules (01 and 02) have substantial partial implementations, estimated at about 50% each: 1 equivalent complete module.
- Platform/tenant identity foundations provide a small cross-module baseline.
- The remaining 28 module areas are Not Started or lack implementation evidence.
- Across 30 ERP modules, this gives approximately `(1/30) + limited foundation credit = 8-12%`, with 10% used as a transparent midpoint.
- This is an implementation-readiness estimate, not a percentage of source lines or a defect-free security score.

The estimate should be recalculated after dependencies are restored, tests run, PostgreSQL schema verified, browser tests completed, and new ERP modules implemented.
