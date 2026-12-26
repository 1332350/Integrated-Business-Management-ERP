# Shop-Scoped Authorization Audit

## Scope

The Laravel route inventory contains 121 registered routes. This audit distinguishes platform-scoped, tenant/company-scoped, branch-scoped, warehouse-scoped, user-record-scoped, and public/identity routes.

## Central authorization status

| Area | Existing mechanism | Branch requirement | Status |
|---|---|---|---|
| Platform administration | `platform.permission:*`, `PlatformPermissionService` | No | Secure and separate |
| Authentication and password routes | Guest middleware, throttling | No | Tenant not applicable |
| Tenant context selection | `auth`, tenant membership | No | Tenant scoped |
| Tenant dashboard | `tenant.context`, `tenant.permission:dashboard.view` | Company; active branch metadata | Branch-aware summary |
| Company profile | `tenant.permission:company.profile.*` | Tenant/company; no branch record | Tenant/company scoped |
| Branches | `location.access:branch,*` plus `LocationAccessService` | Yes | Fixed: shop-scoped permission and location access |
| Warehouses | `location.access:warehouse,*` plus `LocationAccessService` | Yes | Fixed: shop-scoped permission and location access |
| CRM | `tenant.permission:crm.*` | Yes for active branch | Fixed: route middleware uses `allowsForBranch`; CRM records filter by active branch |
| User management | `tenant.permission:users.*` | Tenant scope; branch assignments are user/location records | Tenant/user scoped |
| Role management | `tenant.permission:roles.*` | Tenant scope | Tenant scoped |
| Permission overrides | `tenant.permission:permission_overrides.*` | Tenant scope; new branch assignments are branch scoped | Updated |
| Audit logs | `tenant.permission:audit_logs.view` | Tenant scope | Tenant scoped |
| Customer/invitation acceptance | Token validation, membership and tenant status | Branch assignments are applied on acceptance | Secured |

## Route inventory by module

### Public and identity

- `/`, `/login`, `/forgot-password`, `/reset-password/{token}`, `/logout`, `/logout-all`
- Authorization: guest/auth middleware and throttling.
- Scope: public or authenticated identity operations.
- Status: not branch scoped.

### Platform

- `/platform/dashboard`
- `/platform/tenants*`
- Authorization: platform permission middleware only.
- Scope: platform.
- Status: tenant roles and branch permissions cannot grant platform access.

### Tenant workspace

- `/workspace`, `/workspace/company`, `/tenant-context`
- Authorization: tenant context and tenant permission middleware.
- Scope: tenant/company.
- Status: company profile is tenant/company scoped; dashboard location counts are branch-aware.

### Company, branches and warehouses

- `/company`, `/legacy/dashboard`, `/branches*`, `/warehouses*`, `/branch-context`
- Authorization: legacy gate for legacy-only routes; location/access middleware for tenant routes.
- Scope: branch or warehouse.
- Status: fixed. The middleware now evaluates both location access and `allowsForBranch`.
- Remaining: legacy unassigned-company routes are preserved only for legacy administrators.

### User management

- `/users*`
- Authorization: tenant permission middleware, membership scoping, role/override service checks.
- Scope: tenant/user-record; branch assignment operations are branch scoped.
- Status: secure. Direct target users are resolved only within the tenant.

### Role management

- `/roles*`
- Authorization: role permission middleware and `RoleService`.
- Scope: tenant.
- Status: tenant scoped; protected owner role operations remain protected.

### CRM

- `/crm*`
- Authorization: tenant permission middleware, tenant context, record tenant/company checks.
- Scope: branch for records and operations where an active branch exists.
- Status: fixed. CRM customer queries and direct customer actions reject mismatched active branches.
- Current implementation limitation: records with `branch_id = null` are company-wide CRM records and remain visible in any authorized branch.

### Audit

- `/audit-logs`
- Authorization: tenant permission middleware.
- Scope: tenant.
- Status: tenant scoped.

## Route and action matrix

| Module | Representative routes | Required permission | Scope |
|---|---|---|---|
| Platform | `platform.dashboard`, `platform.tenants.*` | Platform permissions | Platform |
| Company | `tenant.company.edit/save` | `company.profile.view/edit` | Tenant/company |
| Branches | `branches.index/create/show/update/delete/status` | `branches.view/create/edit/delete` | Branch |
| Warehouses | `warehouses.index/create/show/update/delete/status` | `warehouses.view/create/edit/delete` | Branch/warehouse |
| CRM dashboard | `crm.dashboard` | `crm.dashboard.view` | Branch |
| Customers | `crm.customers.*` | CRM customer permissions | Branch/customer |
| Categories/groups | `crm.categories.*`, `crm.groups.*` | CRM category/group permissions | Branch/company |
| Follow-ups | `crm.followups.*` | CRM follow-up permissions | Branch/customer |
| Credit | `crm.credit.*` | CRM credit permissions | Branch/customer |
| Statements | `crm.statements.*` | CRM statement permissions | Branch/customer |
| Reports | `crm.reports.index` | `crm.reports.view` | Branch/company |
| Users | `users.*` | Tenant users permissions | Tenant/user |
| Branch assignments | `users.branch-access.*` | `branches.manage_access` | Tenant/branch/user |
| Warehouse assignments | `users.warehouse-access.*` | `warehouses.manage_access` | Tenant/branch/warehouse/user |
| Branch permissions | `users.branch-permissions.update` | `permission_overrides.manage` | Tenant/branch/user |
| Roles | `roles.*` | Tenant role permissions | Tenant |
| Audit | `audit-logs.index` | `audit_logs.view` | Tenant |

## Implemented fixes

1. `RequireTenantPermission` now requires an active branch for explicitly branch-scoped tenant permissions.
2. `RequireLocationAccess` now evaluates branch/warehouse-specific permissions, not only global role or override grants.
3. `PermissionService` provides `allowsForBranch` and `effectiveCodesForBranch`.
4. Sidebar permissions are branch-aware when an active branch is set.
5. CRM queries are filtered by active branch when a customer has a `branch_id`.
6. Direct CRM customer access rejects cross-branch customers.
7. CRM customer creation normalizes `branch_id` to the active branch context.
8. Branch switching validates tenant, location assignment and `branches.switch`/owner authority.

## Remaining route considerations

- Legacy `/company`, `/legacy/dashboard`, `/erp.dashboard`, and legacy branch/warehouse routes remain for backward compatibility and legacy administrators.
- No sales, invoicing, POS, manufacturing or payroll controllers exist in this repository beyond the CRM and core organization modules.
- Modules mentioned in the request that have no routes/controllers were not invented.

## Database safety

No Supabase migration was applied. `.env` and credentials were not changed.
