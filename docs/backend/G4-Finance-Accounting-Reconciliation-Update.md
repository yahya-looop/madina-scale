# G-4 Finance & Accounting — Reconciliation Update

## Changes in this update

- Balance Sheet equity now includes cumulative unclosed earnings as of the report end date. This is a report-only retained-earnings bridge; it does not create or alter ledger journals. The response exposes `unclosed_earnings` and a `balanced` check.
- Supplier payables are reconstructed as of the selected report date from posted supplier invoices, supplier payments dated on or before that date, and posted supplier returns dated on or before that date. Location visibility continues to follow the purchase-order location.
- The Finance page labels the supplier figure as historical/as-of-date and clarifies the Financial Period column as `Last closed by` because reopen preserves the previous close audit metadata.
- Added a regression test for Balance Sheet reconciliation where current earnings have not yet been transferred through a formal year-end closing journal.

## Important accounting boundary

This does not implement an automated year-end closing journal. Until a controlled year-end close is introduced, the Balance Sheet presents cumulative unclosed P&L as a separate equity bridge. The bridge is transparent and does not mutate the General Ledger.

The Cash Movement card remains a net cash/bank movement measure, not a full classified Cash Flow Statement. Chart-of-account mapping and accounting policy still require approval by the business's accountant before production posting.

## Verification

- PHP syntax checks passed for the changed controller and feature test in the build environment.
- The full Pest suite and database-backed feature test could not be executed in this environment because the project archive does not include a running PostgreSQL test service. Run the project's documented PostgreSQL test suite on the local Windows development environment before merging.
