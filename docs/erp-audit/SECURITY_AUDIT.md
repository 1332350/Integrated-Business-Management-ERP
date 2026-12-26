# Security Audit

## Authentication

Implemented:

- Laravel login/logout/password reset
- Password lifecycle and lock policies
- Login attempts and login history
- Session tracking and revoke-all support
- Password strength and change requirements

Gaps:

- Password reset still has email-related functionality in the legacy notification architecture.
- Manual invitation flow is separate and does not dispatch mail.
- Full MFA/2FA is not implemented beyond a profile flag.

## Tenant isolation

Strong:

- `TenantContextService` selects only active tenant memberships.
- Tenant middleware sets `tenant` request attribute.
- Tenant-scoped route controllers resolve tenant relations.

Gaps:

- Legacy `/company` and `/erp.dashboard` routes preserve unassigned-company behavior.
- Legacy and tenant modes can coexist; tenant-scoped code must continue to prevent legacy fallback from leaking tenant data.

## Company isolation

Implemented for tenant company routes and CRM.

Gaps:

- Legacy company selection uses global `Company::first()` or global company queries in legacy mode.
- Company-level isolation should remain tenant-scoped for new tenant routes.

## Branch authorization

Implemented:

- `LocationAccessService` checks tenant membership and branch tenant/company ownership.
- User branch access tables and composite keys.
- Branch switching validates tenant, branch status and access.
- Revoked branch assignment is removed from the authorized branch list.

Known issues:

- Full-suite testing showed two branch/warehouse integration failures.
- The tenant permission middleware is not yet consistently branch-aware for every route.
- Some location and CRM tests remain sufficient, but full branch-level coverage is not complete across nonexistent modules.
- Cross-tenant direct URL access is generally filtered, but no automated tests cover every route.

## Warehouse authorization

Implemented:

- `user_warehouse_access`
- warehouse tenant/company/branch validation
- warehouse list filtering
- warehouse read/write middleware

Gaps:

- Full suite has one warehouse visibility/read-only failure.
- Warehouse selector options should be filtered by assigned branches consistently.

## Role and individual permissions

Implemented:

- Dynamic tenant role permissions
- User permission overrides
- Shop-scoped assignment tables and migration
- Protected owner and platform role separation

Gaps:

- Branch assignment migration is unapplied.
- Shop permission middleware integration is partial and unverified across all routes.
- `user_permission_overrides` is tenant/global; branch deny/allow is separate.

## Deny precedence

The global override service implements deny precedence for tenant overrides.

The shop assignment service has documented allow/deny behavior and tests, but only where `allowsForBranch` is called. It is not globally applied to every route.

## Invitation security

Implemented:

- SHA-256 token hash storage
- 64-character random token
- 24-hour expiry configuration
- one-time acceptance
- manual link UI
- tenant and role assignment validation
- role-free branch permissions
- no email dispatch for invitation creation

Gaps:

- Pending branch assignment migration is not applied.
- Existing notification class remains mail-capable, but is not dispatched by invitation workflow.

## Direct URL and exports

Current route middleware protects many routes, but direct URL coverage is incomplete across CRM and location resources.

No export implementation is connected to CRM reports, audit logs or business modules beyond basic UI placeholders.

## Audit logging

Strong append-only audit model exists with actor, target, tenant, old/new values and IP/user-agent in `AuditService`.

Sensitive redaction exists for passwords, secrets and token fields.

## Critical security gaps

1. Shop-scoped migration not applied.
2. Branch-aware middleware coverage incomplete.
3. Two existing location tests fail.
4. Legacy and tenant authorization modes coexist.
5. CRM and location route authorization is not uniformly verified.
6. Live Supabase constraints and migration state are unknown.
