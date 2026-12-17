<?php

namespace Tests\Feature;

use App\Models\ApiProvider;
use App\Models\MarketingEventOutbox;
use App\Models\SalesOrder;
use App\Models\User;
use App\Services\MarketingEventDeliveryService;
use App\Services\MarketingMeasurementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class MarketingMeasurementTest extends TestCase
{
    use RefreshDatabase;

    private function makeOrder(string $method, string $paymentStatus, array $consent): SalesOrder
    {
        $location = \inventoryTestLocation();

        return SalesOrder::query()->create([
            'order_number' => 'G6-'.Str::upper(Str::random(12)),
            'status' => 'pending',
            'channel' => 'storefront',
            'location_id' => $location->id,
            'customer_name' => 'G6 Measurement Customer',
            'customer_phone' => '01712345678',
            'currency' => 'BDT',
            'subtotal' => '1250.00',
            'discount_total' => '0.00',
            'tax_total' => '0.00',
            'grand_total' => '1250.00',
            'payment_method' => $method,
            'payment_status' => $paymentStatus,
            'marketing_attribution' => [
                'first_touch' => ['utm_source' => 'google', 'utm_campaign' => 'launch'],
                'last_touch' => ['utm_source' => 'facebook', 'fbp' => 'fb.1.123'],
            ],
            'marketing_consent' => $consent,
            'marketing_session_hash' => hash('sha256', 'g6-session'),
            'created_by' => User::factory()->create()->id,
        ]);
    }

    public function test_cod_purchase_creates_one_provider_outbox_event_per_consented_provider(): void
    {
        $order = $this->makeOrder('cash_on_delivery', 'unpaid', ['analytics' => true, 'marketing' => true]);

        $service = app(MarketingMeasurementService::class);
        $service->recordPurchaseIfEligible($order);
        $service->recordPurchaseIfEligible($order->fresh());

        $this->assertNotEmpty($order->fresh()->marketing_event_id);
        $this->assertDatabaseCount('marketing_event_outbox', 2);
        $this->assertDatabaseHas('marketing_event_outbox', [
            'provider' => 'ga4',
            'event_name' => 'purchase',
            'sales_order_id' => $order->id,
            'status' => 'pending',
        ]);
        $this->assertDatabaseHas('marketing_event_outbox', [
            'provider' => 'meta',
            'event_name' => 'purchase',
            'sales_order_id' => $order->id,
            'status' => 'pending',
        ]);
    }

    public function test_scheduled_backfill_recovers_a_consented_cod_order_without_outbox_rows(): void
    {
        $order = $this->makeOrder('cash_on_delivery', 'unpaid', ['analytics' => true, 'marketing' => true]);

        $backfilled = app(MarketingMeasurementService::class)->backfillEligiblePurchases();

        $this->assertSame(1, $backfilled);
        $this->assertNotEmpty($order->fresh()->marketing_event_id);
        $this->assertDatabaseCount('marketing_event_outbox', 2);
    }

    public function test_purchase_is_not_sent_without_its_matching_consent(): void
    {
        $order = $this->makeOrder('cash_on_delivery', 'unpaid', ['analytics' => false, 'marketing' => false]);

        app(MarketingMeasurementService::class)->recordPurchaseIfEligible($order);

        $this->assertNotEmpty($order->fresh()->marketing_event_id);
        $this->assertDatabaseCount('marketing_event_outbox', 0);
    }

    public function test_partial_online_payment_is_not_counted_as_purchase_until_fully_paid(): void
    {
        $order = $this->makeOrder('sslcommerz', 'partially_paid', ['analytics' => true, 'marketing' => true]);

        app(MarketingMeasurementService::class)->recordPurchaseIfEligible($order);
        $this->assertDatabaseCount('marketing_event_outbox', 0);

        $order->forceFill(['payment_status' => 'paid'])->save();
        app(MarketingMeasurementService::class)->recordPurchaseIfEligible($order->fresh());

        $this->assertDatabaseCount('marketing_event_outbox', 2);
    }

    public function test_delivery_retries_are_provider_scoped_and_use_the_stable_event_id(): void
    {
        config([
            'services.marketing.environment' => 'production',
            'services.ga4.measurement_id' => 'G-TEST123',
            'services.ga4.api_secret' => 'secret-test',
        ]);
        Http::fake([
            'www.google-analytics.com/*' => Http::response('', 204),
        ]);

        $order = $this->makeOrder('cash_on_delivery', 'unpaid', ['analytics' => true, 'marketing' => false]);
        app(MarketingMeasurementService::class)->recordPurchaseIfEligible($order);
        $event = MarketingEventOutbox::query()->where('provider', 'ga4')->firstOrFail();

        $summary = app(MarketingEventDeliveryService::class)->processDue();

        $this->assertSame(1, $summary['delivered']);
        $this->assertSame('delivered', $event->fresh()->status);
        $this->assertSame($event->event_id, $event->fresh()->event_id);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'measurement_id=G-TEST123')
            && data_get($request->data(), 'events.0.name') === 'purchase'
            && data_get($request->data(), 'events.0.params.transaction_id') === $order->order_number);
    }

    public function test_confirmed_sales_return_creates_a_deduplicated_refund_event(): void
    {
        $order = $this->makeOrder('cash_on_delivery', 'unpaid', ['analytics' => true, 'marketing' => true]);

        $service = app(MarketingMeasurementService::class);
        $service->recordRefund($order, '250.00', 'SR-RETURN-100');
        $service->recordRefund($order, '250.00', 'SR-RETURN-100');

        $this->assertDatabaseCount('marketing_event_outbox', 2);
        $this->assertDatabaseHas('marketing_event_outbox', [
            'provider' => 'ga4',
            'event_name' => 'refund',
            'value' => '250.00',
        ]);
    }

    public function test_meta_delivery_hashes_contact_fields_and_preserves_the_browser_event_id(): void
    {
        config([
            'services.marketing.environment' => 'production',
            'services.meta.pixel_id' => '123456789',
            'services.meta.access_token' => 'meta-secret',
            'services.meta.test_event_code' => null,
        ]);
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);

        $order = $this->makeOrder('cash_on_delivery', 'unpaid', ['analytics' => false, 'marketing' => true]);
        app(MarketingMeasurementService::class)->recordPurchaseIfEligible($order);
        $event = MarketingEventOutbox::query()->where('provider', 'meta')->firstOrFail();

        $summary = app(MarketingEventDeliveryService::class)->processDue();

        $this->assertSame(1, $summary['delivered']);
        Http::assertSent(function ($request) use ($event, $order): bool {
            $phone = hash('sha256', '8801712345678');
            return str_contains($request->url(), 'graph.facebook.com')
                && data_get($request->data(), 'data.0.event_id') === $event->event_id
                && data_get($request->data(), 'data.0.user_data.ph.0') === $phone
                && data_get($request->data(), 'data.0.custom_data.order_id') === $order->order_number;
        });
    }

    public function test_consent_withdrawal_revokes_only_the_pending_provider_events_for_that_session(): void
    {
        $this->startSession();
        $sessionId = session()->getId();
        $sessionHash = hash('sha256', $sessionId);
        $this->withCookie(config('session.cookie'), $sessionId);
        $order = $this->makeOrder('cash_on_delivery', 'unpaid', ['analytics' => true, 'marketing' => true]);
        $order->forceFill(['marketing_session_hash' => $sessionHash])->save();
        app(MarketingMeasurementService::class)->recordPurchaseIfEligible($order);

        // postJson does not send cookies unless withCredentials() is enabled.
        // The endpoint must receive the same Laravel session that was used
        // when the order's marketing_session_hash was recorded.
        $this->withCredentials()->postJson('/api/v1/storefront/marketing/context', [
            'consent' => [
                'analytics' => true,
                'marketing' => false,
                'updated_at' => now()->toIso8601String(),
                'policy_version' => '2026-12-16',
            ],
            'attribution' => [
                'first_touch' => ['utm_source' => 'google', 'gclid' => 'must-not-persist'],
                'last_touch' => ['utm_source' => 'google', 'fbclid' => 'must-not-persist', 'fbp' => 'must-not-persist'],
            ],
        ])->assertOk()->assertJsonPath('ok', true);

        $this->assertDatabaseHas('marketing_event_outbox', [
            'provider' => 'ga4',
            'sales_order_id' => $order->id,
            'status' => 'pending',
        ]);
        $this->assertDatabaseHas('marketing_event_outbox', [
            'provider' => 'meta',
            'sales_order_id' => $order->id,
            'status' => 'revoked',
        ]);
        $order->refresh();
        $this->assertFalse((bool) data_get($order->marketing_consent, 'marketing'));
        $this->assertArrayNotHasKey('fbp', $order->marketing_attribution['last_touch'] ?? []);
        $metaEvent = MarketingEventOutbox::query()->where('provider', 'meta')->firstOrFail();
        $this->assertArrayNotHasKey('fbp', $metaEvent->attribution['last_touch'] ?? []);
        $context = session('marketing_context');
        $this->assertArrayNotHasKey('gclid', $context['attribution']['first_touch']);
        $this->assertArrayNotHasKey('fbclid', $context['attribution']['last_touch']);
        $this->assertArrayNotHasKey('fbp', $context['attribution']['last_touch']);
    }

    public function test_provider_http_failures_are_logged_for_retry_with_backoff(): void
    {
        config([
            'services.marketing.environment' => 'production',
            'services.ga4.measurement_id' => 'G-TEST123',
            'services.ga4.api_secret' => 'secret-test',
        ]);
        Http::fake(['www.google-analytics.com/*' => Http::response(['error' => 'temporary'], 503)]);

        $order = $this->makeOrder('cash_on_delivery', 'unpaid', ['analytics' => true, 'marketing' => false]);
        app(MarketingMeasurementService::class)->recordPurchaseIfEligible($order);

        $summary = app(MarketingEventDeliveryService::class)->processDue();
        $event = MarketingEventOutbox::query()->where('provider', 'ga4')->firstOrFail();

        $this->assertSame(1, $summary['failed']);
        $this->assertSame('failed', $event->status);
        $this->assertSame(1, $event->attempts);
        $this->assertNotNull($event->next_attempt_at);
        $this->assertNotEmpty($event->last_error);
    }

    public function test_non_production_meta_events_require_test_event_code(): void
    {
        config([
            'services.marketing.environment' => 'staging',
            'services.meta.pixel_id' => '123456',
            'services.meta.access_token' => 'secret-test',
            'services.meta.test_event_code' => null,
        ]);
        $order = $this->makeOrder('cash_on_delivery', 'unpaid', ['analytics' => false, 'marketing' => true]);
        app(MarketingMeasurementService::class)->recordPurchaseIfEligible($order);

        $summary = app(MarketingEventDeliveryService::class)->processDue();

        $this->assertSame(1, $summary['skipped']);
        $this->assertSame('skipped', MarketingEventOutbox::query()->where('provider', 'meta')->firstOrFail()->status);
    }
    public function test_backend_managed_measurement_credentials_override_environment_and_public_config_hides_secrets(): void
    {
        config([
            'services.ga4.measurement_id' => 'G-ENVIRONMENT',
            'services.ga4.api_secret' => 'env-secret',
            'services.meta.pixel_id' => 'ENV-PIXEL',
            'services.marketing.gtm_id' => '',
            'services.google_ads.conversion_id' => '',
            'services.google_ads.purchase_label' => '',
        ]);

        ApiProvider::query()->create([
            'name' => 'Google Analytics 4',
            'slug' => 'google-analytics-4',
            'category' => 'analytics',
            'base_url' => 'https://www.google-analytics.com',
            'auth_type' => 'custom',
            'credentials' => [
                'measurement_id' => 'G-DATABASE',
                'api_secret' => 'database-secret',
            ],
            'config' => [],
            'environment' => 'production',
            'is_active' => true,
        ]);
        ApiProvider::query()->create([
            'name' => 'Meta Conversions API',
            'slug' => 'meta-conversions-api',
            'category' => 'analytics',
            'base_url' => 'https://graph.facebook.com',
            'auth_type' => 'bearer',
            'credentials' => [
                'pixel_id' => 'DB-PIXEL',
                'access_token' => 'database-meta-secret',
            ],
            'config' => [],
            'environment' => 'production',
            'is_active' => true,
        ]);

        $settings = app(\App\Services\MarketingIntegrationSettings::class);
        $this->assertSame('G-DATABASE', $settings->ga4MeasurementId());
        $this->assertSame('database-secret', $settings->ga4ApiSecret());
        $this->assertSame('DB-PIXEL', $settings->metaPixelId());
        $this->assertSame('production', $settings->measurementEnvironment());
        $this->assertSame([
            'gtm_id' => '',
            'ga4_measurement_id' => 'G-DATABASE',
            'google_ads_conversion_id' => '',
            'google_ads_purchase_label' => '',
            'meta_pixel_id' => 'DB-PIXEL',
        ], $settings->publicConfig());
        $this->assertArrayNotHasKey('api_secret', $settings->publicConfig());
        $this->assertArrayNotHasKey('access_token', $settings->publicConfig());
    }


}
