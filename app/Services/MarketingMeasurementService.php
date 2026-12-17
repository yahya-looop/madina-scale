<?php

namespace App\Services;

use App\Models\MarketingEventOutbox;
use App\Models\SalesOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MarketingMeasurementService
{
    public function snapshotFromSession(Request $request): array
    {
        $context = (array) $request->session()->get('marketing_context', []);
        $consent = (array) ($context['consent'] ?? []);

        $attribution = (array) ($context['attribution'] ?? []);
        return [
            'attribution' => $attribution,
            'consent' => [
                'analytics' => (bool) ($consent['analytics'] ?? false),
                'marketing' => (bool) ($consent['marketing'] ?? false),
                'updated_at' => $consent['updated_at'] ?? null,
                'policy_version' => $consent['policy_version'] ?? '2026-12-16',
            ],
        ];
    }

    /**
     * A COD order is a business conversion at accepted order placement.
     * Prepaid orders are conversions only after the backend verifies full payment.
     * A partial advance is not a purchase conversion.
     */
    public function recordPurchaseIfEligible(SalesOrder $order): void
    {
        if (in_array($order->status, ['cancelled', 'canceled', 'rejected'], true)) {
            return;
        }

        $consent = (array) ($order->marketing_consent ?? []);
        $attribution = (array) ($order->marketing_attribution ?? []);
        $isCod = $order->payment_method === 'cash_on_delivery';
        $isVerifiedPrepaid = $order->payment_method !== 'cash_on_delivery' && $order->payment_status === 'paid';

        if (! $isCod && ! $isVerifiedPrepaid) {
            return;
        }

        $eventId = (string) ($order->marketing_event_id ?: 'purchase-'.Str::slug($order->order_number));
        if (! $order->marketing_event_id) {
            $order->forceFill(['marketing_event_id' => $eventId])->save();
        }

        $common = [
            'event_name' => 'purchase',
            'event_id' => $eventId,
            'sales_order_id' => $order->id,
            'customer_id' => $order->customer_id,
            'attribution' => $attribution,
            'consent_snapshot' => $consent,
            'value' => (string) $order->grand_total,
            'currency' => strtoupper((string) ($order->currency ?: 'BDT')),
            'status' => 'pending',
            'next_attempt_at' => now(),
        ];

        DB::transaction(function () use ($common, $consent): void {
            if (($consent['analytics'] ?? false) === true) {
                MarketingEventOutbox::query()->firstOrCreate(
                    ['provider' => 'ga4', 'event_id' => $common['event_id']],
                    $common,
                );
            }
            if (($consent['marketing'] ?? false) === true) {
                MarketingEventOutbox::query()->firstOrCreate(
                    ['provider' => 'meta', 'event_id' => $common['event_id']],
                    $common,
                );
            }
        });
    }

    public function backfillEligiblePurchases(int $limit = 500): int
    {
        $orders = SalesOrder::query()
            ->whereNotNull('marketing_consent')
            ->where(function ($query): void {
                $query->whereJsonContains('marketing_consent->analytics', true)
                    ->orWhereJsonContains('marketing_consent->marketing', true);
            })
            ->where(function ($query): void {
                $query->where('payment_method', 'cash_on_delivery')
                    ->orWhere(function ($prepaid): void {
                        $prepaid->where('payment_method', '!=', 'cash_on_delivery')
                            ->where('payment_status', 'paid');
                    });
            })
            ->whereNotIn('status', ['cancelled', 'canceled', 'rejected'])
            ->whereDoesntHave('marketingOutboxEvents', fn ($query) => $query->where('event_name', 'purchase'))
            ->orderBy('id')
            ->limit(max(1, min($limit, 2000)))
            ->get();

        foreach ($orders as $order) {
            $this->recordPurchaseIfEligible($order);
        }

        return $orders->count();
    }

    public function recordRefund(SalesOrder $order, string $amount, string $refundReference): void
    {
        $consent = (array) ($order->marketing_consent ?? []);
        $attribution = (array) ($order->marketing_attribution ?? []);
        $eventId = 'refund-'.hash('sha256', $order->id.'|'.$refundReference);
        $common = [
            'event_name' => 'refund',
            'event_id' => $eventId,
            'sales_order_id' => $order->id,
            'customer_id' => $order->customer_id,
            'attribution' => $attribution,
            'consent_snapshot' => $consent,
            'value' => $amount,
            'currency' => strtoupper((string) ($order->currency ?: 'BDT')),
            'status' => 'pending',
            'next_attempt_at' => now(),
        ];

        DB::transaction(function () use ($common, $consent): void {
            if (($consent['analytics'] ?? false) === true) {
                MarketingEventOutbox::query()->firstOrCreate(['provider' => 'ga4', 'event_id' => $common['event_id']], $common);
            }
            if (($consent['marketing'] ?? false) === true) {
                MarketingEventOutbox::query()->firstOrCreate(['provider' => 'meta', 'event_id' => $common['event_id']], $common);
            }
        });
    }
}
