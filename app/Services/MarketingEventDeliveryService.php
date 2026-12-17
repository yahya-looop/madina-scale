<?php

namespace App\Services;

use App\Models\MarketingEventOutbox;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class MarketingEventDeliveryService
{
    public function processDue(int $limit = 100): array
    {
        $summary = ['processed' => 0, 'delivered' => 0, 'failed' => 0, 'skipped' => 0];

        $candidateIds = MarketingEventOutbox::query()
            ->where(function ($query): void {
                $query->where(function ($pending): void {
                    $pending->whereIn('status', ['pending', 'failed'])
                        ->where(fn ($due) => $due->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()));
                })->orWhere(function ($stale): void {
                    $stale->where('status', 'processing')->where('updated_at', '<=', now()->subMinutes(15));
                });
            })
            ->orderBy('id')
            ->limit(max(1, min($limit, 500)))
            ->pluck('id');

        foreach ($candidateIds as $candidateId) {
            $event = DB::transaction(function () use ($candidateId): ?MarketingEventOutbox {
                $locked = MarketingEventOutbox::query()->lockForUpdate()->find($candidateId);
                if (! $locked) return null;

                $isDue = in_array($locked->status, ['pending', 'failed'], true)
                    && (! $locked->next_attempt_at || $locked->next_attempt_at->lte(now()));
                $isStale = $locked->status === 'processing' && $locked->updated_at?->lte(now()->subMinutes(15));
                if (! $isDue && ! $isStale) return null;

                $locked->forceFill(['status' => 'processing', 'last_error' => null])->save();
                return $locked->fresh();
            });

            if (! $event) continue;
            $summary['processed']++;

            try {
                $result = match ($event->provider) {
                    'ga4' => $this->sendGa4($event),
                    'meta' => $this->sendMeta($event),
                    default => ['status' => 'skipped', 'reason' => 'Unsupported provider'],
                };

                if ($result['status'] === 'skipped') {
                    $event->forceFill([
                        'status' => 'skipped',
                        'provider_response' => $result,
                        'last_error' => null,
                    ])->save();
                    $summary['skipped']++;
                    continue;
                }

                $event->forceFill([
                    'status' => 'delivered',
                    'delivered_at' => now(),
                    'provider_response' => $result,
                    'last_error' => null,
                    'attempts' => $event->attempts + 1,
                ])->save();
                $summary['delivered']++;
            } catch (Throwable $exception) {
                $attempts = $event->attempts + 1;
                $delayMinutes = min(1440, (int) (5 * (2 ** min($attempts - 1, 8))));
                $event->forceFill([
                    'status' => 'failed',
                    'attempts' => $attempts,
                    'next_attempt_at' => now()->addMinutes($delayMinutes),
                    'last_error' => $this->safeErrorMessage($exception),
                ])->save();
                Log::warning('Marketing conversion delivery failed.', [
                    'outbox_id' => $event->id,
                    'provider' => $event->provider,
                    'event_id' => $event->event_id,
                    'attempts' => $attempts,
                    'error' => $this->safeErrorMessage($exception),
                ]);
                $summary['failed']++;
            }
        }

        return $summary;
    }

    private function safeErrorMessage(Throwable $exception): string
    {
        $message = $exception->getMessage();
        $integrationSettings = app(MarketingIntegrationSettings::class);
        foreach ([
            $integrationSettings->ga4ApiSecret(),
            $integrationSettings->metaAccessToken(),
        ] as $secret) {
            if ($secret !== '') {
                $message = str_replace($secret, '[redacted]', $message);
            }
        }

        return Str::limit($message, 4000);
    }

    private function sendGa4(MarketingEventOutbox $event): array
    {
        $integrationSettings = app(MarketingIntegrationSettings::class);
        $measurementId = $integrationSettings->ga4MeasurementId();
        $apiSecret = $integrationSettings->ga4ApiSecret();
        if ($measurementId === '' || $apiSecret === '') {
            return ['status' => 'skipped', 'reason' => 'GA4 Measurement ID/API secret not configured'];
        }

        $order = $event->order;
        if (! $order) {
            return ['status' => 'skipped', 'reason' => 'Order no longer available'];
        }
        $attribution = (array) $event->attribution;
        $lastTouch = (array) ($attribution['last_touch'] ?? $attribution); 
        $clientId = (string) ($lastTouch['ga_client_id'] ?? '');
        if ($clientId === '') {
            // GA4 requires a client_id. Use a stable pseudonymous ID rather than PII.
            $clientId = 'erp.'.hash('sha256', (string) $order->id);
        }

        $params = [
            'transaction_id' => (string) $order->order_number,
            'value' => (float) $event->value,
            'currency' => $event->currency,
            'items' => $order->items->map(fn ($item) => [
                'item_id' => (string) $item->product_variant_id,
                'item_name' => (string) ($item->product_name ?? $item->product?->name ?? 'Product'),
                'price' => (float) $item->unit_price,
                'quantity' => (float) $item->quantity,
            ])->values()->all(),
            'event_id' => $event->event_id,
        ];
        if ($event->event_name === 'refund') {
            $params = [
                'transaction_id' => (string) $order->order_number,
                'value' => (float) $event->value,
                'currency' => $event->currency,
                'event_id' => $event->event_id,
            ];
        }

        // GA4 Measurement Protocol uses a query string for its API credentials;
        // customer identifiers are never placed in the URL.
        $environment = $integrationSettings->measurementEnvironment();
        $endpoint = $environment === 'production'
            ? 'https://www.google-analytics.com/mp/collect'
            : 'https://www.google-analytics.com/debug/mp/collect';
        if ($environment !== 'production') {
            $params['debug_mode'] = true;
        }
        $response = Http::timeout(10)
            ->post($endpoint.'?measurement_id='.urlencode($measurementId).'&api_secret='.urlencode($apiSecret), [
                'client_id' => $clientId,
                'events' => [[
                    'name' => $event->event_name,
                    'params' => $params,
                ]],
            ])->throw();

        if ($environment !== 'production') {
            $validationMessages = $response->json('validationMessages', []);
            if (! empty($validationMessages)) {
                throw new \RuntimeException('GA4 debug validation failed: '.json_encode($validationMessages));
            }
            return [
                'status' => 'skipped',
                'reason' => 'GA4 debug endpoint validates payloads but does not ingest production reporting events',
                'validation_messages' => [],
            ];
        }
        return ['status' => 'delivered', 'http_status' => $response->status()];
    }

    private function sendMeta(MarketingEventOutbox $event): array
    {
        $integrationSettings = app(MarketingIntegrationSettings::class);
        $pixelId = $integrationSettings->metaPixelId();
        $accessToken = $integrationSettings->metaAccessToken();
        if ($pixelId === '' || $accessToken === '') {
            return ['status' => 'skipped', 'reason' => 'Meta Pixel ID/access token not configured'];
        }

        $order = $event->order;
        if (! $order) {
            return ['status' => 'skipped', 'reason' => 'Order no longer available'];
        }

        $customer = $event->customer;
        $userData = [];
        if (filled($customer?->email ?? $order->customer_email)) {
            $userData['em'] = [hash('sha256', mb_strtolower(trim((string) ($customer?->email ?? $order->customer_email))))];
        }
        if (filled($order->customer_phone)) {
            $digits = preg_replace('/\D+/', '', (string) $order->customer_phone);
            $e164 = str_starts_with((string) $digits, '0') ? '88'.$digits : (string) $digits;
            $userData['ph'] = [hash('sha256', $e164)];
        }
        $attribution = (array) $event->attribution;
        $lastTouch = (array) ($attribution['last_touch'] ?? $attribution);
        if (filled($lastTouch['fbp'] ?? null)) $userData['fbp'] = (string) $lastTouch['fbp'];
        if (filled($lastTouch['fbc'] ?? null)) $userData['fbc'] = (string) $lastTouch['fbc'];

        $customData = [
            'currency' => $event->currency,
            'value' => (float) $event->value,
            'order_id' => (string) $order->order_number,
        ];
        $environment = $integrationSettings->measurementEnvironment();
        if ($environment !== 'production' && $integrationSettings->metaTestEventCode() === '') {
            return ['status' => 'skipped', 'reason' => 'Meta test event code is required outside production'];
        }
        $payload = [
            'data' => [[
                'event_name' => $event->event_name === 'purchase' ? 'Purchase' : 'Refund',
                'event_time' => ($event->event_name === 'purchase' ? $order->created_at : now())->timestamp,
                'event_id' => $event->event_id,
                'action_source' => 'website',
                'event_source_url' => (string) ($lastTouch['landing_page_url'] ?? config('app.url')),
                'user_data' => $userData,
                'custom_data' => $customData,
            ]],
        ];
        if ($integrationSettings->metaTestEventCode() !== '') {
            $payload['test_event_code'] = $integrationSettings->metaTestEventCode();
        }

        $response = Http::timeout(10)
            ->post("https://graph.facebook.com/".$integrationSettings->metaGraphApiVersion()."/{$pixelId}/events?access_token=".urlencode($accessToken), $payload)
            ->throw();

        return ['status' => 'delivered', 'http_status' => $response->status(), 'body' => $response->json()];
    }
}
