<?php

namespace App\Services\Payments;

use App\Models\SalesOrder;
use App\Models\FinancialAccount;
use App\Models\StorefrontPaymentAttempt;
use App\Models\StorefrontPaymentRefund;
use App\Services\FinancialLedgerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use RuntimeException;

class StorefrontPaymentService
{
    public function __construct(
        private readonly PaymentGatewayClient $client,
        private readonly FinancialLedgerService $ledger,
    ) {}

    public function enabled(): bool
    {
        return $this->client->configured();
    }

    /**
     * Create a hosted-checkout session from the persisted order total.
     *
     * @return array{redirect_url: string, transaction_id: string}
     */
    public function initiate(SalesOrder $order): array
    {
        if (! $this->enabled()) {
            throw new RuntimeException('Online payment is not configured. Please choose Cash on Delivery or try again later.');
        }

        if (
            $order->currency !== 'BDT'
            || bccomp((string) $order->grand_total, '10.00', 2) < 0
        ) {
            throw new RuntimeException('SSLCommerz checkout requires a BDT payment amount of at least ৳10.00.');
        }

        $paidBefore = (string) DB::table('payment_allocations')
            ->where('sales_order_id', $order->id)
            ->sum('amount');
        $remainingBefore = bcsub((string) $order->grand_total, $paidBefore, 2);
        $collectingBalance = bccomp($paidBefore, '0.00', 2) > 0
            && bccomp($remainingBefore, '0.00', 2) > 0;

        $latestAttempt = StorefrontPaymentAttempt::query()
            ->where('sales_order_id', $order->id)
            ->latest('id')
            ->first();

        if (
            $latestAttempt
            && in_array($latestAttempt->status, ['manual_review', 'partially_refunded', 'refunded', 'verification_failed'], true)
        ) {
            throw new RuntimeException('This payment is under review or has been refunded. Contact support before another payment.');
        }
        if ($latestAttempt && $latestAttempt->status === 'verified' && ! $collectingBalance) {
            throw new RuntimeException('A payment for this order has already been processed. Do not submit another payment.');
        }
        if (bccomp($remainingBefore, '0.00', 2) <= 0) {
            throw new RuntimeException('This order has no remaining balance to pay.');
        }

        if (
            $latestAttempt
            && $latestAttempt->status === 'pending'
            && $latestAttempt->gateway_page_url
            && $latestAttempt->expires_at?->isFuture()
        ) {
            try {
                $storedGatewayUrl = Crypt::decryptString($latestAttempt->gateway_page_url);
            } catch (\Throwable) {
                $storedGatewayUrl = '';
            }
            if (filter_var($storedGatewayUrl, FILTER_VALIDATE_URL)) {
                return [
                    'redirect_url' => $storedGatewayUrl,
                    'transaction_id' => $latestAttempt->transaction_id,
                    'amount' => (string) $latestAttempt->amount,
                    'remaining_due' => bcsub($remainingBefore, (string) $latestAttempt->amount, 2),
                ];
            }
        }

        if ($latestAttempt && in_array($latestAttempt->status, ['initiating', 'pending'], true)) {
            // Never create a second live session while the first session's
            // gateway state is uncertain. Query by our transaction reference.
            $query = $this->client->transactionStatus($latestAttempt->transaction_id);
            $queryStatus = strtoupper((string) ($query['status'] ?? ''));
            if (in_array($queryStatus, ['VALID', 'VALIDATED'], true) && filled($query['val_id'] ?? null)) {
                $this->verifyCallback([
                    'tran_id' => $latestAttempt->transaction_id,
                    'val_id' => $query['val_id'],
                ]);
                throw new RuntimeException('The previous payment attempt has been processed. Refresh the order status before trying again.');
            }
            if (in_array($queryStatus, ['FAILED', 'CANCELLED'], true)) {
                $this->markUnsuccessful($latestAttempt->transaction_id, strtolower($queryStatus));
                $latestAttempt->refresh();
            } else {
                throw new RuntimeException('The previous payment session is still being resolved by SSLCommerz. Do not start another payment session yet.');
            }
        }

        if ($latestAttempt && in_array($latestAttempt->status, ['failed', 'cancelled'], true) && $latestAttempt->gateway_status !== 'SESSION_FAILED') {
            // Browser fail/cancel returns are not authoritative. Confirm the
            // terminal state with the gateway before opening another session.
            $query = $this->client->transactionStatus($latestAttempt->transaction_id);
            $queryStatus = strtoupper((string) ($query['status'] ?? ''));
            if (in_array($queryStatus, ['VALID', 'VALIDATED'], true) && filled($query['val_id'] ?? null)) {
                $this->verifyCallback([
                    'tran_id' => $latestAttempt->transaction_id,
                    'val_id' => $query['val_id'],
                ]);
                throw new RuntimeException('The previous payment was completed. Refresh the order status before trying again.');
            }
            if (! in_array($queryStatus, ['FAILED', 'CANCELLED'], true)) {
                throw new RuntimeException('SSLCommerz has not confirmed that the previous payment failed. Do not start another payment session yet.');
            }
        }

        // A previous failed/cancelled attempt may have restored the normal
        // delivery tariff. Re-apply the prepaid free-delivery policy only if
        // the order total still matches that exact prior restoration.
        $details = $order->payment_details ?? [];
        $regularDelivery = $details['regular_delivery_charge'] ?? null;
        $baseOrderTotal = $details['order_total_before_delivery'] ?? null;
        if (
            $latestAttempt
            && in_array($latestAttempt->status, ['failed', 'cancelled'], true)
            && ! empty($details['prepaid_free_delivery_applied'])
            && is_numeric($regularDelivery)
            && is_numeric($baseOrderTotal)
            && bccomp((string) $regularDelivery, '0.00', 2) > 0
            && bccomp((string) $order->grand_total, bcadd((string) $baseOrderTotal, (string) $regularDelivery, 2), 2) === 0
        ) {
            $order->forceFill([
                'delivery_charge' => '0.00',
                'grand_total' => (string) $baseOrderTotal,
                'delivery_quote_snapshot' => array_merge($order->delivery_quote_snapshot ?? [], [
                    'charge' => '0.00',
                    'free_delivery_restored_at' => now()->toIso8601String(),
                ]),
            ])->save();
            $order->refresh();
        }

        // SSLCOMMERZ v4 permits BDT 10.00–500,000.00 per transaction.
        // Collect a large remaining balance in multiple capped installments;
        // never silently reduce the initially configured advance/full amount.
        if ($collectingBalance && bccomp($remainingBefore, '500000.00', 2) > 0) {
            // Leave at least the provider's minimum transaction amount for a
            // later balance payment when the amount is only slightly above
            // the per-transaction ceiling.
            $largestSafeInstallment = bcsub($remainingBefore, '10.00', 2);
            $paymentAmount = bccomp($largestSafeInstallment, '500000.00', 2) > 0
                ? '500000.00'
                : $largestSafeInstallment;
        } else {
            $paymentAmount = $collectingBalance
                ? $remainingBefore
                : $this->configuredAdvanceAmount($order);
        }

        if (
            bccomp($paymentAmount, '10.00', 2) < 0
            || bccomp($paymentAmount, '500000.00', 2) > 0
        ) {
            throw new RuntimeException(
                'Each SSLCommerz payment must be between ৳10.00 and ৳500,000.00. Configure a smaller advance for larger orders or collect the remaining balance in separate payments.'
            );
        }

        $remainingDue = bcsub($remainingBefore, $paymentAmount, 2);
        if (
            bccomp($remainingDue, '0.00', 2) > 0
            && bccomp($remainingDue, '10.00', 2) < 0
        ) {
            throw new RuntimeException(
                'The configured advance would leave less than SSLCommerz’s ৳10.00 minimum balance. Adjust the advance amount so the remaining balance is either zero or at least ৳10.00.'
            );
        }

        $transactionId = 'MS'.now()->format('ymdHis').Str::upper(Str::random(10));
        try {
            $attempt = StorefrontPaymentAttempt::query()->create([
                'sales_order_id' => $order->id,
                'active_order_id' => $order->id,
                'provider' => 'sslcommerz',
                'transaction_id' => $transactionId,
                'amount' => $paymentAmount,
                'currency' => 'BDT',
                'status' => 'initiating',
                'expires_at' => now()->addMinutes(30),
            ]);
        } catch (QueryException $exception) {
            throw new RuntimeException('Another payment session is already being created for this order. Wait a moment and retry.', 0, $exception);
        }

        $frontend = rtrim((string) config('sslcommerz.frontend_url'), '/');
        if ($frontend === '') {
            $frontend = rtrim((string) config('app.url'), '/');
        }
        $callback = url('/api/v1/webhooks/payments/sslcommerz');

        try {
            $response = $this->client->createSession([
            'total_amount' => $paymentAmount,
            'currency' => 'BDT',
            'tran_id' => $transactionId,
            'success_url' => $callback.'/success',
            'fail_url' => $callback.'/fail',
            'cancel_url' => $callback.'/cancel',
            'ipn_url' => $callback.'/ipn',
            'cus_name' => mb_substr((string) ($order->customer_name ?: 'MADINA Customer'), 0, 50),
            'cus_email' => mb_substr((string) ($order->customer_email ?: 'customer@example.com'), 0, 50),
            'cus_add1' => mb_substr((string) ($order->notes ?: 'Bangladesh'), 0, 50),
            'cus_add2' => 'N/A',
            'cus_city' => 'Dhaka',
            'cus_state' => 'Dhaka',
            'cus_postcode' => '1000',
            'cus_country' => 'Bangladesh',
            'cus_phone' => mb_substr((string) $order->customer_phone, 0, 20),
            'shipping_method' => 'NO',
            'product_name' => 'MADINA Scale Order '.$order->order_number,
            'product_category' => 'ecommerce',
            'product_profile' => 'general',
            'value_a' => (string) $order->id,
            ]);
        } catch (\Throwable $exception) {
            $attempt->forceFill([
                'status' => 'manual_review',
                'gateway_status' => 'SESSION_OUTCOME_UNKNOWN',
                'gateway_response' => [
                    'outcome' => 'unknown',
                    'message' => 'The session request outcome could not be confirmed. Verify the merchant transaction in SSLCommerz before retrying.',
                    'exception_class' => $exception::class,
                ],
            ])->save();

            throw new RuntimeException(
                'SSLCommerz session outcome is unknown. Your order is protected from duplicate payment; ask Payments to reconcile transaction '.$transactionId.'.',
                0,
                $exception,
            );
        }

        $gatewayUrl = $response['GatewayPageURL'] ?? null;
        if (($response['status'] ?? null) !== 'SUCCESS' || ! is_string($gatewayUrl) || ! filter_var($gatewayUrl, FILTER_VALIDATE_URL)) {
            $explicitFailure = strtoupper((string) ($response['status'] ?? '')) === 'FAILED';
            $attempt->forceFill([
                'status' => $explicitFailure ? 'failed' : 'manual_review',
                'active_order_id' => $explicitFailure ? null : $order->id,
                'gateway_status' => $explicitFailure ? 'SESSION_FAILED' : 'SESSION_RESPONSE_UNCONFIRMED',
                'gateway_response' => [
                    'status' => $response['status'] ?? null,
                    'failedreason' => $response['failedreason'] ?? null,
                    'outcome' => $explicitFailure ? 'failed' : 'unknown',
                ],
            ])->save();

            if ($explicitFailure) {
                $this->restoreOrderAfterUnsuccessfulPayment($order, 'failed');
                throw new RuntimeException('SSLCommerz rejected the payment session. Your order remains unpaid; please retry or choose Cash on Delivery.');
            }

            throw new RuntimeException('SSLCommerz returned an incomplete session response. The payment is held for reconciliation; do not start another payment yet.');
        }

        $attempt->forceFill([
            'status' => 'pending',
            'session_key' => $response['sessionkey'] ?? null,
            'gateway_page_url' => Crypt::encryptString($gatewayUrl),
            'gateway_status' => 'SESSION_CREATED',
            'gateway_response' => [
                'status' => $response['status'],
                'sessionkey' => $response['sessionkey'] ?? null,
            ],
        ])->save();

        $order->forceFill([
            'payment_status' => bccomp($paidBefore, '0.00', 2) > 0 ? 'partially_paid' : 'pending',
            'payment_details' => array_merge($order->payment_details ?? [], [
                'provider' => 'sslcommerz',
                'transaction_id' => $transactionId,
                'payment_attempt_id' => $attempt->id,
                'advance_amount' => $paymentAmount,
                'remaining_due' => $remainingDue,
                'initiated_at' => now()->toIso8601String(),
            ]),
        ])->save();

        return [
            'redirect_url' => $gatewayUrl,
            'transaction_id' => $transactionId,
            'amount' => $paymentAmount,
            'remaining_due' => $remainingDue,
        ];
    }

    private function configuredAdvanceAmount(SalesOrder $order): string
    {
        $settings = app(\App\Services\SettingsService::class);
        $type = strtolower((string) $settings->get('payment.sslcommerz_advance_type', 'full'));
        $value = (string) $settings->get('payment.sslcommerz_advance_value', 100);
        $total = bcadd((string) $order->grand_total, '0', 2);

        $amount = match ($type) {
            'full' => $total,
            'percentage' => (is_numeric($value) && (float) $value >= 1 && (float) $value <= 100)
                ? bcdiv(bcmul($total, $value, 4), '100', 2)
                : throw new RuntimeException('SSLCommerz advance percentage must be between 1 and 100.'),
            'fixed' => (is_numeric($value) && bccomp($value, '0.00', 2) > 0)
                ? (bccomp($value, $total, 2) > 0 ? $total : bcadd($value, '0', 2))
                : throw new RuntimeException('SSLCommerz fixed advance amount must be greater than zero.'),
            default => throw new RuntimeException('SSLCommerz advance type must be full, percentage or fixed.'),
        };

        if (bccomp($amount, '1.00', 2) < 0) {
            throw new RuntimeException('Configured SSLCommerz advance amount must be at least ৳1.00.');
        }

        return $amount;
    }

    /**
     * Verify a callback against SSLCommerz server-side before changing order state.
     *
     * @param array<string, mixed> $callback
     */
    public function verifyCallback(array $callback): bool
    {
        $transactionId = trim((string) ($callback['tran_id'] ?? ''));
        $validationId = trim((string) ($callback['val_id'] ?? ''));
        if ($transactionId === '' || $validationId === '') {
            return false;
        }

        $attempt = StorefrontPaymentAttempt::query()
            ->where('transaction_id', $transactionId)
            ->first();
        if (! $attempt) {
            return false;
        }

        // Already processed callbacks are harmless and cannot create another receipt.
        if (in_array($attempt->status, ['verified', 'partially_refunded', 'refunded'], true)) {
            return true;
        }
        if ($attempt->status === 'manual_review' && $attempt->financial_transaction_id !== null) {
            // A risk-flagged payment already has a verified receipt; it stays
            // in manual review until an authorized operator approves it.
            return false;
        }

        $verified = $this->client->validate($validationId);
        $gatewayStatus = strtoupper((string) ($verified['status'] ?? ''));
        $verifiedTransaction = (string) ($verified['tran_id'] ?? '');
        $verifiedCurrency = strtoupper((string) ($verified['currency_type'] ?? $verified['currency'] ?? ''));
        $verifiedAmount = (string) ($verified['amount'] ?? '');

        $matches = in_array($gatewayStatus, ['VALID', 'VALIDATED'], true)
            && hash_equals($attempt->transaction_id, $verifiedTransaction)
            && $verifiedCurrency === $attempt->currency
            && is_numeric($verifiedAmount)
            && bccomp($verifiedAmount, (string) $attempt->amount, 2) === 0;

        if (! $matches) {
            // A malformed/forged callback must not mutate the payment attempt.
            // In particular, it must never downgrade an already verified
            // payment or block its settlement/refund workflow.
            return false;
        }

        $riskLevel = (string) ($verified['risk_level'] ?? '0');
        return DB::transaction(function () use ($attempt, $verified, $gatewayStatus, $riskLevel): bool {
            $lockedAttempt = StorefrontPaymentAttempt::query()->lockForUpdate()->findOrFail($attempt->id);
            $order = SalesOrder::query()->lockForUpdate()->findOrFail($lockedAttempt->sales_order_id);

            // A fail/cancel return may arrive before a delayed successful IPN.
            // Restore the prepaid tariff only when the total still matches the
            // exact reversal performed by the fail/cancel callback.
            $paymentDetails = $order->payment_details ?? [];
            $regularDelivery = $paymentDetails['regular_delivery_charge'] ?? null;
            if (
                is_numeric($regularDelivery)
                && bccomp((string) $regularDelivery, '0.00', 2) > 0
                && ! empty($paymentDetails['prepaid_free_delivery_reversed_at'])
                && is_numeric($paymentDetails['order_total_before_delivery'] ?? null)
                && bccomp(
                    (string) $order->grand_total,
                    bcadd((string) $paymentDetails['order_total_before_delivery'], (string) $regularDelivery, 2),
                    2,
                ) === 0
            ) {
                $order->forceFill([
                    'delivery_charge' => '0.00',
                    'grand_total' => (string) $paymentDetails['order_total_before_delivery'],
                    'delivery_quote_snapshot' => array_merge($order->delivery_quote_snapshot ?? [], [
                        'charge' => '0.00',
                        'free_delivery_restored_at' => now()->toIso8601String(),
                    ]),
                ])->save();
            }

            if (in_array($lockedAttempt->status, ['verified', 'partially_refunded', 'refunded'], true)) {
                return true;
            }
            if ($lockedAttempt->status === 'manual_review' && $lockedAttempt->financial_transaction_id !== null) {
                return false;
            }

            $clearingAccount = FinancialAccount::query()
                ->where('code', '1030')
                ->where('is_active', true)
                ->where('is_cash_bank', true)
                ->first();
            if (! $clearingAccount || ! $order->customer_id) {
                throw new RuntimeException('SSLCommerz clearing account or customer mapping is unavailable. Payment remains pending until Finance configuration is repaired.');
            }

            $receipt = $this->ledger->recordTransaction([
                'idempotency_key' => 'SSL-'.$lockedAttempt->transaction_id,
                'transaction_date' => now()->toDateString(),
                'amount' => (string) $lockedAttempt->amount,
                'payment_method' => 'card',
                'cash_account_id' => $clearingAccount->id,
                'customer_id' => (int) $order->customer_id,
                'reference' => $lockedAttempt->transaction_id,
                'description' => 'Verified SSLCommerz customer advance for '.$order->order_number,
                'location_id' => (int) $order->location_id,
                'type' => 'customer_receipt',
            ], null);

            $allocationExists = DB::table('payment_allocations')
                ->where('financial_transaction_id', $receipt->id)
                ->where('sales_order_id', $order->id)
                ->exists();
            if (! $allocationExists) {
                DB::table('payment_allocations')->insert([
                    'financial_transaction_id' => $receipt->id,
                    'sales_order_id' => $order->id,
                    'amount' => (string) $lockedAttempt->amount,
                    'allocated_by' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $safe = $riskLevel !== '1';
            $lockedAttempt->forceFill([
                'financial_transaction_id' => $receipt->id,
                'active_order_id' => null,
                'status' => $safe ? 'verified' : 'manual_review',
                'gateway_status' => $gatewayStatus,
                'gateway_reference' => $verified['bank_tran_id'] ?? null,
                'store_amount' => is_numeric($verified['store_amount'] ?? null) ? (string) $verified['store_amount'] : null,
                'gateway_fee_amount' => is_numeric($verified['store_amount'] ?? null)
                    ? bcsub((string) $lockedAttempt->amount, (string) $verified['store_amount'], 2)
                    : null,
                'verified_at' => now(),
                'gateway_response' => [
                    'status' => $gatewayStatus,
                    'tran_id' => $verified['tran_id'] ?? null,
                    'val_id' => $verified['val_id'] ?? null,
                    'bank_tran_id' => $verified['bank_tran_id'] ?? null,
                    'amount' => $verified['amount'] ?? null,
                    'currency' => $verified['currency_type'] ?? $verified['currency'] ?? null,
                    'store_amount' => $verified['store_amount'] ?? null,
                    'card_type' => $verified['card_type'] ?? null,
                    'risk_level' => $riskLevel,
                    'risk_title' => $verified['risk_title'] ?? null,
                ],
            ])->save();

            $details = $order->payment_details ?? [];
            $totalPaid = (string) DB::table('payment_allocations')
                ->where('sales_order_id', $order->id)
                ->sum('amount');
            $fullyCovered = bccomp($totalPaid, (string) $order->grand_total, 2) >= 0;
            $remainingDue = bccomp($totalPaid, (string) $order->grand_total, 2) >= 0
                ? '0.00'
                : bcsub((string) $order->grand_total, $totalPaid, 2);
            $order->forceFill([
                'payment_status' => ! $safe ? 'manual_review' : ($fullyCovered ? 'paid' : 'partially_paid'),
                'payment_details' => array_merge($details, [
                    'provider' => 'sslcommerz',
                    'transaction_id' => $lockedAttempt->transaction_id,
                    'gateway_reference' => $lockedAttempt->gateway_reference,
                    'financial_transaction_id' => $receipt->id,
                    'advance_amount' => (string) $lockedAttempt->amount,
                    'remaining_due' => $remainingDue,
                    'verified_at' => now()->toIso8601String(),
                    'risk_level' => $riskLevel,
                    'store_amount' => $verified['store_amount'] ?? null,
                ]),
            ])->save();

            if ($safe && $fullyCovered) {
                app(\App\Services\MarketingMeasurementService::class)->recordPurchaseIfEligible($order->fresh());
            }

            return $safe;
        }, 3);
    }


    public function requestRefund(StorefrontPaymentAttempt $attempt, string $amount, string $remarks, ?int $actorId, ?string $idempotencyKey = null): StorefrontPaymentRefund
    {
        if (! is_numeric($amount)) {
            throw new RuntimeException('Refund amount must be a valid number.');
        }

        $refundAmount = bcadd($amount, '0', 2);
        if (bccomp($refundAmount, '0.00', 2) <= 0) {
            throw new RuntimeException('Refund amount must be greater than zero.');
        }

        // Reserve the amount before making the network request. The attempt lock
        // serializes concurrent refund requests, and unresolved requests remain
        // reserved until an operator/provider outcome is confirmed.
        $requestKey = trim((string) ($idempotencyKey ?: 'SRF-'.Str::uuid()));
        if (mb_strlen($requestKey) > 100) {
            throw new RuntimeException('Refund idempotency key is too long.');
        }

        [$refund, $bankTransactionId, $shouldInitiate] = DB::transaction(function () use ($attempt, $refundAmount, $remarks, $actorId, $requestKey): array {
            $locked = StorefrontPaymentAttempt::query()->lockForUpdate()->findOrFail($attempt->id);

            $existing = StorefrontPaymentRefund::query()
                ->where('request_key', $requestKey)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if (
                    (int) $existing->payment_attempt_id !== (int) $locked->id
                    || bccomp((string) $existing->amount, $refundAmount, 2) !== 0
                    || $existing->remarks !== mb_substr(trim($remarks), 0, 255)
                ) {
                    throw new RuntimeException('This refund idempotency key was already used with a different request.');
                }

                return [$existing, (string) $locked->gateway_reference, false];
            }

            if (! in_array($locked->status, ['verified', 'manual_review', 'partially_refunded'], true) || blank($locked->gateway_reference)) {
                throw new RuntimeException('Only a verified or manually reviewed SSLCommerz payment with a bank transaction reference can be refunded.');
            }

            $hasUnresolvedRequest = StorefrontPaymentRefund::query()
                ->where('payment_attempt_id', $locked->id)
                ->whereIn('status', ['initiating', 'pending', 'manual_review'])
                ->exists();
            if ($hasUnresolvedRequest) {
                throw new RuntimeException('An unresolved refund request already exists. Refresh or manually reconcile it before creating another refund.');
            }

            $reserved = (string) StorefrontPaymentRefund::query()
                ->where('payment_attempt_id', $locked->id)
                ->whereIn('status', ['initiating', 'pending', 'manual_review', 'refunded'])
                ->sum('amount');
            $remaining = bcsub((string) $locked->amount, $reserved, 2);

            if (bccomp($refundAmount, $remaining, 2) > 0) {
                throw new RuntimeException('Refund amount exceeds the remaining refundable balance. Unresolved refund requests remain reserved until reconciled.');
            }

            $created = StorefrontPaymentRefund::query()->create([
                'payment_attempt_id' => $locked->id,
                'refund_reference' => 'MSRF'.now()->format('ymdHis').Str::upper(Str::random(8)),
                'request_key' => $requestKey,
                'amount' => $refundAmount,
                'remarks' => mb_substr(trim($remarks), 0, 255),
                'status' => 'initiating',
                'requested_by' => $actorId,
            ]);

            return [$created, (string) $locked->gateway_reference, true];
        }, 3);

        if (! $shouldInitiate) {
            return $refund;
        }

        try {
            $response = $this->client->initiateRefund(
                $bankTransactionId,
                $refundAmount,
                $refund->remarks,
                $refund->refund_reference,
            );

            $providerStatus = strtolower(trim((string) ($response['status'] ?? '')));
            $hasProviderReference = filled($response['refund_ref_id'] ?? null);
            $mapped = match (true) {
                in_array($providerStatus, ['success', 'processing', 'pending'], true) && $hasProviderReference => 'pending',
                // Only an explicit provider failure releases the reservation.
                in_array($providerStatus, ['failed', 'failure'], true) => 'failed',
                // Without refund_ref_id, even an accepted request cannot be queried.
                // Unknown/cancelled responses are not proof that no refund occurred.
                default => 'manual_review',
            };

            return $this->persistRefundInitiationOutcome($refund, $mapped, $response);
        } catch (\Throwable $exception) {
            // A timeout/connection failure can happen after the provider has
            // accepted the request. Never mark that outcome failed or release
            // the reserved amount; SSLCommerz cannot query by our merchant
            // refund_trans_id when refund_ref_id was not received.
            return DB::transaction(function () use ($refund, $exception): StorefrontPaymentRefund {
                $lockedRefund = StorefrontPaymentRefund::query()->lockForUpdate()->findOrFail($refund->id);

                if ($lockedRefund->status !== 'refunded' && $lockedRefund->status !== 'failed') {
                    $lockedRefund->forceFill([
                        'status' => 'manual_review',
                        'provider_response' => [
                            'outcome' => 'unknown',
                            'message' => 'The gateway response could not be confirmed. Check the SSLCommerz merchant portal before retrying.',
                            'exception_class' => get_class($exception),
                        ],
                    ])->save();
                }

                return $lockedRefund->fresh();
            }, 3);
        }
    }

    /**
     * @param array<string, mixed> $response
     */
    private function persistRefundInitiationOutcome(
        StorefrontPaymentRefund $refund,
        string $status,
        array $response,
    ): StorefrontPaymentRefund {
        return DB::transaction(function () use ($refund, $status, $response): StorefrontPaymentRefund {
            $lockedRefund = StorefrontPaymentRefund::query()->lockForUpdate()->findOrFail($refund->id);

            // A concurrent status poll may already have confirmed the refund.
            if ($lockedRefund->status === 'refunded') {
                return $lockedRefund->fresh();
            }

            $lockedRefund->forceFill([
                'status' => $lockedRefund->status === 'failed' && $status !== 'refunded'
                    ? 'failed'
                    : $status,
                'provider_reference' => filled($response['refund_ref_id'] ?? null)
                    ? (string) $response['refund_ref_id']
                    : $lockedRefund->provider_reference,
                'provider_response' => [
                    'status' => $response['status'] ?? null,
                    'refund_ref_id' => $response['refund_ref_id'] ?? null,
                    'bank_tran_id' => $response['bank_tran_id'] ?? null,
                    'error_reason' => $response['errorReason'] ?? $response['error_reason'] ?? null,
                ],
            ])->save();

            return $lockedRefund->fresh();
        }, 3);
    }

    public function refreshRefund(StorefrontPaymentRefund $refund): StorefrontPaymentRefund
    {
        if (in_array($refund->status, ['refunded', 'failed'], true) || ! $refund->provider_reference) {
            return $refund;
        }

        $response = $this->client->refundStatus($refund->provider_reference);
        $providerStatus = strtolower(trim((string) ($response['status'] ?? '')));
        $mapped = match ($providerStatus) {
            'success', 'refunded' => 'refunded',
            'processing', 'pending' => 'pending',
            'failed', 'failure' => 'failed',
            default => 'manual_review',
        };

        return DB::transaction(function () use ($refund, $response, $mapped): StorefrontPaymentRefund {
            $lockedRefund = StorefrontPaymentRefund::query()->lockForUpdate()->findOrFail($refund->id);

            if (in_array($lockedRefund->status, ['refunded', 'failed'], true)) {
                return $lockedRefund->fresh();
            }

            $attempt = StorefrontPaymentAttempt::query()->lockForUpdate()->findOrFail($lockedRefund->payment_attempt_id);
            $order = SalesOrder::query()->lockForUpdate()->findOrFail($attempt->sales_order_id);

            if ($mapped === 'refunded') {
                $this->postVerifiedRefund($lockedRefund, $order);
            }

            $lockedRefund->forceFill([
                'status' => $mapped,
                'provider_reference' => filled($response['refund_ref_id'] ?? null)
                    ? (string) $response['refund_ref_id']
                    : $lockedRefund->provider_reference,
                'provider_response' => [
                    'status' => $response['status'] ?? null,
                    'refund_ref_id' => $response['refund_ref_id'] ?? null,
                    'bank_tran_id' => $response['bank_tran_id'] ?? null,
                ],
                'processed_at' => $mapped === 'refunded' ? ($lockedRefund->processed_at ?? now()) : $lockedRefund->processed_at,
            ])->save();

            if ($mapped === 'refunded') {
                $this->synchronizeRefundedPayment($attempt, $order);
            }

            return $lockedRefund->fresh();
        }, 3);
    }

    /**
     * Resolve an ambiguous refund only after an operator has checked the
     * SSLCommerz merchant portal and supplied auditable evidence.
     */
    public function resolveRefundManually(
        StorefrontPaymentRefund $refund,
        string $outcome,
        string $evidence,
        int $actorId,
        ?string $providerReference = null,
    ): StorefrontPaymentRefund {
        if (! in_array($outcome, ['failed', 'refunded'], true)) {
            throw new RuntimeException('Manual refund resolution must be failed or refunded.');
        }
        if (mb_strlen(trim($evidence)) < 12) {
            throw new RuntimeException('Provide a meaningful merchant-portal reference or reconciliation note.');
        }
        if ($outcome === 'refunded' && blank($providerReference)) {
            throw new RuntimeException('A confirmed SSLCommerz refund reference is required when resolving a refund as refunded.');
        }

        return DB::transaction(function () use ($refund, $outcome, $evidence, $actorId, $providerReference): StorefrontPaymentRefund {
            $lockedRefund = StorefrontPaymentRefund::query()->lockForUpdate()->findOrFail($refund->id);
            if (! in_array($lockedRefund->status, ['initiating', 'pending', 'manual_review'], true)) {
                throw new RuntimeException('Only unresolved refund requests can be manually reconciled.');
            }

            $attempt = StorefrontPaymentAttempt::query()->lockForUpdate()->findOrFail($lockedRefund->payment_attempt_id);
            $order = SalesOrder::query()->lockForUpdate()->findOrFail($attempt->sales_order_id);
            $resolvedAt = now();

            if ($outcome === 'refunded') {
                $this->postVerifiedRefund($lockedRefund, $order);
            }

            $response = is_array($lockedRefund->provider_response) ? $lockedRefund->provider_response : [];
            $response['manual_resolution'] = [
                'outcome' => $outcome,
                'evidence' => trim($evidence),
                'resolved_by' => $actorId,
                'resolved_at' => $resolvedAt->toIso8601String(),
            ];

            $lockedRefund->forceFill([
                'status' => $outcome,
                'provider_reference' => filled($providerReference) ? trim($providerReference) : $lockedRefund->provider_reference,
                'provider_response' => $response,
                'resolution_type' => 'manual',
                'resolution_evidence' => trim($evidence),
                'resolved_by' => $actorId,
                'resolved_at' => $resolvedAt,
                'processed_at' => $outcome === 'refunded' ? $resolvedAt : $lockedRefund->processed_at,
            ])->save();

            if ($outcome === 'refunded') {
                $this->synchronizeRefundedPayment($attempt, $order);
            }

            return $lockedRefund->fresh();
        }, 3);
    }

    private function postVerifiedRefund(StorefrontPaymentRefund $refund, SalesOrder $order): void
    {
        $this->ledger->recordCustomerRefund([
            'idempotency_key' => 'SSL-REFUND-'.$refund->refund_reference,
            'transaction_date' => now()->toDateString(),
            'amount' => (string) $refund->amount,
            'customer_id' => (int) $order->customer_id,
            'reference' => $refund->refund_reference,
            'description' => 'Verified SSLCommerz refund for '.$order->order_number,
            'location_id' => (int) $order->location_id,
        ]);
    }

    private function synchronizeRefundedPayment(
        StorefrontPaymentAttempt $attempt,
        SalesOrder $order,
    ): void {
        $totalRefunded = (string) StorefrontPaymentRefund::query()
            ->where('payment_attempt_id', $attempt->id)
            ->where('status', 'refunded')
            ->sum('amount');

        if (bccomp($totalRefunded, (string) $attempt->amount, 2) > 0) {
            throw new RuntimeException('Confirmed refunds exceed the original payment amount. Finance reconciliation is required.');
        }

        $fullyRefunded = bccomp($totalRefunded, (string) $attempt->amount, 2) >= 0;
        $attempt->forceFill([
            'status' => $fullyRefunded ? 'refunded' : 'partially_refunded',
        ])->save();

        $details = $order->payment_details ?? [];
        $details['total_refunded'] = $totalRefunded;

        if ($attempt->financial_transaction_id) {
            $remainingPaid = bcsub((string) $attempt->amount, $totalRefunded, 2);
            DB::table('payment_allocations')
                ->where('financial_transaction_id', $attempt->financial_transaction_id)
                ->where('sales_order_id', $order->id)
                ->update(['amount' => $remainingPaid, 'updated_at' => now()]);
        }

        $paidAfterRefund = (string) DB::table('payment_allocations')
            ->where('sales_order_id', $order->id)
            ->sum('amount');
        $orderFullyPaid = bccomp($paidAfterRefund, (string) $order->grand_total, 2) >= 0;
        $hasRefunds = StorefrontPaymentRefund::query()
            ->whereHas('attempt', fn ($query) => $query->where('sales_order_id', $order->id))
            ->where('status', 'refunded')
            ->exists();
        $orderPaymentStatus = $orderFullyPaid
            ? 'paid'
            : (bccomp($paidAfterRefund, '0.00', 2) > 0
                ? ($hasRefunds ? 'partially_refunded' : 'partially_paid')
                : 'refunded');

        $details['remaining_due'] = $orderFullyPaid
            ? '0.00'
            : bcsub((string) $order->grand_total, $paidAfterRefund, 2);

        $order->forceFill([
            'payment_status' => $orderPaymentStatus,
            'payment_details' => $details,
        ])->save();
    }

    private function restoreOrderAfterUnsuccessfulPayment(SalesOrder $order, string $status): void
    {
        $details = $order->payment_details ?? [];
        $regularCharge = $details['regular_delivery_charge'] ?? null;
        $currentCharge = (string) $order->delivery_charge;

        $paidAmount = (string) DB::table('payment_allocations')
            ->where('sales_order_id', $order->id)
            ->sum('amount');
        $hasPriorPayment = bccomp($paidAmount, '0.00', 2) > 0;
        $updates = ['payment_status' => $hasPriorPayment ? 'partially_paid' : $status];
        if (! $hasPriorPayment && is_numeric($regularCharge) && bccomp((string) $regularCharge, $currentCharge, 2) > 0) {
            $delta = bcsub((string) $regularCharge, $currentCharge, 2);
            $updates['delivery_charge'] = bcadd($currentCharge, $delta, 2);
            $updates['grand_total'] = bcadd((string) $order->grand_total, $delta, 2);
            $updates['delivery_quote_snapshot'] = array_merge($order->delivery_quote_snapshot ?? [], [
                'charge' => bcadd($currentCharge, $delta, 2),
                'free_delivery_reversed_at' => now()->toIso8601String(),
            ]);
            $details['prepaid_free_delivery_reversed_at'] = now()->toIso8601String();
        }
        $updates['payment_details'] = $details;
        $order->forceFill($updates)->save();
    }

    /**
     * Browser fail/cancel returns are not trusted as payment evidence.
     * Resolve the merchant transaction directly with SSLCommerz before
     * changing the attempt or restoring the order's normal delivery charge.
     */
    public function resolveGatewayReturn(string $transactionId): string
    {
        $transactionId = trim($transactionId);
        if ($transactionId === '') {
            return 'pending';
        }

        $attempt = StorefrontPaymentAttempt::query()
            ->where('transaction_id', $transactionId)
            ->first();

        if (! $attempt) {
            return 'pending';
        }

        if (
            in_array($attempt->status, ['verified', 'partially_refunded', 'refunded'], true)
            || ($attempt->status === 'manual_review' && $attempt->financial_transaction_id !== null)
        ) {
            return $attempt->status;
        }

        $query = $this->client->transactionStatus($transactionId);
        $gatewayStatus = strtoupper(trim((string) ($query['status'] ?? '')));

        if (in_array($gatewayStatus, ['VALID', 'VALIDATED'], true) && filled($query['val_id'] ?? null)) {
            $this->verifyCallback([
                'tran_id' => $transactionId,
                'val_id' => (string) $query['val_id'],
            ]);

            return (string) ($attempt->fresh()?->status ?? 'pending');
        }

        if (in_array($gatewayStatus, ['FAILED', 'CANCELLED'], true)) {
            $this->markUnsuccessful($transactionId, strtolower($gatewayStatus));

            return (string) (StorefrontPaymentAttempt::query()
                ->where('transaction_id', $transactionId)
                ->value('status') ?? 'pending');
        }

        // PENDING, PROCESSING, NOT_FOUND and unknown provider responses are
        // deliberately non-terminal. A later IPN or status refresh may win.
        return (string) ($attempt->fresh()?->status ?? 'pending');
    }

    public function refreshAttempt(StorefrontPaymentAttempt $attempt): StorefrontPaymentAttempt
    {
        $attempt = StorefrontPaymentAttempt::query()->findOrFail($attempt->id);
        if (in_array($attempt->status, ['verified', 'failed', 'cancelled', 'partially_refunded', 'refunded', 'verification_failed'], true)) {
            return $attempt;
        }

        $query = $this->client->transactionStatus($attempt->transaction_id);
        $gatewayStatus = strtoupper(trim((string) ($query['status'] ?? '')));

        if (in_array($gatewayStatus, ['VALID', 'VALIDATED'], true) && filled($query['val_id'] ?? null)) {
            $this->verifyCallback([
                'tran_id' => $attempt->transaction_id,
                'val_id' => (string) $query['val_id'],
            ]);

            return $attempt->fresh();
        }

        if (in_array($gatewayStatus, ['FAILED', 'CANCELLED'], true)) {
            $this->markUnsuccessful($attempt->transaction_id, strtolower($gatewayStatus));

            return $attempt->fresh();
        }

        if (in_array($gatewayStatus, ['PENDING', 'PROCESSING'], true) && $attempt->status === 'initiating') {
            $attempt->forceFill([
                'status' => 'pending',
                'gateway_status' => $gatewayStatus,
            ])->save();
        }

        return $attempt->fresh();
    }

    public function resolveAttemptManuallyFailed(
        StorefrontPaymentAttempt $attempt,
        string $evidence,
        int $actorId,
    ): StorefrontPaymentAttempt {
        if (mb_strlen(trim($evidence)) < 12) {
            throw new RuntimeException('Provide a meaningful SSLCommerz merchant-portal reference or reconciliation note.');
        }

        $fresh = $attempt->fresh();
        if (! $fresh || ! in_array($fresh->status, ['initiating', 'pending', 'manual_review'], true) || $fresh->financial_transaction_id) {
            throw new RuntimeException('Only an unresolved payment without a posted receipt can be manually marked failed.');
        }

        // A current provider result takes precedence over manual input.
        $query = $this->client->transactionStatus($fresh->transaction_id);
        $gatewayStatus = strtoupper(trim((string) ($query['status'] ?? '')));

        if (in_array($gatewayStatus, ['VALID', 'VALIDATED'], true) && filled($query['val_id'] ?? null)) {
            $this->verifyCallback([
                'tran_id' => $fresh->transaction_id,
                'val_id' => (string) $query['val_id'],
            ]);

            throw new RuntimeException('SSLCommerz reports a valid payment. The payment has been verified; it cannot be marked failed.');
        }

        if (! in_array($gatewayStatus, ['NOT_FOUND', 'FAILED', 'CANCELLED'], true)) {
            throw new RuntimeException('SSLCommerz has not confirmed a failed or missing transaction. Keep this payment unresolved and refresh it later.');
        }

        return DB::transaction(function () use ($fresh, $evidence, $actorId, $gatewayStatus): StorefrontPaymentAttempt {
            $locked = StorefrontPaymentAttempt::query()->lockForUpdate()->findOrFail($fresh->id);
            if (! in_array($locked->status, ['initiating', 'pending', 'manual_review'], true) || $locked->financial_transaction_id) {
                throw new RuntimeException('The payment changed while it was being reconciled. Refresh the payment list.');
            }

            $response = is_array($locked->gateway_response) ? $locked->gateway_response : [];
            $response['manual_resolution'] = [
                'outcome' => 'failed',
                'provider_status_at_resolution' => $gatewayStatus,
                'evidence' => trim($evidence),
                'resolved_by' => $actorId,
                'resolved_at' => now()->toIso8601String(),
            ];

            $locked->forceFill([
                'status' => 'failed',
                'active_order_id' => null,
                'gateway_status' => 'MANUALLY_CONFIRMED_FAILED',
                'gateway_response' => $response,
            ])->save();

            $order = SalesOrder::query()->lockForUpdate()->findOrFail($locked->sales_order_id);
            if ($order->payment_status !== 'paid') {
                $this->restoreOrderAfterUnsuccessfulPayment($order, 'failed');
            }

            return $locked->fresh();
        }, 3);
    }

    public function markUnsuccessful(string $transactionId, string $status): void
    {
        DB::transaction(function () use ($transactionId, $status): void {
            $attempt = StorefrontPaymentAttempt::query()
                ->where('transaction_id', $transactionId)
                ->lockForUpdate()
                ->first();
            if (
                ! $attempt
                || ! in_array($status, ['failed', 'cancelled'], true)
                || ($attempt->status === 'manual_review' && $attempt->financial_transaction_id !== null)
                || in_array($attempt->status, [
                    'verified',
                    'partially_refunded',
                    'refunded',
                    'verification_failed',
                    'failed',
                    'cancelled',
                ], true)
            ) {
                return;
            }

            $attempt->forceFill([
                'status' => $status,
                'active_order_id' => null,
                'gateway_status' => strtoupper($status),
            ])->save();

            $order = SalesOrder::query()->lockForUpdate()->find($attempt->sales_order_id);
            if ($order && $order->payment_status !== 'paid') {
                $this->restoreOrderAfterUnsuccessfulPayment($order, $status);
            }
        }, 3);
    }
}
