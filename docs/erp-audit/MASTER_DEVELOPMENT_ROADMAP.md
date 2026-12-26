# Master Development Roadmap

## Immediate next module

**Module 01/02 location foundation stabilization** should be completed before new business modules.

Why:

- Branch and warehouse access must be reliable.
- Two existing location tests fail.
- Branch permission migration is not applied.
- Current branch and tenant middleware behavior has compatibility gaps.

## Priority sequence

### Phase 1 – Stabilize foundation

1. Resolve both failing branch/warehouse tests.
2. Apply shop-scoped migration only after explicit approval.
3. Verify live Supabase migration state read-only.
4. Complete branch-aware middleware integration for existing routes.
5. Replace legacy company fallback for new tenant routes or explicitly isolate legacy mode.
6. Add direct URL and cross-tenant/cross-company tests.

### Phase 2 – Complete organization modules

1. Add stronger composite tenant/company/branch constraints.
2. Complete warehouse operations.
3. Complete stock movement foundation.
4. Add document numbering and document download authorization.

### Phase 3 – CRM and sales foundation

1. Finish CRM branch constraints and exports.
2. Implement quotations.
3. Implement sales orders.
4. Implement tax invoices and credit/debit notes.
5. Implement POS.

### Phase 4 – Procurement and inventory

1. Supplier master.
2. Purchase requisitions and purchase orders.
3. Goods receipt notes.
4. Inventory transactions.
5. Stock transfers and counts.

### Phase 5 – Finance

1. Chart of accounts.
2. Journals and general ledger.
3. Accounts receivable.
4. Accounts payable.
5. Payments and bank/cash management.
6. Tax engine.

### Phase 6 – HR and operations

1. Employee master.
2. Attendance and leave.
3. Payroll.
4. Expenses and fixed assets.
5. Recruitment/performance.
6. Fleet, maintenance and project/manufacturing modules where required.

### Phase 7 – Automation and reporting

1. Approval workflow engine.
2. Notification persistence.
3. PDF/Excel/CSV exports.
4. Report engine.
5. Integrations and API framework.
6. Subscription/billing and backup/recovery if platform requirements demand it.

## Required dependencies

Before sales:

1. stable branch/warehouse permissions
2. CRM customer master
3. inventory master
4. tax configuration
5. invoice/AR and ledger foundations

Before procurement:

1. supplier master
2. purchasing permissions
3. warehouse and inventory foundation
4. AP/GL foundations

Before payroll:

1. employee master
2. attendance/leave
3. finance/GL

Before reports:

1. transaction ownership for sales, inventory and finance
2. consistent branch/company scope
3. export authorization
