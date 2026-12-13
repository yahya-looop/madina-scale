<?php

namespace App\Services;

use App\Models\FinancialAccount;
use App\Models\SalesOrder;
use App\Models\SalesOrderRevenueRecognition;
use App\Models\SalesOrderShipment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalesRevenueRecognitionService
{
    public function __construct(private readonly FinancialLedgerService $ledger) {}

    /**
     * Recognize revenue only after the complete order has been delivered.
     * Replays are safe: the order lock and unique recognition row permit one journal.
     */
    public function recognizeDeliveredShipment(SalesOrderShipment $shipment, ?User $actor = null): ?SalesOrderRevenueRecognition
    {
        return DB::transaction(function () use ($shipment, $actor): ?SalesOrderRevenueRecognition {
            $lockedShipment = SalesOrderShipment::query()->lockForUpdate()->findOrFail($shipment->id);
            if ($lockedShipment->status !== 'delivered') {
                return null;
            }

            $order = SalesOrder::query()->with('items')->lockForUpdate()->findOrFail($lockedShipment->sales_order_id);
            $existing = SalesOrderRevenueRecognition::query()->where('sales_order_id', $order->id)->first();
            if ($existing) {
                return $existing->load('journalEntry');
            }
            if (in_array($order->status, ['cancelled', 'canceled'], true)) {
                return null;
            }

            // A multi-parcel order is recognized only when every non-cancelled parcel
            // is delivered. A returned parcel is not treated as a completed sale.
            if (
                $order->shipments()->where('status', 'returned')->exists()
                || $order->shipments()->whereNotIn('status', ['delivered', 'cancelled'])->exists()
            ) {
                return null;
            }

            if ($order->items->isEmpty()) {
                return null;
            }
            foreach ($order->items as $item) {
                $fulfilled = (string) DB::table('sales_order_fulfillment_items as fulfillment_items')
                    ->join('sales_order_fulfillments as fulfillments', 'fulfillments.id', '=', 'fulfillment_items.sales_order_fulfillment_id')
                    ->where('fulfillments.sales_order_id', $order->id)
                    ->where('fulfillments.status', 'completed')
                    ->where('fulfillment_items.sales_order_item_id', $item->id)
                    ->sum('fulfillment_items.quantity');
                if (bccomp($fulfilled, (string) $item->quantity, 4) < 0) {
                    return null;
                }
            }

            $total = bcadd((string) $order->grand_total, '0', 2);
            $tax = bcadd((string) $order->tax_total, '0', 2);
            $revenue = bcsub($total, $tax, 2);
            if (bccomp($total, '0.00', 2) <= 0 || bccomp($revenue, '0.00', 2) < 0) {
                throw ValidationException::withMessages(['revenue' => 'The order total or tax snapshot is invalid for revenue recognition.']);
            }

            $attemptTransactionIds = DB::table('storefront_payment_attempts')
                ->where('sales_order_id', $order->id)
                ->whereNotNull('financial_transaction_id')
                ->pluck('financial_transaction_id');

            $gatewayReceipts = (string) DB::table('financial_transactions')
                ->whereIn('id', $attemptTransactionIds)
                ->where('type', 'customer_receipt')
                ->sum('amount');

            $gatewayRefunds = (string) DB::table('storefront_payment_refunds as refunds')
                ->join('storefront_payment_attempts as attempts', 'attempts.id', '=', 'refunds.payment_attempt_id')
                ->where('attempts.sales_order_id', $order->id)
                ->where('refunds.status', 'refunded')
                ->sum('refunds.amount');

            $manualAllocations = (string) DB::table('payment_allocations as allocations')
                ->join('financial_transactions as transactions', 'transactions.id', '=', 'allocations.financial_transaction_id')
                ->where('allocations.sales_order_id', $order->id)
                ->where('transactions.type', 'customer_receipt')
                ->whereNotIn('transactions.id', $attemptTransactionIds->all())
                ->sum('allocations.amount');

            $paid = bcsub(bcadd($gatewayReceipts, $manualAllocations, 2), $gatewayRefunds, 2);
            if (bccomp($paid, '0.00', 2) < 0) {
                throw ValidationException::withMessages(['revenue' => 'Verified customer refunds exceed the recorded customer receipts. Review payment allocations before recognizing revenue.']);
            }
            if (bccomp($paid, $total, 2) > 0) {
                throw ValidationException::withMessages(['revenue' => 'Recorded customer receipts exceed the order total. Review payment allocations before recognizing revenue.']);
            }

            $codReceivable = '0.00';
            foreach ($order->shipments()->where('status', 'delivered')->get(['cod_amount']) as $orderShipment) {
                $codReceivable = bcadd($codReceivable, (string) $orderShipment->cod_amount, 2);
            }
            $outstanding = bcsub($total, $paid, 2);
            if (bccomp($codReceivable, $outstanding, 2) > 0) {
                throw ValidationException::withMessages(['revenue' => 'Courier COD snapshot exceeds the order balance. Correct the shipment COD amount before revenue recognition.']);
            }
            $accountsReceivable = bcsub($outstanding, $codReceivable, 2);

            $lines = [];
            $customerId = $order->customer_id;
            $advance = FinancialAccount::query()->where('code', '2100')->where('is_active', true)->firstOrFail();
            $codClearing = FinancialAccount::query()->where('code', '1040')->where('is_active', true)->firstOrFail();
            $receivable = FinancialAccount::query()->where('code', '1100')->where('is_active', true)->firstOrFail();
            $salesRevenue = FinancialAccount::query()->where('code', '4000')->where('is_active', true)->firstOrFail();

            if (bccomp($paid, '0.00', 2) > 0) {
                $lines[] = ['account_id' => $advance->id, 'customer_id' => $customerId, 'debit' => $paid, 'credit' => '0.00'];
            }
            if (bccomp($codReceivable, '0.00', 2) > 0) {
                $lines[] = ['account_id' => $codClearing->id, 'customer_id' => $customerId, 'debit' => $codReceivable, 'credit' => '0.00'];
            }
            if (bccomp($accountsReceivable, '0.00', 2) > 0) {
                $lines[] = ['account_id' => $receivable->id, 'customer_id' => $customerId, 'debit' => $accountsReceivable, 'credit' => '0.00'];
            }
            if (bccomp($revenue, '0.00', 2) > 0) {
                $lines[] = ['account_id' => $salesRevenue->id, 'customer_id' => $customerId, 'debit' => '0.00', 'credit' => $revenue];
            }
            if (bccomp($tax, '0.00', 2) > 0) {
                $taxPayable = FinancialAccount::query()->where('code', '2200')->where('is_active', true)->firstOrFail();
                $lines[] = ['account_id' => $taxPayable->id, 'customer_id' => $customerId, 'debit' => '0.00', 'credit' => $tax];
            }

            $journal = $this->ledger->createDraft([
                'entry_date' => ($lockedShipment->delivered_at ?? now())->toDateString(),
                'description' => 'Revenue recognized on delivery of '.$order->order_number,
                'source' => 'sales_delivery_revenue',
                'reference' => $order->order_number,
                'location_id' => $order->location_id,
                'lines' => $lines,
            ], $actor);
            $journal = $this->ledger->post($journal, $actor);

            $recognition = SalesOrderRevenueRecognition::query()->create([
                'sales_order_id' => $order->id,
                'sales_order_shipment_id' => $lockedShipment->id,
                'journal_entry_id' => $journal->id,
                'recognized_amount' => $total,
                'revenue_amount' => $revenue,
                'tax_amount' => $tax,
                'customer_advance_applied' => $paid,
                'courier_cod_receivable' => $codReceivable,
                'accounts_receivable' => $accountsReceivable,
                'recognized_at' => $lockedShipment->delivered_at ?? now(),
            ]);

            return $recognition->load('journalEntry');
        }, 3);
    }
}
