# POS to Inventory and Invoice Contract

## POS Invoice Boundary

POS checkout creates normal ERP invoices and customer payments through `InvoiceService` and `CustomerPayment` services.

POS transactions must not create a second invoice or payment implementation.

## Inventory Boundary

Module 08 does not implement inventory.

POS item records do not deduct stock, reserve stock or create warehouse movements.

Barcode and item-code fields are lightweight references only.

Future inventory integration may add:

- Product/master lookup.
- Stock availability checks.
- Warehouse assignment.
- Stock reservation.
- Fulfillment and warehouse movement.

Those behaviors must be explicitly implemented in later modules.

## Checkout Transaction

POS checkout should execute in one database transaction:

- Lock the POS terminal/session.
- Validate branch and cashier authorization.
- Recalculate item totals and tax snapshots.
- Create or reuse the customer (including explicit walk-in handling).
- Create and issue the invoice.
- Create and allocate the payment.
- Create the POS sale record.
- Record audit events.

Failure rolls back invoice, payment and POS sale creation.

## Duplicate Checkout

If `checkout_key` is supplied, POS sales are unique by tenant, company and key.

Repeating a checkout key returns or preserves the original POS sale record instead of creating duplicates.

## Returns

POS cancellation may prepare a credit adjustment against the linked invoice.

Inventory-dependent returns require a future Inventory/Returns module and must not claim current stock reversal.

## Payment Details

The POS sale stores a payment breakdown snapshot.

The authoritative payment amount and allocation remain in Module 07 customer payment records.
