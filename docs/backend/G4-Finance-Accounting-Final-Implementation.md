# G-4 Finance & Accounting — Final Implementation Update

## Implemented in this update

- Explicit `regular` versus `fiscal_year` period type. A year-end close is rejected unless the period is explicitly marked as a fiscal year and is already closed.
- Additive retained-earnings account (`3100`) and a location-specific year-end closing workflow. It calculates posted income and expenses for the selected fiscal period, creates a balanced posted journal, transfers the net result to retained earnings, and records the closing audit row. A second close for the same period/location is rejected.
- Classified cash-flow presentation based on the cash-flow activity assigned to counterpart accounts: operating, investing, financing and unclassified. The report includes opening cash, closing cash, net movement and a reconciliation check against ledger cash balances.
- Cash-flow classification is maintained on chart-of-account records. System account structure remains protected; its cash-flow classification can be maintained by users with chart-of-account management permission.
- Bank reconciliation sessions by cash/bank account and location, with statement opening/closing balances, statement lines, exact candidate matching against posted ledger lines (account, location, date and signed amount), unique ledger-line matching, and completion validation.
- Separate permissions for year-end closing and bank reconciliation view/manage/complete actions.
- Finance Statements UI additions for cash-flow statement, fiscal-year selection, year-end close, and bank reconciliation entry/matching.
- Supplier historical payable reconstruction now excludes supplier invoices/payments/returns whose accounting journals are not posted.

## Accounting and operational boundaries

- Bank statement rows are currently entered manually in the reconciliation UI; automated bank API feeds and CSV/XLSX import are not included.
- Cash-flow categories depend on chart-of-account mappings. Unmapped cash counterpart activity is shown separately as `unclassified`; the system does not silently guess an investing/financing classification.
- The year-end close is performed per location after the fiscal period is closed. Every active location with activity must be closed separately. The configured fiscal-year dates must match the organisation's approved accounting calendar.
- Supplier payables are reconstructed from invoice/payment/return source records and their posted journals. Supplier advances/credit balances are not yet presented as a separate aged supplier-credit report.
- Production chart-of-account mapping, tax treatment, and year-end policy still require review and approval by the organisation's accountant. This is an operational ERP implementation, not a substitute for statutory/accountant sign-off.

## Verification status

- PHP syntax validation passed for changed PHP files.
- Vue SFC parse, script compilation and template compilation passed.
- Full Pest tests could not be run in this build container because the supplied archive has no `vendor/` directory.
- Vite production build could not be completed in this container: the packaged Vite executable is not executable directly, and Rolldown's platform-native binding is missing. Run the documented Windows build and full PostgreSQL-backed Pest suite before merging/deploying.

## Windows acceptance commands

```powershell
php artisan migrate
php artisan db:seed --class=SystemAuthorizationSeeder
php -d memory_limit=-1 .\vendor\bin\pest tests/Feature/FinanceAccountingTest.php
php -d memory_limit=-1 .\vendor\bin\pest
npm run build
```

Review the new `system.finance.year_end.*` and `system.finance.bank_reconciliation.*` permissions in Role Management and assign them only to authorised finance roles.
