<?php

namespace App\Services\Couriers;

use App\Models\CourierProvider;
use App\Models\SalesOrderShipment;
use App\Services\SalesRevenueRecognitionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SteadfastTrackingService
{
    public function __construct(private readonly SalesRevenueRecognitionService $revenueRecognition) {}

    public function sync(SalesOrderShipment $shipment): array
    {
        if ($shipment->provider !== 'steadfast') {
            throw new RuntimeException('Automatic tracking synchronization is currently implemented for Steadfast only.');
        }
        if (blank($shipment->tracking_code) && blank($shipment->provider_shipment_id)) {
            throw new RuntimeException('The shipment has no Steadfast tracking code or consignment ID.');
        }

        $config = $this->config();
        if (empty($config['enabled'])) {
            throw new RuntimeException('Steadfast is disabled in courier configuration.');
        }
        if (blank($config['api_key'] ?? null) || blank($config['secret_key'] ?? null) || blank($config['base_url'] ?? null)) {
            throw new RuntimeException('Steadfast production API credentials and base URL are not configured.');
        }

        $host = strtolower((string) parse_url((string) $config['base_url'], PHP_URL_HOST));
        $trustedHost = $host === 'portal.packzy.com' || str_ends_with($host, '.packzy.com')
            || $host === 'steadfast.com.bd' || str_ends_with($host, '.steadfast.com.bd');
        if (! str_starts_with((string) $config['base_url'], 'https://') || ! $trustedHost) {
            throw new RuntimeException('Steadfast API base URL must use HTTPS on an approved Steadfast domain.');
        }

        $path = filled($shipment->tracking_code)
            ? '/status_by_trackingcode/'.rawurlencode((string) $shipment->tracking_code)
            : '/status_by_cid/'.rawurlencode((string) $shipment->provider_shipment_id);
        $response = Http::connectTimeout(5)->timeout((int) ($config['timeout'] ?? 15))
            ->withoutRedirecting()->acceptJson()
            ->withHeaders(['Api-Key' => $config['api_key'], 'Secret-Key' => $config['secret_key']])
            ->get(rtrim((string) $config['base_url'], '/').$path);

        if (! $response->successful()) {
            throw new RuntimeException('Steadfast tracking returned HTTP '.$response->status().'.');
        }
        $payload = $response->json() ?? [];
        $providerStatus = (string) (data_get($payload, 'delivery_status')
            ?? data_get($payload, 'status')
            ?? data_get($payload, 'consignment.status')
            ?? data_get($payload, 'data.status')
            ?? '');
        $status = $this->normalize($providerStatus);
        if ($status === null) {
            $unknown = DB::transaction(function () use ($shipment, $payload, $providerStatus): array {
                $locked = SalesOrderShipment::query()->lockForUpdate()->findOrFail($shipment->id);
                $previous = (string) $locked->status;
                $now = now();
                $hash = hash('sha256', 'steadfast-unknown|'.$locked->id.'|'.$providerStatus.'|'.hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR)));
                DB::table('sales_order_shipment_events')->insertOrIgnore([
                    'sales_order_shipment_id' => $locked->id, 'provider' => 'steadfast', 'event_hash' => $hash,
                    'previous_status' => $previous, 'received_status' => 'exception', 'outcome' => 'unsupported_status',
                    'payload' => json_encode(['source' => 'scheduled_poll', 'provider_status' => $providerStatus, 'response' => $payload], JSON_THROW_ON_ERROR),
                    'received_at' => $now, 'created_at' => $now, 'updated_at' => $now,
                ]);
                $metadata = is_array($locked->metadata) ? $locked->metadata : [];
                $metadata['tracking_sync'] = ['checked_at' => $now->toIso8601String(), 'provider_status' => $providerStatus, 'outcome' => 'unsupported_status'];
                $locked->update(['metadata' => $metadata, 'last_error' => 'Unrecognized Steadfast tracking status: '.mb_substr($providerStatus, 0, 120)]);
                return ['shipment' => $locked->fresh(), 'changed' => false, 'ignored' => true, 'duplicate' => false, 'unknown_status' => true];
            });
            return $unknown;
        }

        $result = DB::transaction(function () use ($shipment, $payload, $providerStatus, $status): array {
            $locked = SalesOrderShipment::query()->lockForUpdate()->findOrFail($shipment->id);
            $previous = (string) $locked->status;
            $allowed = [
                'booking' => ['booked', 'in_transit', 'delivery_failed', 'partially_delivered', 'delivered', 'returned', 'cancelled'],
                'queued' => ['booked', 'in_transit', 'delivery_failed', 'partially_delivered', 'delivered', 'returned', 'cancelled'],
                'booked' => ['booked', 'in_transit', 'delivery_failed', 'partially_delivered', 'delivered', 'returned', 'cancelled'],
                'in_transit' => ['in_transit', 'delivery_failed', 'partially_delivered', 'delivered', 'returned', 'cancelled'],
                'delivery_failed' => ['delivery_failed', 'in_transit', 'partially_delivered', 'delivered', 'returned', 'cancelled'],
                'partially_delivered' => ['partially_delivered', 'delivered', 'returned'],
                'delivered' => ['delivered', 'returned'],
                'returned' => ['returned'], 'cancelled' => ['cancelled'],
            ];
            $ignored = ! in_array($status, $allowed[$previous] ?? [], true);
            $eventHash = hash('sha256', 'steadfast-poll|'.$locked->id.'|'.$providerStatus.'|'.$status);
            $now = now();
            $inserted = DB::table('sales_order_shipment_events')->insertOrIgnore([
                'sales_order_shipment_id' => $locked->id, 'provider' => 'steadfast',
                'event_hash' => $eventHash, 'event_id' => null,
                'previous_status' => $previous, 'received_status' => $status,
                'outcome' => $ignored ? 'ignored_transition' : ($previous === $status ? 'unchanged' : 'applied'),
                'payload' => json_encode(['source' => 'scheduled_poll', 'provider_status' => $providerStatus, 'response' => $payload], JSON_THROW_ON_ERROR),
                'received_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $metadata = is_array($locked->metadata) ? $locked->metadata : [];
            $metadata['tracking_sync'] = ['checked_at' => $now->toIso8601String(), 'provider_status' => $providerStatus];
            $updates = ['metadata' => $metadata, 'last_error' => null];
            if (! $ignored && $previous !== $status) {
                $updates['status'] = $status;
                if ($status === 'delivered') {
                    $updates['delivered_at'] = $locked->delivered_at ?? now();
                }
            }
            $locked->update($updates);

            return ['shipment' => $locked->fresh(), 'changed' => ! $ignored && $previous !== $status, 'ignored' => $ignored, 'duplicate' => $inserted === 0, 'unknown_status' => false];
        });

        $result['revenue_recognition_pending'] = false;
        if ($result['shipment']->status === 'delivered') {
            try {
                $recognized = $this->revenueRecognition->recognizeDeliveredShipment($result['shipment']);
                $result['revenue_recognition_pending'] = $recognized === null;
            } catch (\Throwable $exception) {
                report($exception);
                $result['revenue_recognition_pending'] = true;
            }
        }

        return $result;
    }

    private function normalize(string $status): ?string
    {
        $key = strtolower(str_replace([' ', '-'], '_', trim($status)));
        return [
            'pending' => 'booked', 'in_review' => 'booked', 'booked' => 'booked',
            'picked' => 'in_transit', 'picked_up' => 'in_transit', 'in_transit' => 'in_transit',
            'delivered' => 'delivered', 'partial_delivered' => 'partially_delivered',
            'partially_delivered' => 'partially_delivered', 'cancelled' => 'cancelled',
            'canceled' => 'cancelled', 'returned' => 'returned', 'return' => 'returned',
            'return_to_origin' => 'returned', 'failed' => 'delivery_failed',
            'delivery_failed' => 'delivery_failed', 'hold' => 'delivery_failed',
        ][$key] ?? null;
    }

    /** @return array<string, mixed> */
    private function config(): array
    {
        $provider = CourierProvider::query()->where('code', 'steadfast')->first();
        if ($provider) {
            $credentials = is_array($provider->credentials) ? $provider->credentials : [];
            $settings = is_array($provider->settings) ? $provider->settings : [];
            // Existing consignments continue tracking even if the provider is disabled
            // for new bookings at this location. Credentials, not booking enablement, gate polling.
            $enabled = filled($credentials['api_key'] ?? null) && filled($credentials['secret_key'] ?? null)
                && filled($credentials['base_url'] ?? $settings['base_url'] ?? null);
            return [
                'api_key' => $credentials['api_key'] ?? null,
                'secret_key' => $credentials['secret_key'] ?? null,
                'base_url' => $credentials['base_url'] ?? $settings['base_url'] ?? null,
                'timeout' => config('order_integrations.couriers.steadfast.timeout', 15),
                'enabled' => $enabled,
                'environment' => $provider->environment,
            ];
        }
        return config('order_integrations.couriers.steadfast', []);
    }
}
