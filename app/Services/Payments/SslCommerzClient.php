<?php

namespace App\Services\Payments;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SslCommerzClient
{
    public function configured(): bool
    {
        return filled(config('sslcommerz.store_id'))
            && filled(config('sslcommerz.store_password'))
            && in_array(config('sslcommerz.mode'), ['sandbox', 'live'], true);
    }

    private function host(): string
    {
        return config('sslcommerz.mode') === 'live'
            ? 'https://securepay.sslcommerz.com'
            : 'https://sandbox.sslcommerz.com';
    }

    /**
     * @param array<string, scalar|null> $payload
     * @return array<string, mixed>
     */
    public function createSession(array $payload): array
    {
        return $this->post('/gwprocess/v4/api.php', $payload + [
            'store_id' => config('sslcommerz.store_id'),
            'store_passwd' => config('sslcommerz.store_password'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function validate(string $validationId): array
    {
        return $this->get('/validator/api/validationserverAPI.php', [
            'val_id' => $validationId,
            'store_id' => config('sslcommerz.store_id'),
            'store_passwd' => config('sslcommerz.store_password'),
            'format' => 'json',
        ]);
    }

    /**
     * Query a transaction before allowing a new attempt after an ambiguous or
     * expired hosted-checkout session.
     *
     * @return array<string, mixed>
     */
    public function transactionStatus(string $transactionId): array
    {
        return $this->get('/validator/api/merchantTransIDvalidationAPI.php', [
            'tran_id' => $transactionId,
            'store_id' => config('sslcommerz.store_id'),
            'store_passwd' => config('sslcommerz.store_password'),
            'format' => 'json',
        ]);
    }

    /**
     * Refund endpoints are exposed here for the authorized refund workflow.
     *
     * @return array<string, mixed>
     */
    public function initiateRefund(string $bankTransactionId, string $amount, string $remarks, string $reference): array
    {
        return $this->get('/validator/api/merchantTransIDvalidationAPI.php', [
            'bank_tran_id' => $bankTransactionId,
            'refund_amount' => $amount,
            'refund_remarks' => $remarks,
            'refe_id' => $reference,
            'store_id' => config('sslcommerz.store_id'),
            'store_passwd' => config('sslcommerz.store_password'),
            'format' => 'json',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function refundStatus(string $refundReference): array
    {
        return $this->get('/validator/api/merchantTransIDvalidationAPI.php', [
            'refund_ref_id' => $refundReference,
            'store_id' => config('sslcommerz.store_id'),
            'store_passwd' => config('sslcommerz.store_password'),
            'format' => 'json',
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function post(string $path, array $payload): array
    {
        try {
            $response = Http::asForm()
                ->acceptJson()
                ->connectTimeout(10)
                ->timeout(config('sslcommerz.timeout', 30))
                ->post($this->host().$path, $payload);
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
    private function get(string $path, array $query): array
    {
        try {
            $response = Http::acceptJson()
                ->connectTimeout(10)
                ->timeout(config('sslcommerz.timeout', 30))
                ->get($this->host().$path, $query);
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
