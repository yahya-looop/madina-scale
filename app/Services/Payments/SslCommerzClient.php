<?php

namespace App\Services\Payments;

use App\Models\PaymentGatewayConfig;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class SslCommerzClient implements PaymentGatewayClient
{
    public function configured(): bool
    {
        $settings = $this->settings();

        return ($settings['is_enabled'] ?? true) === true
            && filled($settings['store_id'] ?? null)
            && filled($settings['store_password'] ?? null)
            && in_array($settings['mode'] ?? null, ['sandbox', 'live'], true);
    }

    /**
     * Admin-managed credentials are authoritative once saved. The legacy
     * environment configuration remains a fallback for existing installations
     * that have not yet migrated their merchant credentials into the Admin API.
     *
     * @return array<string, mixed>
     */
    private function settings(): array
    {
        $managed = Schema::hasTable('payment_gateway_configs')
            ? PaymentGatewayConfig::query()->where('provider', 'sslcommerz')->first()
            : null;
        if ($managed) {
            $credentials = is_array($managed->credentials) ? $managed->credentials : [];

            return [
                'is_enabled' => (bool) $managed->is_enabled,
                'store_id' => $credentials['store_id'] ?? null,
                'store_password' => $credentials['store_password'] ?? null,
                'mode' => $managed->environment,
            ];
        }

        return [
            'is_enabled' => true,
            'store_id' => config('sslcommerz.store_id'),
            'store_password' => config('sslcommerz.store_password'),
            'mode' => config('sslcommerz.mode', 'sandbox'),
        ];
    }

    private function host(?string $mode = null): string
    {
        return ($mode ?? $this->settings()['mode'] ?? 'sandbox') === 'live'
            ? 'https://securepay.sslcommerz.com'
            : 'https://sandbox.sslcommerz.com';
    }

    /**
     * @param array<string, scalar|null> $payload
     * @return array<string, mixed>
     */
    public function createSession(array $payload): array
    {
        $settings = $this->settings();
        $this->assertConfigured($settings);

        return $this->post('/gwprocess/v4/api.php', $payload + [
            'store_id' => $settings['store_id'],
            'store_passwd' => $settings['store_password'],
        ], (string) $settings['mode']);
    }

    /**
     * @return array<string, mixed>
     */
    public function validate(string $validationId): array
    {
        $settings = $this->settings();
        $this->assertConfigured($settings);

        return $this->get('/validator/api/validationserverAPI.php', [
            'val_id' => $validationId,
            'store_id' => $settings['store_id'],
            'store_passwd' => $settings['store_password'],
            'format' => 'json',
        ], (string) $settings['mode']);
    }

    /**
     * Query a transaction before allowing a new attempt after an ambiguous or
     * expired hosted-checkout session.
     *
     * @return array<string, mixed>
     */
    public function transactionStatus(string $transactionId): array
    {
        $settings = $this->settings();
        $this->assertConfigured($settings);

        $response = $this->get('/validator/api/merchantTransIDvalidationAPI.php', [
            'tran_id' => $transactionId,
            'store_id' => $settings['store_id'],
            'store_passwd' => $settings['store_password'],
            'format' => 'json',
        ], (string) $settings['mode']);

        // The v4 transaction-ID query returns an `element` array, not a
        // single top-level status/val_id pair. Normalize the matching result
        // for the payment service, preferring any successful transaction
        // over pending/failed rows returned for the same merchant reference.
        $elements = $response['element'] ?? null;
        if (! is_array($elements)) {
            return $response;
        }

        $matching = array_values(array_filter(
            $elements,
            fn ($element): bool => is_array($element)
                && hash_equals($transactionId, (string) ($element['tran_id'] ?? '')),
        ));

        if ($matching === []) {
            return array_merge($response, [
                'status' => 'NOT_FOUND',
                'tran_id' => $transactionId,
            ]);
        }

        $priority = [
            'VALID' => 0,
            'VALIDATED' => 0,
            'PENDING' => 1,
            'FAILED' => 2,
        ];

        usort(
            $matching,
            fn (array $left, array $right): int =>
                ($priority[strtoupper((string) ($left['status'] ?? ''))] ?? 3)
                <=> ($priority[strtoupper((string) ($right['status'] ?? ''))] ?? 3),
        );

        return array_merge($response, $matching[0], [
            'no_of_trans_found' => count($matching),
        ]);
    }

    /**
     * Refund endpoints are exposed here for the authorized refund workflow.
     *
     * @return array<string, mixed>
     */
    public function initiateRefund(string $bankTransactionId, string $amount, string $remarks, string $reference): array
    {
        $settings = $this->settings();
        $this->assertConfigured($settings);

        return $this->get('/validator/api/merchantTransIDvalidationAPI.php', [
            'bank_tran_id' => $bankTransactionId,
            // SSLCOMMERZ v4 requires a merchant-generated refund transaction
            // ID (introduced in the provider's 2025 API update).
            'refund_trans_id' => $reference,
            'refund_amount' => $amount,
            'refund_remarks' => $remarks,
            'refe_id' => $reference,
            'store_id' => $settings['store_id'],
            'store_passwd' => $settings['store_password'],
            'format' => 'json',
        ], (string) $settings['mode']);
    }

    /**
     * @return array<string, mixed>
     */
    public function refundStatus(string $refundReference): array
    {
        $settings = $this->settings();
        $this->assertConfigured($settings);

        return $this->get('/validator/api/merchantTransIDvalidationAPI.php', [
            'refund_ref_id' => $refundReference,
            'store_id' => $settings['store_id'],
            'store_passwd' => $settings['store_password'],
            'format' => 'json',
        ], (string) $settings['mode']);
    }

    /** @param array<string, mixed> $settings */
    private function assertConfigured(array $settings): void
    {
        if (
            ($settings['is_enabled'] ?? true) !== true
            || blank($settings['store_id'] ?? null)
            || blank($settings['store_password'] ?? null)
            || ! in_array($settings['mode'] ?? null, ['sandbox', 'live'], true)
        ) {
            throw new RuntimeException('SSLCommerz is not enabled or its merchant credentials are incomplete.');
        }
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function post(string $path, array $payload, string $mode): array
    {
        try {
            $response = Http::asForm()
                ->acceptJson()
                ->connectTimeout(10)
                ->timeout(config('sslcommerz.timeout', 30))
                ->post($this->host($mode).$path, $payload);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('Could not connect to the payment gateway. Please retry or choose another payment method.', 0, $exception);
        }

        if (! $response->successful()) {
            throw new RuntimeException('Payment gateway returned an unsuccessful HTTP response.');
        }

        $data = $response->json();
        if (! is_array($data)) {
            throw new RuntimeException('Payment gateway returned an invalid response.');
        }

        return $data;
    }

    /**
     * @param array<string, string> $query
     * @return array<string, mixed>
     */
    private function get(string $path, array $query, string $mode): array
    {
        try {
            $response = Http::acceptJson()
                ->connectTimeout(10)
                ->timeout(config('sslcommerz.timeout', 30))
                ->get($this->host($mode).$path, $query);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('Could not connect to the payment gateway for verification.', 0, $exception);
        }

        if (! $response->successful()) {
            throw new RuntimeException('Payment gateway verification returned an unsuccessful HTTP response.');
        }

        $data = $response->json();
        if (! is_array($data)) {
            throw new RuntimeException('Payment gateway verification returned an invalid response.');
        }

        return $data;
    }
}
