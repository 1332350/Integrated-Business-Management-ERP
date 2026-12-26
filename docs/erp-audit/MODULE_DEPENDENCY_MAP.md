# Module Dependency Map

## Implemented foundations

```text
Platform Tenant
  -> Tenant
  -> Company
  -> Branch
  -> Warehouse
  -> Tenant Membership
  -> Roles / Permissions
  -> Location Access
  -> Audit Log
```

## CRM dependency state

```text
CRM Customer
  -> CRM contact/address/follow-up/document/credit
  -> existing CRM reporting

CRM statement
  -> Invoice module [missing]
  -> Payment module [missing]
  -> Credit/Debit Note modules [missing]
  -> General Ledger [missing]
```

## Core missing sales chain

```text
CRM
  -> Quotations [missing]
  -> Sales Orders [missing]
  -> Tax Invoices [missing]
  -> Accounts Receivable [missing]
  -> Payments / Finance [missing]
  -> General Ledger [missing]

POS [missing]
  -> Customers [partial existing]
  -> Inventory [missing]
  -> Tax [missing]
  -> AR / payments [missing]
  -> GL [missing]
```

## Procurement chain

```text
Suppliers [missing]
  -> Purchase Orders [missing]
  -> Goods Receipts [missing]
  -> Inventory [missing]
  -> Accounts Payable [missing]
  -> General Ledger [missing]
```

## HR chain

```text
Employees [missing]
  -> Attendance [missing]
  -> Leave [missing]
  -> Payroll [missing]
  -> Finance / GL [missing]
```

## Operations chain

```text
Approval Workflow [missing]
  -> Purchase
  -> Sales
  -> Credit
  -> Payroll
  -> Expenses
  -> Journal posting

Reports [partial]
  -> CRM [partial]
  -> Sales [missing]
  -> Inventory [missing]
  -> Finance [missing]
  -> HR [missing]
```

## Incorrect or incomplete dependencies

- CRM credit is implemented as a local review table but not connected to a real AR/credit exposure calculation.
- Statements are not financial statements because invoice/payment/ledger modules do not exist.
- CRM documents are local storage metadata only; no documented download route was found.
- Permission catalogue names future modules, but no related implementation exists.
- Warehouse access exists before inventory or warehouse operations.
