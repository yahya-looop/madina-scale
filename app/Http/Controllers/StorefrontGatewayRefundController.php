<?php

namespace App\Http\Controllers;

use App\Models\StorefrontPaymentAttempt;
use App\Models\StorefrontPaymentRefund;
use App\Services\LocationInventoryAccessService;
use App\Services\Payments\StorefrontPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StorefrontGatewayRefundController extends Controller
{
    public function __construct(private readonly LocationInventoryAccessService $locationAccess) {}

    public function approveRiskReview(Request $request, StorefrontPaymentAttempt $attempt): JsonResponse
    {
        $attempt->load('order');
        $this->locationAccess->assertManage($request->user(), (int) $attempt->order->location_id);

        return DB::transaction(function () use ($request, $attempt): JsonResponse {
            $locked = StorefrontPaymentAttempt::query()->lockForUpdate()->findOrFail($attempt->id);
            $order = $locked->order()->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'manual_review' || ! $locked->financial_transaction_id) {
                throw ValidationException::withMessages([
                    'payment' => 'Only a provider-verified, risk-flagged payment with a posted receipt can be approved.',
                ]);
            }

            $locked->forceFill(['status' => 'verified'])->save();
            $details = $order->payment_details ?? [];
            $details['risk_reviewed_at'] = now()->toIso8601String();
            $details['risk_reviewed_by'] = $request->user()->id;
            $paidTotal = (string) DB::table('payment_allocations')
                ->where('sales_order_id', $order->id)
                ->sum('amount');
            $fullyPaid = bccomp($paidTotal, (string) $order->grand_total, 2) >= 0;
            $details['remaining_due'] = $fullyPaid ? '0.00' : bcsub((string) $order->grand_total, $paidTotal, 2);
            $order->forceFill([
                'payment_status' => $fullyPaid ? 'paid' : 'partially_paid',
                'payment_details' => $details,
            ])->save();

            return response()->json([
                'message' => 'The SSLCommerz payment risk review was approved. The order still follows the normal order-confirmation workflow.',
                'data' => ['attempt' => $locked->fresh(), 'order' => $order->fresh()],
            ]);
        }, 3);
    }

    public function refreshAttempt(
        Request $request,
        StorefrontPaymentAttempt $attempt,
        StorefrontPaymentService $payments,
    ): JsonResponse {
        $attempt->load('order');
        $this->locationAccess->assertManage($request->user(), (int) $attempt->order->location_id);

        try {
            $updated = $payments->refreshAttempt($attempt);
        } catch (\Throwable $exception) {
            throw ValidationException::withMessages([
                'payment' => 'SSLCommerz could not confirm the latest transaction status. The payment remains unresolved; try again later.',
            ]);
        }

        return response()->json([
            'message' => 'SSLCommerz payment status checked.',
            'data' => $updated,
        ]);
    }

    public function resolveAttempt(
        Request $request,
        StorefrontPaymentAttempt $attempt,
        StorefrontPaymentService $payments,
        \App\Services\ActivityLogService $activityLog,
    ): JsonResponse {
        $data = $request->validate([
            'evidence' => ['required', 'string', 'min:12', 'max:1000'],
        ]);

        $attempt->load('order');
        $this->locationAccess->assertManage($request->user(), (int) $attempt->order->location_id);

        try {
            $updated = $payments->resolveAttemptManuallyFailed(
                $attempt,
                $data['evidence'],
                (int) $request->user()->id,
            );
        } catch (\RuntimeException $exception) {
            throw ValidationException::withMessages(['payment' => $exception->getMessage()]);
        }

        $activityLog->recordForUser(
            user: $request->user(),
            action: 'payment.sslcommerz_attempt_manually_resolved',
            module: 'payments',
            description: 'An unresolved SSLCommerz payment attempt was manually confirmed as failed.',
            oldValues: ['status' => $attempt->status],
            newValues: [
                'status' => $updated->status,
                'transaction_id' => $updated->transaction_id,
                'evidence' => $data['evidence'],
            ],
        );

        return response()->json([
            'message' => 'The unresolved payment was marked failed after provider status and merchant-portal evidence were checked.',
            'data' => $updated,
        ]);
    }

    public function store(Request $request, StorefrontPaymentAttempt $attempt, StorefrontPaymentService $payments): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'remarks' => ['required', 'string', 'max:255'],
            'idempotency_key' => ['required', 'string', 'min:12', 'max:100'],
        ]);

        $attempt->load('order');
        $this->locationAccess->assertManage($request->user(), (int) $attempt->order->location_id);

        try {
            $refund = $payments->requestRefund($attempt, (string) $data['amount'], $data['remarks'], $request->user()->id, $data['idempotency_key']);
        } catch (\RuntimeException $exception) {
            throw ValidationException::withMessages(['refund' => $exception->getMessage()]);
        }

        $message = match ($refund->status) {
            'manual_review' => 'The refund outcome could not be confirmed. The amount remains reserved. Check the SSLCommerz merchant portal before creating another refund request.',
            'failed' => 'SSLCommerz explicitly rejected the refund request. The failed request has been recorded.',
            default => 'Refund request submitted to SSLCommerz. It is not considered completed until its status is verified.',
        };

        return response()->json([
            'message' => $message,
            'data' => $refund,
        ], 201);
    }

    public function refresh(StorefrontPaymentRefund $refund, StorefrontPaymentService $payments): JsonResponse
    {
        $refund->load('attempt.order');
        $this->locationAccess->assertManage(request()->user(), (int) $refund->attempt->order->location_id);

        $updated = $payments->refreshRefund($refund);

        return response()->json(['data' => $updated]);
    }

    public function resolve(Request $request, StorefrontPaymentRefund $refund, StorefrontPaymentService $payments): JsonResponse
    {
        $data = $request->validate([
            'outcome' => ['required', 'in:failed,refunded'],
            'evidence' => ['required', 'string', 'min:12', 'max:1000'],
            'provider_reference' => ['nullable', 'string', 'max:100'],
        ]);

        if ($data['outcome'] === 'refunded' && blank($data['provider_reference'] ?? null)) {
            throw ValidationException::withMessages([
                'provider_reference' => 'A confirmed SSLCommerz refund reference is required for a completed refund.',
            ]);
        }

        $refund->load('attempt.order');
        $this->locationAccess->assertManage($request->user(), (int) $refund->attempt->order->location_id);

        try {
            $updated = $payments->resolveRefundManually(
                $refund,
                $data['outcome'],
                $data['evidence'],
                (int) $request->user()->id,
                $data['provider_reference'] ?? null,
            );
        } catch (\RuntimeException $exception) {
            throw ValidationException::withMessages(['refund' => $exception->getMessage()]);
        }

        return response()->json([
            'message' => 'The unresolved SSLCommerz refund has been manually reconciled and the evidence has been recorded.',
            'data' => $updated,
        ]);
    }

}
