<?php

namespace App\Services;

use App\Models\ApiProvider;

class MarketingIntegrationSettings
{
    /**
     * Read an enabled provider's encrypted credentials/configuration.
     *
     * Provider slugs are stable integration identifiers:
     * google-tag-manager, google-analytics-4, google-ads, meta-conversions-api.
     *
     * @return array<string, mixed>
     */
    private function provider(string $slug): array
    {
        $provider = ApiProvider::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->first();

        if (! $provider) {
            return [];
        }

        return [
            'credentials' => is_array($provider->credentials) ? $provider->credentials : [],
            'config' => is_array($provider->config) ? $provider->config : [],
            'environment' => $provider->environment,
        ];
    }

    private function value(string $slug, string $key, mixed $fallback = null): mixed
    {
        $provider = $this->provider($slug);

        return data_get($provider, "credentials.{$key}")
            ?: data_get($provider, "config.{$key}")
            ?: $fallback;
    }

    public function gtmId(): string
    {
        return (string) $this->value('google-tag-manager', 'container_id', config('services.marketing.gtm_id', ''));
    }

    public function ga4MeasurementId(): string
    {
        return (string) $this->value('google-analytics-4', 'measurement_id', config('services.ga4.measurement_id', ''));
    }

    public function ga4ApiSecret(): string
    {
        return (string) $this->value('google-analytics-4', 'api_secret', config('services.ga4.api_secret', ''));
    }

    public function googleAdsConversionId(): string
    {
        return (string) $this->value('google-ads', 'conversion_id', config('services.google_ads.conversion_id', ''));
    }

    public function googleAdsPurchaseLabel(): string
    {
        return (string) $this->value('google-ads', 'purchase_label', config('services.google_ads.purchase_label', ''));
    }

    public function metaPixelId(): string
    {
        return (string) $this->value('meta-conversions-api', 'pixel_id', config('services.meta.pixel_id', ''));
    }

    public function metaAccessToken(): string
    {
        return (string) $this->value('meta-conversions-api', 'access_token', config('services.meta.access_token', ''));
    }

    public function metaTestEventCode(): string
    {
        return (string) $this->value('meta-conversions-api', 'test_event_code', config('services.meta.test_event_code', ''));
    }

    public function metaGraphApiVersion(): string
    {
        return (string) $this->value('meta-conversions-api', 'graph_api_version', config('services.meta.graph_api_version', 'v25.0'));
    }

    public function measurementEnvironment(): string
    {
        $environments = collect([
            data_get($this->provider('google-analytics-4'), 'environment'),
            data_get($this->provider('meta-conversions-api'), 'environment'),
        ])->filter()->unique()->values();

        // If providers disagree, fail safely into staging/test mode.
        if ($environments->contains('sandbox') || $environments->count() > 1) {
            return 'staging';
        }
        if ($environments->contains('production')) {
            return 'production';
        }

        return (string) config('services.marketing.environment', app()->environment());
    }

    /**
     * Safe identifiers only; never expose server-side API secrets/tokens.
     *
     * @return array<string, string>
     */
    public function publicConfig(): array
    {
        return [
            'gtm_id' => $this->gtmId(),
            'ga4_measurement_id' => $this->ga4MeasurementId(),
            'google_ads_conversion_id' => $this->googleAdsConversionId(),
            'google_ads_purchase_label' => $this->googleAdsPurchaseLabel(),
            'meta_pixel_id' => $this->metaPixelId(),
        ];
    }

    /**
     * @return array<string, bool>
     */
    public function health(): array
    {
        return [
            'gtm' => $this->gtmId() !== '',
            'ga4' => $this->ga4MeasurementId() !== '' && $this->ga4ApiSecret() !== '',
            'google_ads' => $this->googleAdsConversionId() !== '' && $this->googleAdsPurchaseLabel() !== '',
            'meta' => $this->metaPixelId() !== '' && $this->metaAccessToken() !== '',
        ];
    }
}
