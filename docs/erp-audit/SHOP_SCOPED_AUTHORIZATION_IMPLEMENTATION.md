# Shop-Scoped Authorization Implementation

## Summary

The ERP now has a centralized branch-aware permission evaluation path using `PermissionService::allowsForBranch`, with membership, branch assignment, tenant/company ownership and explicit branch deny precedence.

## Effective permission model

1. Verify active tenant membership.
2. Verify tenant status and active tenant context.
3. Verify the branch belongs to the tenant and active company.
4. Verify user location access to the branch.
5. Check protected ownership permissions separately.
6. Check branch assignment:
   - explicit deny => deny
   - explicit allow => allow
   - otherwise preserve existing role/individual global override behavior
7. Protected owner permissions remain owner-only.

## Compatibility

- Existing role permissions continue to work for users assigned to branches.
- Users with no role can use explicit shop assignments.
- Deny assignments take precedence over role and allow assignments.
- Protected Company Owner permissions are not grantable by individual assignments.
- Platform roles remain outside tenant permission evaluation.

## Middleware and services

- `RequireTenantPermission`
  - Requires an active branch for CRM, branch and warehouse modules.
  - Calls `allowsForBranch` instead of global-only permission evaluation.
- `RequireLocationAccess`
  - Enforces location access and branch-specific view/create/edit/delete permissions.
- `LocationAccessService`
  - Validates tenant/company/branch/warehouse relationships.
- `PermissionService`
  - Adds `allowsForBranch` and `effectiveCodesForBranch`.
- `BranchContextController`
  - Rejects switches to unassigned branches and revocation immediately invalidates location context.

## Routes fixed

- All `/crm*` tenant routes
- `/branches*`
- `/warehouses*`
- `/branch-context`
- Sidebar-effective permission filtering

## CRM integration

- Active branch is added to customer creation.
- Customer index is filtered to active branch or company-wide records.
- Direct customer detail/update/archive access rejects mismatched branch IDs.

## Tests

Focused tests cover:

- Same permission granted in one branch and denied in another.
- Branch context switching restrictions.
- Revocation of branch access.
- Role-free invitation permission application.
- Cross-tenant and cross-company location rejection.

## Performance

The current implementation performs direct indexed database checks. There is no stale application permission cache. Permission changes are visible immediately.

For larger permission matrices, an indexed permission assignment table and batched effective-permission loading can replace repeated per-route/per-record checks.

## Remaining security risks

- Legacy `/company`, `/legacy/dashboard` and legacy branch/warehouse routes remain for backward compatibility.
- Modules not implemented in this repository cannot be added to a route audit or authorization matrix.
- Existing `branch_id = null` CRM records are treated as company-wide records.
- Supabase migration `2026_12_25_000004_create_shop_scoped_permission_assignments.php` has not been applied.
