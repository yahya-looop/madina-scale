<?php

namespace App\Services;

use App\Models\SalesOrder;
use App\Models\SalesOrderPhoneVerification;
use App\Models\SalesOrderRiskAssessment;
use App\Models\OrderIpRestriction;
use Illuminate\Support\Facades\DB;

class OrderRiskService
{
    public function assess(SalesOrder $order): SalesOrderRiskAssessment
    {
        $score = 0;
        $signals = [];
        $phone = preg_replace('/\D+/', '', (string) $order->customer_phone) ?: '';
        if (strlen($phone) < 10) {
            $score += 25;
            $signals[] = ['code' => 'missing_or_invalid_phone', 'points' => 25, 'message' => 'Customer phone is missing or appears invalid.'];
        }
        if (trim((string) $order->customer_name) === '') {
            $score += 20;
            $signals[] = ['code' => 'missing_name', 'points' => 20, 'message' => 'Customer name is missing.'];
        }
        $samePhone = $phone !== '' ? SalesOrder::query()->where('id', '<>', $order->id)->where('customer_phone', $order->customer_phone)->where('created_at', '>=', now()->subDays(90))->get(['id', 'status']) : collect();
        $velocity = $phone !== '' ? SalesOrder::query()->where('customer_phone', $order->customer_phone)->where('created_at', '>=', now()->subHours(24))->where('id', '<>', $order->id)->count() : 0;
        if ($velocity >= (int) config('order_integrations.risk.phone_velocity_count', 3)) {
            $score += 30;
            $signals[] = ['code' => 'phone_order_velocity', 'points' => 30, 'count' => $velocity, 'message' => 'Multiple orders from the same phone in 24 hours.'];
        }
        $cancelled = $samePhone->where('status', 'cancelled')->count();
        if ($cancelled >= 2) {
            $score += min(30, $cancelled * 10);
            $signals[] = ['code' => 'repeat_cancellations', 'points' => min(30, $cancelled * 10), 'count' => $cancelled, 'message' => 'This phone has multiple previously cancelled orders.'];
        }
        $dupes = $phone !== '' ? DB::table('sales_orders')->where('customer_phone', $order->customer_phone)->where('created_at', '>=', now()->subHours(2))->where('id', '<>', $order->id)->count() : 0;
        $phoneVerified = SalesOrderPhoneVerification::query()->where('sales_order_id', $order->id)->whereNotNull('verified_at')->exists();
        $ip = (string) ($order->checkout_ip_address ?? '');
        if ($ip !== '') {
            $ipVelocity = SalesOrder::query()->where('id', '<>', $order->id)->where('checkout_ip_address', $ip)
                ->where('created_at', '>=', now()->subMinutes(10))->count();
            $ipThreshold = max(2, (int) config('order_integrations.risk.ip_velocity_count', 5));
            if ($ipVelocity >= $ipThreshold) {
                $score += 20;
                $signals[] = ['code' => 'ip_order_velocity', 'points' => 20, 'count' => $ipVelocity, 'window_minutes' => 10, 'message' => 'Multiple storefront orders were recently placed from the same network.'];
            }
        }
        if ($phoneVerified) {
            $signals[] = ['code' => 'phone_verified', 'points' => 0, 'message' => 'Customer phone verification completed.'];
        }
        if ($dupes > 0) {
            $score += 20;
            $signals[] = ['code' => 'recent_duplicate', 'points' => 20, 'count' => $dupes, 'message' => 'Another order using this phone was recently placed.'];
        }
        $score = min(100, $score);
        $reviewScore = (int) config('order_integrations.risk.review_score', 35);
        $highScore = (int) config('order_integrations.risk.high_score', 65);
        $level = $score >= $highScore ? 'high' : ($score >= $reviewScore ? 'medium' : 'low');
        $decision = $score >= $highScore ? 'manual_review' : ($score >= $reviewScore ? 'verify' : 'allow');

        $assessment = SalesOrderRiskAssessment::query()->create([
            'sales_order_id' => $order->id,
            'score' => $score,
            'level' => $level,
            'decision' => $decision,
            'signals' => $signals,
        ]);

        // Automatic IP protection applies only to storefront orders with a
        // trustworthy IP captured by the server. It does not block staff-created
        // orders or disable normal browsing of the storefront.
        if ($order->channel === 'storefront' && filter_var($ip, FILTER_VALIDATE_IP)) {
            $automaticRestriction = $this->applyIpVelocityRestriction($order, $ip);
            if ($automaticRestriction) {
                $signals[] = [
                    'code' => 'automatic_ip_restriction',
                    'points' => 35,
                    'count' => $automaticRestriction['order_count'],
                    'window_minutes' => $automaticRestriction['window_minutes'],
                    'message' => 'Automatic temporary checkout restriction applied after repeated orders from this network.',
                ];
                $score = min(100, $score + 35);
                $level = $score >= $highScore ? 'high' : ($score >= $reviewScore ? 'medium' : 'low');
                $decision = $score >= $highScore ? 'manual_review' : ($score >= $reviewScore ? 'verify' : 'allow');
                $assessment->update([
                    'score' => $score,
                    'level' => $level,
                    'decision' => $decision,
                    'signals' => $signals,
                ]);
            }
        }

        return $assessment->refresh();
    }
    /**
     * Apply a temporary checkout-only restriction when a storefront IP exceeds
     * the configured order velocity threshold. Returns metadata only when a
     * new automatic restriction is created.
     *
     * @return array{order_count:int,window_minutes:int}|null
     */
    private function applyIpVelocityRestriction(SalesOrder $order, string $ip): ?array
    {
        if (! app(SettingsService::class)->get('fraud.auto_ip_block_enabled', config('order_integrations.risk.auto_ip_block_enabled', true))) {
            return null;
        }

        $windowMinutes = max(1, (int) app(SettingsService::class)->get('fraud.ip_velocity_window_minutes', config('order_integrations.risk.ip_velocity_window_minutes', 10)));
        $threshold = max(2, (int) app(SettingsService::class)->get('fraud.auto_ip_block_threshold', config('order_integrations.risk.auto_ip_block_threshold', 3)));
        $orderCount = SalesOrder::query()
            ->where('channel', 'storefront')
            ->where('checkout_ip_address', $ip)
            ->where('created_at', '>=', now()->subMinutes($windowMinutes))
            ->count();

        if ($orderCount < $threshold) {
            return null;
        }

        $activeRestriction = OrderIpRestriction::query()
            ->where('ip_address', $ip)
            ->where('status', 'active')
            ->where('starts_at', '<=', now())
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->exists();

        if ($activeRestriction) {
            return null;
        }

        $durationMinutes = max(1, (int) app(SettingsService::class)->get('fraud.auto_ip_block_duration_minutes', config('order_integrations.risk.auto_ip_block_duration_minutes', 60)));
        OrderIpRestriction::query()->create([
            'ip_address' => $ip,
            'reason' => sprintf(
                'Automatic protection: %d storefront orders detected within %d minutes (threshold: %d).',
                $orderCount,
                $windowMinutes,
                $threshold
            ),
            'status' => 'active',
            'starts_at' => now(),
            'expires_at' => now()->addMinutes($durationMinutes),
            'created_by' => null,
            'source' => 'automatic',
            'trigger_order_count' => $orderCount,
            'detection_window_minutes' => $windowMinutes,
        ]);

        return ['order_count' => $orderCount, 'window_minutes' => $windowMinutes];
    }

}
