<?php

namespace Tests\Feature\Payments;

use App\Models\FinancialTransaction;
use App\Models\Customer;
use App\Models\SalesOrder;
use App\Models\StorefrontPaymentRefund;
use App\Models\StorefrontPaymentAttempt;
use App\Models\User;
use App\Services\FinancialLedgerService;
use App\Services\Payments\StorefrontPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class StorefrontPaymentLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private User $refundActor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->refundActor = User::factory()->create();
    }

    private function makeOrder(string $grandTotal = '100.00'): SalesOrder
    {
        $location = \inventoryTestLocation();

        return SalesOrder::query()->create([
            'order_number' => 'PAY-'.Str::upper(Str::random(12)),
            'status' => 'pending',
            'channel' => 'storefront',
            'location_id' => $location->id,
            'customer_name' => 'Payment Test Customer',
            'customer_phone' => '01711111111',
            'currency' => 'BDT',
            'subtotal' => $grandTotal,
            'discount_total' => '0.00',
            'tax_total' => '0.00',
            'grand_total' => $grandTotal,
            'payment_method' => 'sslcommerz',
            'payment_status' => 'pending',
            'created_by' => User::factory()->create()->id,
        ]);
    }

    private function makeAttempt(SalesOrder $order, string $status, string $suffix): StorefrontPaymentAttempt
    {
        return StorefrontPaymentAttempt::query()->create([
            'sales_order_id' => $order->id,
            'active_order_id' => in_array($status, ['initiating', 'pending'], true) ? $order->id : null,
            'provider' => 'sslcommerz',
            'transaction_id' => 'MS-PAY-'.$suffix,
            'amount' => '100.00',
            'currency' => 'BDT',
            'status' => $status,
        ]);
    }


    private function makeRefundableAttempt(string $suffix, string $status = 'verified'): StorefrontPaymentAttempt
    {
        $order = $this->makeOrder();
        $attempt = $this->makeAttempt($order, $status, $suffix);
        $attempt->forceFill(['gateway_reference' => 'BANK-TRAN-'.$suffix])->save();

        return $attempt->fresh();
    }

    public function test_duplicate_refund_request_with_the_same_idempotency_key_does_not_call_sslcommerz_twice(): void
    {
        config([
            'sslcommerz.store_id' => 'sandbox-store',
            'sslcommerz.store_password' => 'sandbox-secret',
            'sslcommerz.mode' => 'sandbox',
        ]);
        Http::fake([
            'https://sandbox.sslcommerz.com/validator/api/merchantTransIDvalidationAPI.php*' => Http::response([
                'status' => 'processing',
                'refund_ref_id' => 'REFUND-PROVIDER-IDEMPOTENT',
            ]),
        ]);

        $attempt = $this->makeRefundableAttempt('IDEMPOTENT01');
        $service = app(StorefrontPaymentService::class);
        $first = $service->requestRefund($attempt, '30.00', 'Duplicate click protection', $this->refundActor->id, 'REFUND-REQUEST-IDEMPOTENCY-01');
        $replay = $service->requestRefund($attempt, '30.00', 'Duplicate click protection', $this->refundActor->id, 'REFUND-REQUEST-IDEMPOTENCY-01');

        $this->assertSame($first->id, $replay->id);
        $this->assertSame('pending', $replay->status);
        $this->assertDatabaseCount('storefront_payment_refunds', 1);
        Http::assertSentCount(1);
    }

    public function test_refund_idempotency_key_cannot_be_reused_with_a_changed_amount(): void
    {
        config([
            'sslcommerz.store_id' => 'sandbox-store',
            'sslcommerz.store_password' => 'sandbox-secret',
            'sslcommerz.mode' => 'sandbox',
        ]);
        Http::fake([
            'https://sandbox.sslcommerz.com/validator/api/merchantTransIDvalidationAPI.php*' => Http::response([
                'status' => 'processing',
                'refund_ref_id' => 'REFUND-PROVIDER-IDEMPOTENT-CHANGE',
            ]),
        ]);

        $attempt = $this->makeRefundableAttempt('IDEMPOTENT02');
        $service = app(StorefrontPaymentService::class);
        $service->requestRefund($attempt, '30.00', 'Idempotency payload check', $this->refundActor->id, 'REFUND-REQUEST-IDEMPOTENCY-02');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('already used with a different request');
        $service->requestRefund($attempt, '31.00', 'Idempotency payload check', $this->refundActor->id, 'REFUND-REQUEST-IDEMPOTENCY-02');
    }

    public function test_refund_rechecks_payment_eligibility_after_locking_the_attempt(): void
    {
        $attempt = $this->makeRefundableAttempt('LOCKED01', 'verified');
        StorefrontPaymentAttempt::query()->whereKey($attempt->id)->update(['status' => 'failed']);
        Http::fake();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Only a verified or manually reviewed SSLCommerz payment');
        app(StorefrontPaymentService::class)->requestRefund(
            $attempt,
            '20.00',
            'Stale model must not authorize a refund',
            $this->refundActor->id,
        );
    }

    public function test_refund_timeout_is_kept_in_manual_review_and_reserves_the_amount(): void
    {
        config([
            'sslcommerz.store_id' => 'sandbox-store',
            'sslcommerz.store_password' => 'sandbox-secret',
            'sslcommerz.mode' => 'sandbox',
        ]);
        Http::fake(function (): never {
            throw new ConnectionException('simulated gateway timeout');
        });

        $attempt = $this->makeRefundableAttempt('TIMEOUT01');
        $refund = app(StorefrontPaymentService::class)->requestRefund(
            $attempt,
            '60.00',
            'Customer return',
            $this->refundActor->id,
        );

        $this->assertSame('manual_review', $refund->status);
        $this->assertSame('unknown', $refund->provider_response['outcome'] ?? null);
        $this->assertDatabaseHas('storefront_payment_refunds', [
            'id' => $refund->id,
            'status' => 'manual_review',
            'amount' => '60.00',
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('An unresolved refund request already exists');
        app(StorefrontPaymentService::class)->requestRefund(
            $attempt,
            '50.00',
            'Second attempt must be blocked',
            $this->refundActor->id,
        );
    }

    public function test_only_an_explicit_provider_failure_releases_the_reserved_refund_amount(): void
    {
        config([
            'sslcommerz.store_id' => 'sandbox-store',
            'sslcommerz.store_password' => 'sandbox-secret',
            'sslcommerz.mode' => 'sandbox',
        ]);
        Http::fake([
            'https://sandbox.sslcommerz.com/validator/api/merchantTransIDvalidationAPI.php*' => Http::sequence()
                ->push([
                    'status' => 'failed',
                    'errorReason' => 'Provider rejected refund',
                ])
                ->push([
                    'status' => 'processing',
                    'refund_ref_id' => 'REFUND-PROVIDER-RETRY',
                ]),
        ]);

        $attempt = $this->makeRefundableAttempt('EXPLICITFAIL');
        $failed = app(StorefrontPaymentService::class)->requestRefund(
            $attempt,
            '100.00',
            'Rejected refund',
            $this->refundActor->id,
        );
        $this->assertSame('failed', $failed->status);

        Http::fake([
            'https://sandbox.sslcommerz.com/validator/api/merchantTransIDvalidationAPI.php*' => Http::response([
                'status' => 'processing',
                'refund_ref_id' => 'REFUND-PROVIDER-RETRY',
            ]),
        ]);
        $retry = app(StorefrontPaymentService::class)->requestRefund(
            $attempt,
            '100.00',
            'Retry after confirmed rejection',
            $this->refundActor->id,
        );

        $this->assertSame('pending', $retry->status);
        $this->assertSame('REFUND-PROVIDER-RETRY', $retry->provider_reference);
    }

    public function test_manual_failure_reconciliation_releases_an_ambiguous_refund_reservation_with_evidence(): void
    {
        config([
            'sslcommerz.store_id' => 'sandbox-store',
            'sslcommerz.store_password' => 'sandbox-secret',
            'sslcommerz.mode' => 'sandbox',
        ]);
        $requestCount = 0;
        Http::fake(function () use (&$requestCount) {
            if ($requestCount++ === 0) {
                throw new ConnectionException('simulated gateway timeout');
            }

            return Http::response([
                'status' => 'processing',
                'refund_ref_id' => 'REFUND-AFTER-MANUAL-RECON',
            ]);
        });

        $attempt = $this->makeRefundableAttempt('MANUALFAIL');
        $service = app(StorefrontPaymentService::class);
        $ambiguous = $service->requestRefund($attempt, '60.00', 'Unknown refund outcome', $this->refundActor->id);

        $resolved = $service->resolveRefundManually(
            $ambiguous,
            'failed',
            'Merchant portal confirms no refund was processed; case REF-1001.',
            $this->refundActor->id,
        );

        $this->assertSame('failed', $resolved->status);
        $this->assertSame('manual', $resolved->resolution_type);
        $this->assertSame($this->refundActor->id, $resolved->resolved_by);
        $this->assertNotNull($resolved->resolved_at);

        Http::fake([
            'https://sandbox.sslcommerz.com/validator/api/merchantTransIDvalidationAPI.php*' => Http::response([
                'status' => 'processing',
                'refund_ref_id' => 'REFUND-AFTER-MANUAL-RECON',
            ]),
        ]);
        $newRequest = $service->requestRefund($attempt, '100.00', 'New request after confirmed failure', $this->refundActor->id);
        $this->assertSame('pending', $newRequest->status);
    }

    public function test_manual_refunded_reconciliation_posts_finance_entry_and_records_evidence(): void
    {
        $attempt = $this->makeRefundableAttempt('MANUALREFUND', 'manual_review');
        $actor = User::factory()->create();
        $refund = StorefrontPaymentRefund::query()->create([
            'payment_attempt_id' => $attempt->id,
            'refund_reference' => 'MSRFMANUALREFUND01',
            'amount' => '25.00',
            'remarks' => 'Timed out initiation',
            'status' => 'manual_review',
        ]);

        $ledger = \Mockery::mock(FinancialLedgerService::class);
        $ledger->shouldReceive('recordCustomerRefund')
            ->once()
            ->withArgs(fn (array $payload): bool =>
                $payload['idempotency_key'] === 'SSL-REFUND-MSRFMANUALREFUND01'
                && $payload['amount'] === '25.00'
            )
            ->andReturn(new FinancialTransaction());
        $this->app->instance(FinancialLedgerService::class, $ledger);

        $resolved = app(StorefrontPaymentService::class)->resolveRefundManually(
            $refund,
            'refunded',
            'Merchant portal confirms completed refund, refund ref R-20261212-1001.',
            $actor->id,
            'R-20261212-1001',
        );

        $this->assertSame('refunded', $resolved->status);
        $this->assertSame('manual', $resolved->resolution_type);
        $this->assertSame('R-20261212-1001', $resolved->provider_reference);
        $this->assertSame($actor->id, $resolved->resolved_by);
        $this->assertSame('partially_refunded', $attempt->fresh()->status);
    }

    public function test_unknown_or_cancelled_provider_refund_response_requires_manual_review(): void
    {
        config([
            'sslcommerz.store_id' => 'sandbox-store',
            'sslcommerz.store_password' => 'sandbox-secret',
            'sslcommerz.mode' => 'sandbox',
        ]);
        Http::fake([
            'https://sandbox.sslcommerz.com/validator/api/merchantTransIDvalidationAPI.php*' => Http::response([
                'status' => 'cancelled',
                'refund_ref_id' => 'REFUND-PROVIDER-CANCELLED',
            ]),
        ]);

        $attempt = $this->makeRefundableAttempt('UNKNOWN01');
        $refund = app(StorefrontPaymentService::class)->requestRefund(
            $attempt,
            '100.00',
            'Ambiguous provider state',
            $this->refundActor->id,
        );

        $this->assertSame('manual_review', $refund->status);
        $this->assertSame('REFUND-PROVIDER-CANCELLED', $refund->provider_reference);
    }

    public function test_provider_acceptance_without_a_queryable_refund_reference_requires_manual_review(): void
    {
        config([
            'sslcommerz.store_id' => 'sandbox-store',
            'sslcommerz.store_password' => 'sandbox-secret',
            'sslcommerz.mode' => 'sandbox',
        ]);
        Http::fake([
            'https://sandbox.sslcommerz.com/validator/api/merchantTransIDvalidationAPI.php*' => Http::response([
                'status' => 'success',
            ]),
        ]);

        $attempt = $this->makeRefundableAttempt('NOREF01');
        $refund = app(StorefrontPaymentService::class)->requestRefund(
            $attempt,
            '100.00',
            'Accepted without provider reference',
            $this->refundActor->id,
        );

        $this->assertSame('manual_review', $refund->status);
        $this->assertNull($refund->provider_reference);
    }

    public function test_stale_provider_processing_response_cannot_downgrade_a_confirmed_refund(): void
    {
        config([
            'sslcommerz.store_id' => 'sandbox-store',
            'sslcommerz.store_password' => 'sandbox-secret',
            'sslcommerz.mode' => 'sandbox',
        ]);
        Http::fake([
            'https://sandbox.sslcommerz.com/validator/api/merchantTransIDvalidationAPI.php*' => Http::response([
                'status' => 'processing',
                'refund_ref_id' => 'REFUND-PROVIDER-STALE',
            ]),
        ]);

        $attempt = $this->makeRefundableAttempt('STALE01', 'partially_refunded');
        $refund = StorefrontPaymentRefund::query()->create([
            'payment_attempt_id' => $attempt->id,
            'refund_reference' => 'MSRFSTALE0001',
            'amount' => '25.00',
            'remarks' => 'Already confirmed',
            'status' => 'refunded',
            'provider_reference' => 'REFUND-PROVIDER-STALE',
            'processed_at' => now(),
        ]);

        $updated = app(StorefrontPaymentService::class)->refreshRefund($refund);

        $this->assertSame('refunded', $updated->status);
        $this->assertSame('partially_refunded', $attempt->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_confirmed_refund_posts_the_finance_ledger_once_even_when_refresh_is_replayed(): void
    {
        config([
            'sslcommerz.store_id' => 'sandbox-store',
            'sslcommerz.store_password' => 'sandbox-secret',
            'sslcommerz.mode' => 'sandbox',
        ]);

        $attempt = $this->makeRefundableAttempt('LEDGER01', 'verified');
        $refund = StorefrontPaymentRefund::query()->create([
            'payment_attempt_id' => $attempt->id,
            'refund_reference' => 'MSRFLEDGER0001',
            'amount' => '25.00',
            'remarks' => 'Verified partial refund',
            'status' => 'pending',
            'provider_reference' => 'REFUND-PROVIDER-LEDGER',
        ]);

        Http::fake([
            'https://sandbox.sslcommerz.com/validator/api/merchantTransIDvalidationAPI.php*' => Http::response([
                'status' => 'refunded',
                'refund_ref_id' => 'REFUND-PROVIDER-LEDGER',
            ]),
        ]);

        $ledger = \Mockery::mock(FinancialLedgerService::class);
        $ledger->shouldReceive('recordCustomerRefund')
            ->once()
            ->withArgs(fn (array $payload): bool =>
                $payload['idempotency_key'] === 'SSL-REFUND-MSRFLEDGER0001'
                && $payload['amount'] === '25.00'
            )
            ->andReturn(new FinancialTransaction());
        $this->app->instance(FinancialLedgerService::class, $ledger);

        $payments = app(StorefrontPaymentService::class);
        $first = $payments->refreshRefund($refund);
        $second = $payments->refreshRefund($first);

        $this->assertSame('refunded', $first->status);
        $this->assertSame('refunded', $second->status);
        $this->assertSame('partially_refunded', $attempt->fresh()->status);
        Http::assertSentCount(1);
    }

    public function test_invalid_provider_validation_does_not_mutate_a_pending_payment_attempt(): void
    {
        config([
            'sslcommerz.store_id' => 'sandbox-store',
            'sslcommerz.store_password' => 'sandbox-secret',
            'sslcommerz.mode' => 'sandbox',
        ]);

        Http::fake([
            'https://sandbox.sslcommerz.com/validator/api/validationserverAPI.php*' => Http::response([
                'status' => 'FAILED',
                'tran_id' => 'MS-PAY-INVALID01',
                'amount' => '100.00',
                'currency_type' => 'BDT',
            ]),
        ]);

        $order = $this->makeOrder();
        $attempt = $this->makeAttempt($order, 'pending', 'INVALID01');

        $accepted = app(StorefrontPaymentService::class)->verifyCallback([
            'tran_id' => $attempt->transaction_id,
            'val_id' => 'invalid-validation-id',
        ]);

        $this->assertFalse($accepted);
        $this->assertSame('pending', $attempt->fresh()->status);
        $this->assertNull($attempt->fresh()->financial_transaction_id);
        $this->assertSame('pending', $order->fresh()->payment_status);
    }

    public function test_delayed_success_callback_can_verify_a_session_timeout_attempt_without_a_receipt(): void
    {
        Http::fake([
            'https://sandbox.sslcommerz.com/validator/api/validationserverAPI.php*' => Http::response([
                'status' => 'VALID',
                'tran_id' => 'MS-PAY-DELAYEDSUCCESS',
                'currency_type' => 'BDT',
                'amount' => '100.00',
                'bank_tran_id' => 'BANK-DELAYED-SUCCESS-01',
                'store_amount' => '98.00',
                'risk_level' => '0',
            ]),
        ]);
        config([
            'sslcommerz.store_id' => 'sandbox-store',
            'sslcommerz.store_password' => 'sandbox-secret',
            'sslcommerz.mode' => 'sandbox',
        ]);

        $customer = Customer::query()->create([
            'customer_code' => 'PAYCUS-'.Str::upper(Str::random(8)),
            'name' => 'Delayed Payment Customer',
            'status' => 'active',
        ]);
        $order = $this->makeOrder();
        $order->forceFill(['customer_id' => $customer->id])->save();
        $attempt = $this->makeAttempt($order, 'manual_review', 'DELAYEDSUCCESS');
        $attempt->forceFill(['active_order_id' => $order->id])->save();

        $accepted = app(StorefrontPaymentService::class)->verifyCallback([
            'tran_id' => $attempt->transaction_id,
            'val_id' => 'VALIDATION-DELAYED-SUCCESS',
        ]);

        $attempt->refresh();
        $order->refresh();

        $this->assertTrue($accepted);
        $this->assertSame('verified', $attempt->status);
        $this->assertNotNull($attempt->financial_transaction_id);
        $this->assertSame('paid', $order->payment_status);
        $this->assertDatabaseHas('payment_allocations', [
            'financial_transaction_id' => $attempt->financial_transaction_id,
            'sales_order_id' => $order->id,
            'amount' => '100.00',
        ]);
    }

    public function test_unverified_browser_fail_return_does_not_mark_payment_failed(): void
    {
        config([
            'sslcommerz.store_id' => 'sandbox-store',
            'sslcommerz.store_password' => 'sandbox-secret',
            'sslcommerz.mode' => 'sandbox',
        ]);

        Http::fake([
            'https://sandbox.sslcommerz.com/validator/api/merchantTransIDvalidationAPI.php*' => Http::response([
                'status' => 'PENDING',
                'tran_id' => 'MS-PAY-UNVERIFIEDRETURN',
            ]),
        ]);

        $order = $this->makeOrder();
        $attempt = $this->makeAttempt($order, 'pending', 'UNVERIFIEDRETURN');

        $response = $this->post('/api/v1/webhooks/payments/sslcommerz/fail', [
            'tran_id' => $attempt->transaction_id,
        ]);

        $response->assertRedirect();
        $this->assertSame('pending', $attempt->fresh()->status);
        $this->assertSame('pending', $order->fresh()->payment_status);
        $this->assertNull($attempt->fresh()->financial_transaction_id);
    }

    public function test_provider_confirmed_cancel_return_marks_attempt_cancelled(): void
    {
        config([
            'sslcommerz.store_id' => 'sandbox-store',
            'sslcommerz.store_password' => 'sandbox-secret',
            'sslcommerz.mode' => 'sandbox',
        ]);

        Http::fake([
            'https://sandbox.sslcommerz.com/validator/api/merchantTransIDvalidationAPI.php*' => Http::response([
                'status' => 'CANCELLED',
                'tran_id' => 'MS-PAY-CONFIRMEDCANCEL',
            ]),
        ]);

        $order = $this->makeOrder();
        $attempt = $this->makeAttempt($order, 'pending', 'CONFIRMEDCANCEL');

        $this->post('/api/v1/webhooks/payments/sslcommerz/cancel', [
            'tran_id' => $attempt->transaction_id,
        ])->assertRedirect();

        $this->assertSame('cancelled', $attempt->fresh()->status);
        $this->assertSame('cancelled', $order->fresh()->payment_status);
    }

    public function test_ambiguous_session_creation_can_be_reconciled_without_opening_a_duplicate_payment(): void
    {
        config([
            'sslcommerz.store_id' => 'sandbox-store',
            'sslcommerz.store_password' => 'sandbox-secret',
            'sslcommerz.mode' => 'sandbox',
        ]);

        $requestCount = 0;
        Http::fake(function () use (&$requestCount) {
            if ($requestCount++ === 0) {
                throw new ConnectionException('simulated session timeout');
            }

            return Http::response([
                'status' => 'NOT_FOUND',
                'no_of_trans_found' => 0,
            ]);
        });

        $order = $this->makeOrder();
        try {
            app(StorefrontPaymentService::class)->initiate($order);
            $this->fail('Expected the session timeout to be treated as an unknown outcome.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('outcome is unknown', $exception->getMessage());
        }

        $attempt = StorefrontPaymentAttempt::query()->where('sales_order_id', $order->id)->firstOrFail();
        $this->assertSame('manual_review', $attempt->status);
        $this->assertSame('SESSION_OUTCOME_UNKNOWN', $attempt->gateway_status);
        $this->assertSame($order->id, $attempt->active_order_id);

        $resolved = app(StorefrontPaymentService::class)->resolveAttemptManuallyFailed(
            $attempt,
            'SSLCommerz portal confirms transaction MS was not created; case PORTAL-2026-101.',
            $this->refundActor->id,
        );

        $this->assertSame('failed', $resolved->status);
        $this->assertNull($resolved->active_order_id);
        $this->assertSame('MANUALLY_CONFIRMED_FAILED', $resolved->gateway_status);
        $this->assertSame('failed', $order->fresh()->payment_status);
        $this->assertSame($this->refundActor->id, $resolved->gateway_response['manual_resolution']['resolved_by']);
    }

    public function test_fail_or_cancel_callback_cannot_downgrade_terminal_payment_attempts(): void
    {
        $terminalStatuses = [
            'verified',
            'partially_refunded',
            'refunded',
            'verification_failed',
        ];

        foreach ($terminalStatuses as $index => $status) {
            $order = $this->makeOrder();
            $attempt = $this->makeAttempt($order, $status, 'TERM'.$index);

            app(StorefrontPaymentService::class)->markUnsuccessful(
                $attempt->transaction_id,
                'failed',
            );

            $this->assertSame(
                $status,
                $attempt->fresh()->status,
                "A fail callback must not downgrade a {$status} payment attempt.",
            );

            app(StorefrontPaymentService::class)->markUnsuccessful(
                $attempt->transaction_id,
                'cancelled',
            );

            $this->assertSame(
                $status,
                $attempt->fresh()->status,
                "A cancel callback must not downgrade a {$status} payment attempt.",
            );
        }
    }

    public function test_risk_review_payment_with_a_posted_receipt_cannot_be_marked_failed_by_a_return(): void
    {
        $customer = Customer::query()->create([
            'customer_code' => 'PAYCUS-'.Str::upper(Str::random(8)),
            'name' => 'Risk Review Customer',
            'status' => 'active',
        ]);
        $order = $this->makeOrder();
        $order->forceFill(['customer_id' => $customer->id])->save();
        $clearing = \App\Models\FinancialAccount::query()->where('code', '1030')->firstOrFail();

        $receipt = app(FinancialLedgerService::class)->recordTransaction([
            'idempotency_key' => 'SSL-RISK-RECEIPT-'.Str::upper(Str::random(8)),
            'transaction_date' => now()->toDateString(),
            'amount' => '100.00',
            'payment_method' => 'card',
            'cash_account_id' => $clearing->id,
            'customer_id' => $customer->id,
            'reference' => 'BANK-RISK-REVIEW-01',
            'description' => 'Verified risk-reviewed payment',
            'location_id' => $order->location_id,
            'type' => 'customer_receipt',
        ], null);

        $attempt = $this->makeAttempt($order, 'manual_review', 'RISKRECEIPT');
        $attempt->forceFill(['financial_transaction_id' => $receipt->id])->save();

        app(StorefrontPaymentService::class)->markUnsuccessful($attempt->transaction_id, 'failed');

        $this->assertSame('manual_review', $attempt->fresh()->status);
        $this->assertSame($receipt->id, $attempt->fresh()->financial_transaction_id);
    }

    public function test_sslcommerz_rejects_order_totals_below_the_provider_minimum(): void
    {
        config([
            'sslcommerz.store_id' => 'sandbox-store',
            'sslcommerz.store_password' => 'sandbox-secret',
            'sslcommerz.mode' => 'sandbox',
        ]);

        $order = $this->makeOrder('9.99');

        try {
            app(StorefrontPaymentService::class)->initiate($order);
            $this->fail('Expected the provider minimum amount validation to reject this order.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('at least ৳10.00', $exception->getMessage());
        }

        $this->assertDatabaseCount('storefront_payment_attempts', 0);
    }
}