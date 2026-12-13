<?php

namespace Tests\Feature\Payments;

use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\PaymentGatewayConfig;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymentGatewayConfigApiTest extends TestCase
{
    use RefreshDatabase;

    private function paymentAdmin(): User
    {
        $user = User::factory()->create();
        $module = Module::query()->firstOrCreate(['slug' => 'payments'], [
            'name' => 'Payments',
            'description' => 'Payment management.',
            'sort_order' => 50,
            'is_system' => true,
            'is_active' => true,
        ]);

        $view = Permission::query()->firstOrCreate(['slug' => 'system.payments.view'], [
            'module_id' => $module->id,
            'name' => 'View payments',
            'description' => 'View payment records and configuration status.',
        ]);
        $update = Permission::query()->firstOrCreate(['slug' => 'system.payments.update'], [
            'module_id' => $module->id,
            'name' => 'Update payments',
            'description' => 'Update payment configuration.',
        ]);

        $role = Role::query()->create([
            'name' => 'Payment Config Admin',
            'slug' => 'payment-config-'.Str::lower(Str::random(12)),
            'description' => null,
            'is_system' => false,
            'is_active' => true,
        ]);
        $role->permissions()->attach([$view->id, $update->id]);
        $user->roles()->attach($role->id);

        return $user;
    }

    public function test_payment_gateway_config_api_never_returns_merchant_password(): void
    {
        $user = $this->paymentAdmin();

        $this->actingAs($user)->putJson('/api/v1/backend/payments/gateway-config/sslcommerz', [
            'is_enabled' => true,
            'environment' => 'sandbox',
            'store_id' => 'madina-store-123',
            'store_password' => 'super-secret-password',
        ])->assertOk()
            ->assertJsonPath('data.is_enabled', true)
            ->assertJsonPath('data.environment', 'sandbox')
            ->assertJsonPath('data.has_store_password', true)
            ->assertJsonMissingPath('data.store_password');

        $config = PaymentGatewayConfig::query()->where('provider', 'sslcommerz')->firstOrFail();
        $this->assertSame('super-secret-password', $config->credentials['store_password']);
        $this->assertStringNotContainsString('super-secret-password', (string) $config->getRawOriginal('credentials'));

        $this->actingAs($user)->getJson('/api/v1/backend/payments/gateway-config/sslcommerz')
            ->assertOk()
            ->assertJsonPath('data.source', 'admin_managed')
            ->assertJsonPath('data.has_store_id', true)
            ->assertJsonPath('data.has_store_password', true)
            ->assertJsonMissingPath('data.store_password');
    }

    public function test_live_sslcommerz_requires_public_https_origins(): void
    {
        config([
            'app.url' => 'http://localhost:8001',
            'sslcommerz.frontend_url' => 'http://localhost:8000',
        ]);
        $user = $this->paymentAdmin();

        $this->actingAs($user)->putJson('/api/v1/backend/payments/gateway-config/sslcommerz', [
            'is_enabled' => true,
            'environment' => 'live',
            'store_id' => 'madina-live-store',
            'store_password' => 'live-secret',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('environment');

        $this->assertDatabaseMissing('payment_gateway_configs', ['provider' => 'sslcommerz']);
    }

    public function test_live_sslcommerz_can_be_enabled_with_public_https_origins(): void
    {
        config([
            'app.url' => 'https://api.madina.example',
            'sslcommerz.frontend_url' => 'https://shop.madina.example',
        ]);
        $user = $this->paymentAdmin();

        $this->actingAs($user)->putJson('/api/v1/backend/payments/gateway-config/sslcommerz', [
            'is_enabled' => true,
            'environment' => 'live',
            'store_id' => 'madina-live-store',
            'store_password' => 'live-secret',
        ])->assertOk()
            ->assertJsonPath('data.environment', 'live')
            ->assertJsonPath('data.is_enabled', true);
    }

    public function test_sslcommerz_cannot_be_enabled_without_both_merchant_credentials(): void
    {
        // Isolate credential validation from the separate Live HTTPS guard.
        config([
            'app.url' => 'https://api.madina.example',
            'sslcommerz.frontend_url' => 'https://shop.madina.example',
        ]);
        $user = $this->paymentAdmin();

        $this->actingAs($user)->putJson('/api/v1/backend/payments/gateway-config/sslcommerz', [
            'is_enabled' => true,
            'environment' => 'live',
            'store_id' => 'only-store-id',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('store_id');

        $this->assertDatabaseMissing('payment_gateway_configs', ['provider' => 'sslcommerz']);
    }
}
