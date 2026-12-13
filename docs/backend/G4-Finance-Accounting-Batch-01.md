# G-4 Finance & Accounting — Batch 01

## Scope delivered

This batch adds the first automated sales-revenue and courier-COD accounting handoff.

### Revenue recognition policy

- Sales revenue is recognized only after every non-cancelled shipment for an order is delivered.
- The order must have completed fulfillment records for all ordered quantities.
- Recognition is idempotent per sales order.
- Existing fulfillment-time COGS posting remains unchanged.
- The journal debits:
  - Customer Advances (2100) for verified/allocated customer receipts net of verified gateway refunds.
  - Courier COD Clearing (1040) for delivered shipment COD amounts.
  - Accounts Receivable (1100) for any remaining unpaid balance.
- The journal credits Sales Revenue (4000) and Sales Tax Payable (2200).
- Revenue includes the delivery charge in this batch because the current chart of accounts does not define a separate delivery-income account.

Revenue recognition is invoked after delivered courier webhooks, manual delivery status changes, and Steadfast tracking refreshes (including scheduled refreshes). Replays are safe.

### Courier COD payout posting

- The finance user selects the receiving cash/bank account.
- A payout is posted only when every statement row is matched, positive COD rows belong to delivered shipments with recognized revenue, and actual received amount exactly equals the statement net payable.
- Short-paid and overpaid reconciliations are retained for review but do not post journals.
- A payout spanning multiple locations creates one balanced journal per location. The settlement keeps a primary journal reference and location-scoped journal links.
- Journal mapping:
  - Debit selected cash/bank account for net payout.
  - Debit Operating Expenses (6000) for courier delivery and return charges.
  - Debit Bank & Payment Charges (6100) for COD fees.
  - Credit Other Operating Income (4100) for positive courier adjustments; negative adjustments debit Operating Expenses (6000).
  - Credit Courier COD Clearing (1040) for gross COD collected.

## Migrations

- `2026_12_14_000001_create_sales_order_revenue_recognitions_table`
- `2026_12_14_000002_add_accounting_posting_to_courier_cod_settlements`
- `2026_12_14_000003_create_courier_cod_settlement_journals_table`

All migrations are additive. No existing operational data is deleted.

## Validation commands

Run from the Laravel project root:

```powershell
php artisan migrate
php -d memory_limit=1G .\vendor\bin\pest tests/Feature/SalesRevenueRecognitionTest.php tests/Feature/ShippingDeliveryDashboardTest.php
php -d memory_limit=1G .\vendor\bin\pest
npm run build
```

## Acceptance still required

- Run the migrations and automated tests on the current local database.
- Verify one delivered COD order and one SSLCommerz-prepaid order in a controlled test environment.
- Verify one exact Steadfast COD payout and one short/overpaid payout.
- Confirm the account mapping with the company's accountant before production posting.
- Real SSLCommerz Sandbox and Steadfast provider acceptance remain separate external-provider gates.
