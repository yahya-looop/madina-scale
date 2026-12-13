<?php

namespace App\Services\Payments;

/**
 * Provider-neutral contract for hosted payment collection and refunds.
 *
 * Implementations must perform all provider communication server-side and
 * return normalized associative response arrays to the payment lifecycle.
 */
interface PaymentGatewayClient
{
    public function configured(): bool;

    /** @param array<string, scalar|null> $payload
     *  @return array<string, mixed>
     */
    public function createSession(array $payload): array;

    /** @return array<string, mixed> */
    public function validate(string $validationId): array;

    /** @return array<string, mixed> */
    public function transactionStatus(string $transactionId): array;

    /** @return array<string, mixed> */
    public function initiateRefund(string $bankTransactionId, string $amount, string $remarks, string $reference): array;

    /** @return array<string, mixed> */
    public function refundStatus(string $refundReference): array;
}
