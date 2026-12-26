# Invoice to Payment Contract

## Invoice Lifecycle

Invoices move through controlled states: draft, pending approval, approved, issued, partially paid, paid, overdue, partially credited, credited, and cancelled.

Only draft or approved invoices may be issued. Issued invoices are immutable; corrections use credit or debit adjustments.

## Sales Order Conversion

Only confirmed Sales Orders may be converted. Conversion locks the Sales Order and each selected Sales Order line.

Already invoiced quantity is checked and updated transactionally.

## Partial Invoice Allocation

Each allocated invoice line stores the Sales Order item reference and invoice quantity.

`remaining quantity = ordered quantity - invoiced quantity`.

Over-allocation is rejected. Concurrent allocation is protected by row locks.

## Payment Allocation

A payment may allocate to one or multiple invoices.

An allocation cannot exceed the invoice outstanding balance.

Unallocated payment amount becomes a customer advance record.

Multiple payments may allocate to one invoice.

## Payment Reversal

A reversed payment remains in audit history but no longer reduces invoice paid amounts.

Invoice statuses must be recalculated after reversal.

## Outstanding Balance

`outstanding = issued grand total - valid posted payment allocations - approved credit adjustments`.

Debit adjustments increase the outstanding balance.

## Credit and Debit Adjustments

Credit notes reduce permitted invoice balance.

Debit notes increase invoice balance within an approved adjustment workflow.

Both require a reason and are audited.

## Transaction Boundaries

Payment and reversal operations use database transactions and row locks.

Invoice conversion and payment allocation must roll back on validation or database failure.

## Tenant and Branch Security

Every invoice and payment operation requires active tenant membership, tenant/company ownership and branch visibility.
