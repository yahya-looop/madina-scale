# G-4 Finance & Accounting — Batch 02

## Delivered source changes

- Added financial period records with non-overlapping date ranges, close metadata and reopen metadata.
- Added posting-time closed-period enforcement for ordinary and controlled journal posting. Draft journals may exist in a closed date range, but cannot be posted until the period is reopened.
- Added close/reopen workflows. Close checks the posted general ledger is balanced; reopen requires a reason. Actions are permission-gated.
- Added ledger-derived Trial Balance, period Profit & Loss, cumulative Balance Sheet and cash/bank movement API.
- Added customer subledger balances for Accounts Receivable (1100) and Customer Advances (2100), based on posted journal lines with customer attribution.
- Added current open supplier invoice balances from the existing procurement invoice subledger. The UI explicitly labels these as current balances, not historical balances as of the selected report date.
- Added Finance → Financial Statements page with date filters, statement tables, customer/supplier subledger summaries and period management.
- All schema changes are additive. No operational or accounting history is deleted.

## New permission slugs

- `system.finance.periods.view`
- `system.finance.periods.manage`
- `system.finance.periods.close`
- `system.finance.periods.reopen`

Existing finance users must be granted the relevant new permissions through role management. The migration does not silently grant elevated close/reopen privileges.

## Acceptance commands

```powershell
php artisan migrate
php artisan db:seed --class=SystemAuthorizationSeeder
php -d memory_limit=-1 .\vendor\bin\pest tests/Feature/FinanceAccountingTest.php
php -d memory_limit=-1 .\vendor\bin\pest
npm run build
```

## Accounting qualifications / remaining acceptance

- Supplier AP is sourced from current `supplier_invoices.grand_total - paid_total`; it is not a historical date-effective supplier subledger. A true historical AP statement requires supplier invoice/payment/credit journal attribution and as-of allocation reconstruction.
- Balance Sheet equity is the posted equity-account ledger balance. Net current-period P&L is reported separately; automatic year-end closing of income/expense to retained earnings is not implemented in this batch.
- Cash movement currently reports net debit less credit movement for cash/bank accounts in the selected date range; it is not an indirect-method cash flow statement.
- Accountant approval is required for chart mapping and accounting policy before production use.
- Run migrations, focused tests, full suite, frontend build, permission review and representative data reconciliation in the target Windows/PostgreSQL environment before deployment.
