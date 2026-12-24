<?php

namespace App\Services;

use App\Exceptions\CourierBookingAmbiguousException;
use App\Models\CourierProvider;
use App\Models\SalesOrder;
use App\Models\SalesOrderShipment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class CourierIntegrationService
{
    /**
     * @param array{
     *     idempotency_key?: string|null,
     *     recipient_name?: string|null,
     *     recipient_phone?: string|null,
     *     recipient_address: string,
     *     cod_amount?: numeric-string|int|float
     * } $data
     */
    public function book(SalesOrder $order, string $provider, array $data, int $actorId): SalesOrderShipment
    {
        $config = $this->providerConfig($provider, (int) $order->location_id);
        if (! is_array($config) || empty($config['enabled'])) {
            throw ValidationException::withMessages(['provider' => 'This courier is not enabled for the selected fulfillment location.']);
        }
        $this->assertLocationServiceable($config, $order);
        if (empty($data['recipient_phone'] ?? $order->customer_phone)) {
            throw ValidationException::withMessages(['recipient_phone' => 'A recipient phone is required before booking a courier.']);
        }
        $booking = DB::transaction(function () use ($order, $provider, $data, $actorId, $config): array {
            $lockedOrder = SalesOrder::query()->lockForUpdate()->findOrFail($order->id);
            $existing = SalesOrderShipment::query()->where('provider', $provider)
                ->where('idempotency_key', $data['idempotency_key'] ?? null)
                ->whereNotNull('idempotency_key')->lockForUpdate()->first();
            if ($existing) {
                if ((int) $existing->sales_order_id !== (int) $lockedOrder->id) {
                    throw ValidationException::withMessages(['idempotency_key' => 'This idempotency key has already been used for another order.']);
                }
                return ['shipment' => $existing, 'created' => false];
            }
            $active = SalesOrderShipment::query()->where('sales_order_id', $lockedOrder->id)
                ->whereNotIn('status', ['cancelled', 'returned'])->lockForUpdate()->first();
            if ($active) {
                throw ValidationException::withMessages(['shipment' => 'This order already has a courier shipment. Reconcile or complete its cancellation/return before booking another consignment.']);
            }
            $created = SalesOrderShipment::query()->create([
                'sales_order_id' => $lockedOrder->id, 'provider' => $provider, 'idempotency_key' => $data['idempotency_key'] ?? null, 'status' => 'booking',
                'recipient_name' => $data['recipient_name'] ?? $lockedOrder->customer_name,
                'recipient_phone' => $data['recipient_phone'] ?? $lockedOrder->customer_phone,
                'alternative_phone' => $data['alternative_phone'] ?? $lockedOrder->recipient_alternative_phone,
                'recipient_address' => $data['recipient_address'],
                'cod_amount' => $data['cod_amount'] ?? $lockedOrder->grand_total,
                'metadata' => array_merge($data['metadata'] ?? [], [
                    'requested_by' => $actorId,
                    'pickup_snapshot' => array_filter([
                        'address' => $config['pickup_address'] ?? null,
                        'phone' => $config['pickup_phone'] ?? null,
                        'location_id' => $lockedOrder->location_id,
                    ], static fn ($value) => $value !== null && $value !== ''),
                ]), 'created_by' => $actorId,
            ]);
            return ['shipment' => $created, 'created' => true];
        });
        /** @var SalesOrderShipment $shipment */
        $shipment = $booking['shipment'];
        if (! $booking['created']) {
            return $shipment;
        }
        try {
            $response = match ($provider) {
                'steadfast' => $this->bookSteadfast($config, $order, $shipment),
                'redx' => $this->bookRedx($config, $order, $shipment),
                'pathao' => $this->bookPathao($config, $order, $shipment),
                'custom', 'carrybee' => $this->bookCustom($config, $order, $shipment),
                default => throw new \RuntimeException('Unsupported courier provider.'),
            };
            $tracking = data_get($response, 'consignment.tracking_code') ?? data_get($response, 'tracking_code') ?? data_get($response, 'data.tracking_id') ?? data_get($response, 'tracking_id');
            $providerId = data_get($response, 'consignment.consignment_id') ?? data_get($response, 'data.consignment_id') ?? data_get($response, 'data.id') ?? data_get($response, 'id');
            if ($provider === 'steadfast' && blank($tracking) && blank($providerId)) {
                $metadata = is_array($shipment->metadata) ? $shipment->metadata : [];
                $metadata['booking_outcome'] = ['status' => 'manual_review', 'reason' => 'Provider accepted response without a queryable consignment reference.', 'checked_at' => now()->toIso8601String()];
                $shipment->update(['status' => 'booking', 'provider_response' => $response, 'metadata' => $metadata, 'last_error' => 'Steadfast response did not include a tracking code or consignment ID. Verify the merchant portal before retrying.']);
                return $shipment->refresh();
            }
            $shipment->update(['status' => 'booked', 'tracking_code' => $tracking ? (string) $tracking : null, 'provider_shipment_id' => $providerId ? (string) $providerId : null, 'provider_response' => $response, 'booked_at' => now(), 'last_error' => null]);
        } catch (CourierBookingAmbiguousException|ConnectionException $exception) {
            $metadata = is_array($shipment->metadata) ? $shipment->metadata : [];
            $metadata['booking_outcome'] = ['status' => 'manual_review', 'reason' => 'Provider outcome could not be confirmed. Do not submit a second booking until the merchant portal is checked.', 'checked_at' => now()->toIso8601String()];
            $shipment->update(['status' => 'booking', 'metadata' => $metadata, 'last_error' => mb_substr($exception->getMessage(), 0, 2000)]);
            throw ValidationException::withMessages(['courier' => 'Courier booking outcome is ambiguous. The shipment is held for reconciliation; do not retry until the provider portal is checked.']);
        } catch (Throwable $exception) {
            $shipment->update(['status' => 'failed', 'last_error' => mb_substr($exception->getMessage(), 0, 2000)]);
            throw ValidationException::withMessages(['courier' => 'Courier booking failed. Review the shipment record and provider configuration before retrying.']);
        }

        return $shipment->refresh();
    }

    /** Retry a shipment that the controller has atomically claimed by changing failed -> booking. */
    public function retryFailed(SalesOrderShipment $shipment, int $actorId, string $reason): SalesOrderShipment
    {
        $shipment = SalesOrderShipment::query()->with('order')->findOrFail($shipment->id);
        if ($shipment->status !== 'booking') {
            throw ValidationException::withMessages(['shipment' => 'The shipment retry was not claimed for processing. Reconcile its current state before retrying.']);
        }

        /** @var array<string, mixed> $metadata */
        $metadata = is_array($shipment->metadata) ? $shipment->metadata : [];
        $storedAttempts = $metadata['retry_attempts'] ?? [];
        if (! is_array($storedAttempts)) {
            $storedAttempts = [];
        }

        /** @var list<array<string, mixed>> $attempts */
        $attempts = [];
        foreach ($storedAttempts as $attempt) {
            if (is_array($attempt)) {
                $attempts[] = $attempt;
            }
        }

        $attemptIndex = count($attempts);
        $attempts[] = [
            'requested_by' => $actorId,
            'reason' => $reason,
            'started_at' => now()->toISOString(),
            'outcome' => 'in_progress',
        ];
        $metadata['retry_attempts'] = $attempts;
        $shipment->update(['metadata' => $metadata, 'last_error' => null]);

        try {
            $config = $this->providerConfig($shipment->provider, (int) $shipment->order->location_id);
            if (! is_array($config) || empty($config['enabled'])) {
                throw new \RuntimeException('This courier is not enabled for this fulfillment location.');
            }
            $this->assertLocationServiceable($config, $shipment->order);
            if (empty($shipment->recipient_phone ?: $shipment->order->customer_phone)) {
                throw new \RuntimeException('A recipient phone is required before booking a courier.');
            }

            $order = $shipment->order;
            $response = match ($shipment->provider) {
                'steadfast' => $this->bookSteadfast($config, $order, $shipment),
                'redx' => $this->bookRedx($config, $order, $shipment),
                'pathao' => $this->bookPathao($config, $order, $shipment),
                'custom', 'carrybee' => $this->bookCustom($config, $order, $shipment),
                default => throw new \RuntimeException('Unsupported courier provider.'),
            };
            $tracking = data_get($response, 'consignment.tracking_code') ?? data_get($response, 'tracking_code') ?? data_get($response, 'data.tracking_id') ?? data_get($response, 'tracking_id');
            $providerId = data_get($response, 'consignment.consignment_id') ?? data_get($response, 'data.consignment_id') ?? data_get($response, 'data.id') ?? data_get($response, 'id');
            $attempts[$attemptIndex]['finished_at'] = now()->toISOString();
            $attempts[$attemptIndex]['outcome'] = 'booked';
            $metadata['retry_attempts'] = $attempts;
            $shipment->update([
                'status' => 'booked',
                'tracking_code' => $tracking ? (string) $tracking : null,
                'provider_shipment_id' => $providerId ? (string) $providerId : null,
                'provider_response' => $response,
                'booked_at' => now(),
                'last_error' => null,
                'metadata' => $metadata,
            ]);
        } catch (Throwable $exception) {
            $freshShipment = $shipment->fresh();
            $freshMetadata = $freshShipment?->metadata;
            if (! is_array($freshMetadata)) {
                $freshMetadata = [];
            }
            $freshAttempts = $freshMetadata['retry_attempts'] ?? [];
            if (! is_array($freshAttempts)) {
                $freshAttempts = [];
            }
            if (isset($freshAttempts[$attemptIndex]) && is_array($freshAttempts[$attemptIndex])) {
                $freshAttempts[$attemptIndex]['finished_at'] = now()->toISOString();
                $freshAttempts[$attemptIndex]['outcome'] = 'failed';
                $freshAttempts[$attemptIndex]['error'] = mb_substr($exception->getMessage(), 0, 1000);
            }
            $freshMetadata['retry_attempts'] = $freshAttempts;
            $ambiguous = $exception instanceof CourierBookingAmbiguousException || $exception instanceof ConnectionException;
            if ($ambiguous) {
                $freshMetadata['booking_outcome'] = ['status' => 'manual_review', 'reason' => 'Retry provider outcome could not be confirmed. Verify the merchant portal before another attempt.', 'checked_at' => now()->toIso8601String()];
            }
            $shipment->update([
                'status' => $ambiguous ? 'booking' : 'failed',
                'metadata' => $freshMetadata,
                'last_error' => mb_substr($exception->getMessage(), 0, 2000),
            ]);
            throw ValidationException::withMessages(['courier' => $ambiguous ? 'Courier retry outcome is ambiguous. The shipment is held for reconciliation; do not retry until the provider portal is checked.' : 'Courier retry failed. Reconcile the provider record before another retry.']);
        }

        return $shipment->refresh();
    }


    /** Request a Steadfast return; shipment state changes only after a verified provider update. */
    public function requestSteadfastReturn(SalesOrderShipment $shipment, string $reason): array
    {
        if ($shipment->provider !== 'steadfast' || blank($shipment->provider_shipment_id)) {
            throw ValidationException::withMessages(['shipment' => 'A Steadfast consignment ID is required for a return request.']);
        }
        $shipment->loadMissing('order');
        $config = $this->providerConfig('steadfast');
        if (! is_array($config) || blank($config['api_key'] ?? null) || blank($config['secret_key'] ?? null) || blank($config['base_url'] ?? null)) {
            throw ValidationException::withMessages(['provider' => 'Steadfast API credentials and an approved API base URL are required before requesting a return.']);
        }
        $this->assertSteadfastBaseUrl((string) $config['base_url']);
        $response = Http::connectTimeout(5)->timeout((int) ($config['timeout'] ?? 15))->withoutRedirecting()
            ->acceptJson()->withHeaders(['Api-Key' => $config['api_key'], 'Secret-Key' => $config['secret_key']])
            ->post(rtrim((string) $config['base_url'], '/').'/create_return_request', [
                'consignment_id' => $shipment->provider_shipment_id,
                'reason' => mb_substr(trim($reason), 0, 500),
            ]);
        if (! $response->successful()) {
            throw ValidationException::withMessages(['return' => 'Steadfast did not accept the return request. Review the provider panel before retrying.']);
        }
        $payload = $response->json() ?? [];
        if (data_get($payload, 'status') === 'error' || data_get($payload, 'status') === false) {
            throw ValidationException::withMessages(['return' => 'Steadfast rejected the return request.']);
        }
        return $payload;
    }

    /** @param array<string, mixed> $config */
    private function assertLocationServiceable(array $config, SalesOrder $order): void
    {
        $zones = is_array($config['service_zones'] ?? null) ? $config['service_zones'] : [];
        $orderZone = $order->delivery_zone;
        if (filled($orderZone) && $zones !== [] && ! in_array($orderZone, $zones, true)) {
            throw ValidationException::withMessages(['provider' => 'This courier does not serve the selected delivery zone at this fulfillment location.']);
        }
    }

    /**
     * Prefer encrypted Admin-managed credentials when a provider record exists.
     * Environment configuration remains a compatibility fallback for providers
     * that have not yet been migrated into the courier management screen.
     *
     * @return array<string, mixed>|null
     */
    private function providerConfig(string $provider, ?int $locationId = null): ?array
    {
        $managed = CourierProvider::query()->where('code', $provider)->first();
        if (! $managed) {
            $config = config("order_integrations.couriers.{$provider}");

            return is_array($config) ? $config : null;
        }

        $credentials = is_array($managed->credentials) ? $managed->credentials : [];
        $settings = is_array($managed->settings) ? $managed->settings : [];
        $defaults = config("order_integrations.couriers.{$provider}", []);
        if (! is_array($defaults)) {
            $defaults = [];
        }

        $resolved = array_merge($defaults, $settings, $credentials, [
            'enabled' => (bool) $managed->is_enabled,
            'environment' => $managed->environment,
            'service_zones' => $managed->service_zones ?? [],
        ]);
        if ($locationId !== null) {
            $locationSetting = $managed->locationSettings()->where('location_id', $locationId)->first();
            if ($locationSetting) {
                $resolved['enabled'] = $resolved['enabled'] && (bool) $locationSetting->is_enabled;
                if (is_array($locationSetting->service_zones) && $locationSetting->service_zones !== []) {
                    $resolved['service_zones'] = $locationSetting->service_zones;
                }
                $resolved['pickup_address'] = $locationSetting->pickup_address;
                $resolved['pickup_phone'] = $locationSetting->pickup_phone;
            }
        }

        // Steadfast does not publish a generally available sandbox host.
        // Never silently send a provider marked "sandbox" to the production
        // portal host inherited from config.
        if ($provider === 'steadfast' && $managed->environment === 'sandbox'
            && blank($credentials['base_url'] ?? $settings['base_url'] ?? null)) {
            $resolved['base_url'] = null;
        }

        return $resolved;
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    private function shipmentInstruction(SalesOrder $order, SalesOrderShipment $shipment): string
    {
        $snapshot = is_array($shipment->metadata) ? ($shipment->metadata['order_snapshot'] ?? []) : [];
        $items = is_array($snapshot['items'] ?? null) ? $snapshot['items'] : [];
        $lines = [];
        foreach ($items as $item) {
            if (! is_array($item)) continue;
            $name = trim((string) ($item['name'] ?? 'Product'));
            $variant = trim((string) ($item['variant'] ?? ''));
            $quantity = (string) ($item['quantity'] ?? '1');
            $unit = (float) ($item['unit_price'] ?? 0);
            $lineTotal = (float) ($item['line_total'] ?? 0);
            $lines[] = $name.($variant !== '' ? ' / '.$variant : '').' × '.$quantity
                .' @ BDT '.number_format($unit, 2, '.', '')
                .' = BDT '.number_format($lineTotal, 2, '.', '');
        }
        $alternative = trim((string) ($shipment->alternative_phone ?? ''));
        $summary = 'Order '.$order->order_number;
        if ($alternative !== '') $summary .= ' | Alt: '.$alternative;
        if ($lines !== []) $summary .= ' | Items: '.implode('; ', $lines);
        $productSubtotal = (float) ($snapshot['product_subtotal'] ?? $order->subtotal ?? 0);
        $delivery = (float) ($snapshot['delivery_charge'] ?? $order->delivery_charge ?? 0);
        $orderTotal = (float) ($snapshot['grand_total'] ?? $order->grand_total ?? 0);
        $summary .= ' | Products: BDT '.number_format($productSubtotal, 2, '.', '');
        $summary .= ' | Delivery: BDT '.number_format($delivery, 2, '.', '');
        $summary .= ' | Total: BDT '.number_format($orderTotal, 2, '.', '');
        $summary .= ' | COD: BDT '.number_format((float) $shipment->cod_amount, 2, '.', '');
        return mb_substr($summary, 0, 900);
    }

    private function bookSteadfast(array $config, SalesOrder $order, SalesOrderShipment $shipment): array
    {
        if (blank($config['api_key'] ?? null) || blank($config['secret_key'] ?? null) || blank($config['base_url'] ?? null)) {
            throw new \RuntimeException('Steadfast API Key, Secret Key and an explicitly configured API base URL are required for this environment.');
        }

        $this->assertSteadfastBaseUrl((string) $config['base_url']);
        $response = Http::connectTimeout(5)->timeout((int) ($config['timeout'] ?? 15))->withoutRedirecting()->acceptJson()->withHeaders(['Api-Key' => $config['api_key'], 'Secret-Key' => $config['secret_key']])->post(rtrim($config['base_url'], '/').'/create_order', [
            'invoice' => $order->order_number, 'recipient_name' => $shipment->recipient_name,
            'recipient_phone' => $this->bdPhone($shipment->recipient_phone), 'recipient_address' => mb_substr($shipment->recipient_address, 0, 250),
            'cod_amount' => (float) $shipment->cod_amount, 'note' => $this->shipmentInstruction($order, $shipment),
        ]);
        if (! $response->successful()) {
            if ($response->status() >= 500 || in_array($response->status(), [408, 409, 425], true)) {
                throw new CourierBookingAmbiguousException('Steadfast returned HTTP '.$response->status().'; the consignment outcome may require merchant-portal verification.');
            }
            throw new \RuntimeException('Steadfast returned HTTP '.$response->status());
        }
        $body = $response->json() ?? [];
        if (data_get($body, 'status') === 'error') {
            throw new \RuntimeException('Steadfast rejected the shipment.');
        }

        return $body;
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    private function bookRedx(array $config, SalesOrder $order, SalesOrderShipment $shipment): array
    {
        if (empty($config['pickup_store_id'])) {
            throw new \RuntimeException('REDX pickup store ID is not configured.');
        }
        $response = Http::timeout((int) ($config['timeout'] ?? 15))->acceptJson()->withHeaders(['API-ACCESS-TOKEN' => 'Bearer '.$config['access_token']])->post(rtrim($config['base_url'], '/').'/parcel', [
            'customer_name' => $shipment->recipient_name, 'customer_phone' => $this->bdPhone($shipment->recipient_phone),
            'delivery_area' => isset($shipment->metadata['delivery_area']) ? (int) $shipment->metadata['delivery_area'] : null,
            'customer_address' => $shipment->recipient_address, 'merchant_invoice_id' => $order->order_number,
            'cash_collection_amount' => (int) round((float) $shipment->cod_amount), 'parcel_weight' => max(1, (int) ($order->parcel_weight_grams ?: 500)),
            'instruction' => $this->shipmentInstruction($order, $shipment), 'pickup_store_id' => (int) $config['pickup_store_id'],
        ]);
        if (! $response->successful()) {
            throw new \RuntimeException('REDX returned HTTP '.$response->status());
        }

        return $response->json() ?? [];
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    private function bookPathao(array $config, SalesOrder $order, SalesOrderShipment $shipment): array
    {
        if (empty($config['base_url']) || empty($config['store_id']) || empty($config['access_token'])) {
            throw new \RuntimeException('Pathao base URL, access token and store ID must be configured.');
        }
        $response = Http::timeout((int) ($config['timeout'] ?? 15))->acceptJson()->withToken($config['access_token'])->post(rtrim($config['base_url'], '/').'/aladdin/api/v1/orders', [
            'store_id' => (int) $config['store_id'], 'merchant_order_id' => $order->order_number,
            'recipient_name' => $shipment->recipient_name, 'recipient_phone' => $this->bdPhone($shipment->recipient_phone),
            'recipient_address' => $shipment->recipient_address, 'delivery_type' => 48, 'item_type' => 2,
            'special_instruction' => $this->shipmentInstruction($order, $shipment), 'item_quantity' => max(1, (int) $order->items()->sum('quantity')),
            'item_weight' => (string) max(0.5, ((float) ($order->parcel_weight_grams ?: 500)) / 1000), 'item_description' => $this->shipmentInstruction($order, $shipment),
            'amount_to_collect' => (int) round((float) $shipment->cod_amount),
        ]);
        if (! $response->successful()) {
            throw new \RuntimeException('Pathao returned HTTP '.$response->status());
        }

        return $response->json() ?? [];
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    private function bookCustom(array $config, SalesOrder $order, SalesOrderShipment $shipment): array
    {
        if (empty($config['base_url'])) {
            throw new \RuntimeException('Custom courier base URL is not configured.');
        }
        $request = Http::timeout((int) ($config['timeout'] ?? 15))->acceptJson();
        if (! empty($config['api_token'])) {
            $request = $request->withToken($config['api_token']);
        }
        $response = $request->post(rtrim($config['base_url'], '/').'/'.ltrim($config['create_path'] ?? '/shipments', '/'), [
            'merchant_order_id' => $order->order_number, 'recipient_name' => $shipment->recipient_name,
            'recipient_phone' => $this->bdPhone($shipment->recipient_phone), 'alternative_phone' => $shipment->alternative_phone, 'recipient_address' => $shipment->recipient_address,
            'cod_amount' => (float) $shipment->cod_amount, 'item_description' => $this->shipmentInstruction($order, $shipment), 'items' => data_get($shipment->metadata, 'order_snapshot.items', []),
        ]);
        if (! $response->successful()) {
            throw new \RuntimeException('Configured courier returned HTTP '.$response->status());
        }

        return $response->json() ?? [];
    }

    private function assertSteadfastBaseUrl(string $baseUrl): void
    {
        $host = strtolower((string) parse_url($baseUrl, PHP_URL_HOST));
        $trusted = $host === 'portal.packzy.com' || str_ends_with($host, '.packzy.com')
            || $host === 'steadfast.com.bd' || str_ends_with($host, '.steadfast.com.bd');
        if (! str_starts_with($baseUrl, 'https://') || ! $trusted) {
            throw new \RuntimeException('Steadfast API base URL must use HTTPS on an approved Steadfast domain.');
        }
    }

    private function bdPhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?: '';
        if (str_starts_with($digits, '880') && strlen($digits) === 13) {
            return '0'.substr($digits, 3);
        }
        if (str_starts_with($digits, '88') && strlen($digits) === 13) {
            return '0'.substr($digits, 2);
        }

        return $digits;
    }
}
