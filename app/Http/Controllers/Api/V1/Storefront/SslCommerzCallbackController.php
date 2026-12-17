<?php

namespace App\Http\Controllers\Api\V1\Storefront;

use App\Http\Controllers\Controller;
use App\Models\StorefrontPaymentAttempt;
use App\Services\Payments\StorefrontPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class SslCommerzCallbackController extends Controller
{
    public function success(Request $request, StorefrontPaymentService $payments): RedirectResponse
    {
        $verified = false;
        try {
            $verified = $payments->verifyCallback($request->all());
        } catch (\Throwable $exception) {
            Log::warning('SSLCommerz callback verification failed.', [
                'transaction_id' => $request->input('tran_id'),
                'exception' => $exception::class,
            ]);
        }

        $attempt = StorefrontPaymentAttempt::query()
            ->with('order:id,order_number,payment_status,grand_total,currency,marketing_event_id')
            ->where('transaction_id', (string) $request->input('tran_id'))
            ->first();

        $status = $verified ? 'paid' : ($attempt?->order?->payment_status ?? 'pending');
        $status = match ($attempt?->status) {
            'verified' => 'paid',
            'manual_review' => 'manual_review',
            'failed' => 'failed',
            'cancelled' => 'cancelled',
            default => $attempt?->order?->payment_status ?? 'pending',
        };

        $order = $attempt?->order;
        $query = [
            'order' => (string) ($order?->order_number ?? ''),
            'payment' => $status,
            'method' => 'sslcommerz',
            'event_id' => (string) ($order?->marketing_event_id ?? ''),
            'value' => (string) ($order?->grand_total ?? '0.00'),
            'currency' => (string) ($order?->currency ?? 'BDT'),
        ];
        return redirect()->away($this->frontendUrl('/order-success?'.http_build_query($query)));
    }

    public function fail(Request $request, StorefrontPaymentService $payments): RedirectResponse
    {
        return $this->resolveUnsuccessfulReturn($request, $payments);
    }

    public function cancel(Request $request, StorefrontPaymentService $payments): RedirectResponse
    {
        return $this->resolveUnsuccessfulReturn($request, $payments);
    }

    private function resolveUnsuccessfulReturn(Request $request, StorefrontPaymentService $payments): RedirectResponse
    {
        $transactionId = (string) $request->input('tran_id');
        try {
            $payments->resolveGatewayReturn($transactionId);
        } catch (\Throwable $exception) {
            Log::warning('SSLCommerz fail/cancel return could not be verified.', [
                'transaction_id' => $transactionId,
                'exception' => $exception::class,
            ]);
        }

        // Always derive the customer-facing state from our persisted order,
        // never from the browser's fail/cancel URL or query parameters.
        return $this->returnToStorefront($request);
    }

    public function ipn(Request $request, StorefrontPaymentService $payments): JsonResponse
    {
        try {
            $accepted = $payments->verifyCallback($request->all());
            $attempt = StorefrontPaymentAttempt::query()
                ->where('transaction_id', (string) $request->input('tran_id'))
                ->first();

            // A verified risk-flagged payment is acknowledged but remains in
            // manual review. Invalid/mismatched callbacks are not acknowledged.
            if (! $accepted && (! $attempt || $attempt->status !== 'manual_review')) {
                return response()->json(['received' => false], 422);
            }
        } catch (\Throwable $exception) {
            Log::warning('SSLCommerz IPN verification failed.', [
                'transaction_id' => $request->input('tran_id'),
                'exception' => $exception::class,
            ]);

            return response()->json(['received' => false], 503);
        }

        return response()->json(['received' => true]);
    }

    private function returnToStorefront(Request $request): RedirectResponse
    {
        $attempt = StorefrontPaymentAttempt::query()
            ->with('order:id,order_number,payment_status,grand_total,currency,marketing_event_id')
            ->where('transaction_id', (string) $request->input('tran_id'))
            ->first();

        $status = match ($attempt?->status) {
            'verified' => 'paid',
            'manual_review' => 'manual_review',
            'failed' => 'failed',
            'cancelled' => 'cancelled',
            default => $attempt?->order?->payment_status ?? 'pending',
        };

        $order = $attempt?->order;
        $query = [
            'order' => (string) ($order?->order_number ?? ''),
            'payment' => $status,
            'method' => 'sslcommerz',
            'event_id' => (string) ($order?->marketing_event_id ?? ''),
            'value' => (string) ($order?->grand_total ?? '0.00'),
            'currency' => (string) ($order?->currency ?? 'BDT'),
        ];
        return redirect()->away($this->frontendUrl('/order-success?'.http_build_query($query)));
    }

    private function frontendUrl(string $path): string
    {
        $base = rtrim((string) config('sslcommerz.frontend_url'), '/');
        if ($base === '') {
            $base = rtrim((string) config('app.url'), '/');
        }

        return $base.$path;
    }
}
