<?php

namespace Tests\Feature\Payments;

use App\Models\SalesOrder;
use App\Models\StorefrontPaymentAttempt;
use App\Models\User;
use App\Services\Payments\StorefrontPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class StorefrontPaymentLifecycleTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_fail_or_cancel_callback_cannot_downgrade_terminal_payment_attempts(): void
    {
        $terminalStatuses = [
            'verified',
            'manual_review',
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
