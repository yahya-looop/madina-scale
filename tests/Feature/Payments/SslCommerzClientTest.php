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
}
