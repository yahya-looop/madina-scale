<?php

namespace Tests\Feature\Payments;

use App\Services\Payments\SslCommerzClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SslCommerzClientTest extends TestCase
{
    public function test_sandbox_session_uses_v4_endpoint_and_server_credentials(): void
    {
        config()->set('sslcommerz.store_id', 'sandbox-store');
        config()->set('sslcommerz.store_password', 'sandbox-secret');
        config()->set('sslcommerz.mode', 'sandbox');
        Http::fake([
            'https://sandbox.sslcommerz.com/gwprocess/v4/api.php' => Http::response([
                'status' => 'SUCCESS',
                'GatewayPageURL' => 'https://sandbox.sslcommerz.com/gwprocess/test',
                'sessionkey' => 'session-test',
            ]),
        ]);

        $response = app(SslCommerzClient::class)->createSession([
            'total_amount' => '100.00',
            'currency' => 'BDT',
            'tran_id' => 'MS-TEST-001',
        ]);

        $this->assertSame('SUCCESS', $response['status']);
        Http::assertSent(fn (Request $request): bool =>
            $request->url() === 'https://sandbox.sslcommerz.com/gwprocess/v4/api.php'
            && str_contains($request->body(), 'store_id=sandbox-store')
            && str_contains($request->body(), 'store_passwd=sandbox-secret')
        );
    }

    public function test_live_mode_uses_securepay_host_for_validation(): void
    {
        config()->set('sslcommerz.store_id', 'live-store');
        config()->set('sslcommerz.store_password', 'live-secret');
        config()->set('sslcommerz.mode', 'live');
        Http::fake([
            'https://securepay.sslcommerz.com/validator/api/validationserverAPI.php*' => Http::response([
                'status' => 'VALID',
                'tran_id' => 'MS-TEST-002',
                'amount' => '250.00',
                'currency_type' => 'BDT',
            ]),
        ]);

        $response = app(SslCommerzClient::class)->validate('validation-id');

        $this->assertSame('VALID', $response['status']);
        Http::assertSent(fn (Request $request): bool =>
            str_starts_with($request->url(), 'https://securepay.sslcommerz.com/validator/api/validationserverAPI.php')
            && str_contains($request->url(), 'store_id=live-store')
        );
    }

    public function test_transaction_query_uses_server_side_merchant_credentials(): void
    {
        config()->set('sslcommerz.store_id', 'sandbox-store');
        config()->set('sslcommerz.store_password', 'sandbox-secret');
        config()->set('sslcommerz.mode', 'sandbox');
        Http::fake([
            'https://sandbox.sslcommerz.com/validator/api/merchantTransIDvalidationAPI.php*' => Http::response([
                'status' => 'PENDING',
                'tran_id' => 'MS-TEST-003',
            ]),
        ]);

        $response = app(SslCommerzClient::class)->transactionStatus('MS-TEST-003');

        $this->assertSame('PENDING', $response['status']);
        Http::assertSent(fn (Request $request): bool =>
            str_starts_with($request->url(), 'https://sandbox.sslcommerz.com/validator/api/merchantTransIDvalidationAPI.php')
            && str_contains($request->url(), 'tran_id=MS-TEST-003')
            && str_contains($request->url(), 'store_id=sandbox-store')
        );
    }


    public function test_transaction_query_normalizes_the_v4_element_array_and_prefers_a_successful_transaction(): void
    {
        config()->set('sslcommerz.store_id', 'sandbox-store');
        config()->set('sslcommerz.store_password', 'sandbox-secret');
        config()->set('sslcommerz.mode', 'sandbox');
        Http::fake([
            'https://sandbox.sslcommerz.com/validator/api/merchantTransIDvalidationAPI.php*' => Http::response([
                'APIConnect' => 'DONE',
                'no_of_trans_found' => 2,
                'element' => [
                    [
                        'tran_id' => 'MS-TEST-004',
                        'status' => 'FAILED',
                        'val_id' => '',
                    ],
                    [
                        'tran_id' => 'MS-TEST-004',
                        'status' => 'VALIDATED',
                        'val_id' => 'validation-success',
                        'amount' => '250.00',
                        'currency_type' => 'BDT',
                    ],
                ],
            ]),
        ]);

        $response = app(SslCommerzClient::class)->transactionStatus('MS-TEST-004');

        $this->assertSame('VALIDATED', $response['status']);
        $this->assertSame('validation-success', $response['val_id']);
        $this->assertSame('MS-TEST-004', $response['tran_id']);
        $this->assertSame(2, $response['no_of_trans_found']);
    }

    public function test_refund_initiation_sends_the_required_refund_transaction_id(): void
    {
        config()->set('sslcommerz.store_id', 'sandbox-store');
        config()->set('sslcommerz.store_password', 'sandbox-secret');
        config()->set('sslcommerz.mode', 'sandbox');
        Http::fake([
            'https://sandbox.sslcommerz.com/validator/api/merchantTransIDvalidationAPI.php*' => Http::response([
                'APIConnect' => 'DONE',
                'status' => 'success',
                'refund_ref_id' => 'REFUND-PROVIDER-001',
            ]),
        ]);

        $response = app(SslCommerzClient::class)->initiateRefund(
            'BANK-TRANSACTION-001',
            '50.00',
            'Customer return',
            'MSRF260101ABC12345',
        );

        $this->assertSame('success', $response['status']);
        Http::assertSent(function (Request $request): bool {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return str_starts_with($request->url(), 'https://sandbox.sslcommerz.com/validator/api/merchantTransIDvalidationAPI.php')
                && ($query['bank_tran_id'] ?? null) === 'BANK-TRANSACTION-001'
                && ($query['refund_trans_id'] ?? null) === 'MSRF260101ABC12345'
                && ($query['refund_amount'] ?? null) === '50.00'
                && ($query['store_id'] ?? null) === 'sandbox-store';
        });
    }

}
