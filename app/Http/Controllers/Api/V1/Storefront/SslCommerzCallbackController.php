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
            ->with('order:id,order_number,payment_status')
            ->where('transaction_id', (string) $request->input('tran_id'))
            ->first();

        $status = $verified ? 'paid' : ($attempt?->order?->payment_status ?? 'pending');
        return redirect()->away($this->frontendUrl('/order-success?order='.urlencode((string) ($attempt?->order?->order_number ?? '')).'&payment='.urlencode($status).'&method=sslcommerz'));
    }

    public function fail(Request $request, StorefrontPaymentService $payments): RedirectResponse
    {
        $payments->markUnsuccessful((string) $request->input('tran_id'), 'failed');
        return $this->returnToStorefront($request, 'failed');
    }

    public function cancel(Request $request, StorefrontPaymentService $payments): RedirectResponse
    {
        $payments->markUnsuccessful((string) $request->input('tran_id'), 'cancelled');
        return $this->returnToStorefront($request, 'cancelled');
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

    private function returnToStorefront(Request $request, string $status): RedirectResponse
    {
        $attempt = StorefrontPaymentAttempt::query()
            ->with('order:id,order_number')
            ->where('transaction_id', (string) $request->input('tran_id'))
            ->first();

        return redirect()->away($this->frontendUrl('/order-success?order='.urlencode((string) ($attempt?->order?->order_number ?? '')).'&payment='.urlencode($status).'&method=sslcommerz'));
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
