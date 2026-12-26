# Quotation to Sales Order Conversion Contract

## Purpose

Module 05 prepares accepted quotations for a future Sales Order module. Module 06 must consume the conversion history and snapshot rather than reconstructing mutable quotation data.

## Eligibility

Only quotations in `accepted` status may be prepared for conversion.

A conversion must verify:

- Active tenant membership.
- Tenant and company ownership.
- Branch access under the existing `LocationAccessService` policy.
- The customer is still owned by the tenant/company and visible in the active branch context.
- The quotation has no existing duplicate `prepared`/active Sales Order conversion.

## Required Snapshot Transfer

Module 06 must transfer:

- Original quotation ID and quotation number.
- Customer ID and the customer snapshot.
- Branch ID and branch snapshot.
- Currency and exchange rate.
- Issued subtotal, issued tax total and issued grand total.
- Original reference number and subject.
- Every item in display order.
- Item code, description, unit and quantity.
- Unit price, line discount, tax snapshot and tax amount.
- Line subtotal and line total.
- Document discount and document settings snapshot.
- Financial precision and rounding result.

## Duplicate Prevention

`quotation_conversion_histories` has one active conversion record per quotation and target module in the pending migration.

Module 06 must use the existing record and must not create another Sales Order for the same accepted quotation unless a separate partial/multiple conversion policy is explicitly implemented.

## Transaction Boundaries

Module 06 should execute Sales Order creation and conversion-history update in one database transaction.

The transaction must:

- Lock the quotation and conversion history.
- Verify the quotation is still accepted.
- Verify the target customer and branch.
- Create the Sales Order and sales lines.
- Update `quotation_conversion_histories.target_id` and `status`.
- Record audit events.

Failure to create the Sales Order must roll back all Sales Order and history changes.

## Conversion History

`quotation_conversion_histories` preserves:

- Tenant and company.
- Source quotation.
- Target module.
- Target ID.
- Converter.
- Status.
- Snapshot JSON.

Module 06 must not change the source quotation values after conversion.
