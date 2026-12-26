# Sales Order to Invoice Conversion Contract

## Purpose

This document defines the interface reserved for Module 07 – Tax Invoice & Billing. No invoice or receivable records are created by Module 06.

## Eligible Sales Orders

Only Sales Orders in `confirmed` status are eligible for invoice preparation unless a later explicit partial-invoice policy requires another status.

An eligible order must:

- Belong to the active tenant and company.
- Be visible in the active branch context.
- Have a visible active customer.
- Contain issued item and tax snapshots.
- Preserve currency and exchange rate.
- Have no cancelled or closed blocking status.

## Item Transfer

Module 07 must transfer issued item snapshots:

- Item code and optional product reference.
- Description and unit.
- Ordered quantity.
- Unit price.
- Discount type/value/amount.
- Tax code reference.
- Tax rate and calculation method snapshots.
- Tax amount.
- Line subtotal and line total.

Historical tax values must come from the Sales Order, never today's tax configuration.

## Currency and Precision

Module 07 must transfer:

- Sales Order currency.
- Exchange rate.
- Issued subtotal, tax total and grand total.
- Financial decimal precision used by the Sales Order.

No browser-calculated total is authoritative.

## Partial Invoicing

Partial invoicing is not implemented. Future implementation requires an explicit quantity-allocation table or line-allocation model with:

- Original Sales Order line ID.
- Allocated quantity.
- Already invoiced quantity.
- Remaining quantity.
- Invoice reference.

No multiple or partial allocation may bypass duplicate prevention.

## Duplicate Invoice Prevention

The future invoice module must lock the Sales Order and check existing invoice allocations before creating an invoice.

The Sales Order number and source line IDs must remain in the invoice snapshot.

## Transaction Boundaries

Invoice creation must occur in one database transaction:

- Lock the Sales Order.
- Revalidate tenant/company/branch/customer.
- Validate remaining invoice quantity.
- Create invoice header and lines.
- Update allocation history.
- Record audit events.

Rollback must remove any invoice, allocation or status changes.
