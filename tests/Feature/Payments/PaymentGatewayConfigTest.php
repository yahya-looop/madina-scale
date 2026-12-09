<?php

namespace Tests\Feature\Payments;

use App\Models\PaymentGatewayConfig;
use App\Services\Payments\SslCommerzClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\Request;
use Tests\TestCase;

class PaymentGatewayConfigTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_managed_sslcommerz_credentials_override_environment_fallback(): void
    {
        config([
            'sslcommerz.store_id' => 'legacy-store',
            'sslcommerz.store_password' => 'legacy-password',
            'sslcommerz.mode' => 'sandbox',
        ]);

        PaymentGatewayConfig::query()->create([
            'provider' => 'sslcommerz',
            'is_enabled' => true,
            'environment' => 'live',
            'credentials' => [
                'store_id' => 'managed-store',
                'store_password' => 'managed-password',
            ],
        ]);

        Http::fake([
            'https://securepay.sslcommerz.com/gwprocess/v4/api.php' => Http::response([
                'status' => 'SUCCESS',
                'GatewayPageURL' => 'https://securepay.sslcommerz.com/test',
                'sessionkey' => 'managed-session',
            ]),
        ]);

        $response = app(SslCommerzClient::class)->createSession([
            'total_amount' => '100.00',
            'currency' => 'BDT',
            'tran_id' => 'MS-MANAGED-001',
        ]);

        $this->assertSame('SUCCESS', $response['status']);
        Http::assertSent(fn (Request $request): bool =>
            $request->url() === 'https://securepay.sslcommerz.com/gwprocess/v4/api.php'
            && str_contains($request->body(), 'store_id=managed-store')
            && str_contains($request->body(), 'store_passwd=managed-password')
            && ! str_contains($request->body(), 'legacy-store')
        );
    }

    public function test_disabled_admin_managed_sslcommerz_config_overrides_enabled_environment_fallback(): void
    {
        config([
            'sslcommerz.store_id' => 'legacy-store',
            'sslcommerz.store_password' => 'legacy-password',
            'sslcommerz.mode' => 'sandbox',
        ]);

        PaymentGatewayConfig::query()->create([
            'provider' => 'sslcommerz',
            'is_enabled' => false,
            'environment' => 'sandbox',
            'credentials' => [
                'store_id' => 'managed-store',
                'store_password' => 'managed-password',
            ],
        ]);

        $this->assertFalse(app(SslCommerzClient::class)->configured());
    }
}
