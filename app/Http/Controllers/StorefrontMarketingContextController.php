<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Models\SalesOrder;
use App\Models\MarketingEventOutbox;
use App\Services\MarketingIntegrationSettings;
use Illuminate\Support\Facades\DB;

class StorefrontMarketingContextController extends Controller
{
    public function publicConfig(MarketingIntegrationSettings $settings): JsonResponse
    {
        return response()->json(['data' => $settings->publicConfig()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'consent.analytics' => ['required', 'boolean'],
            'consent.marketing' => ['required', 'boolean'],
            'consent.updated_at' => ['nullable', 'date'],
            'consent.policy_version' => ['required', 'string', 'max:32'],
            'attribution' => ['nullable', 'array'],
            'attribution.first_touch' => ['nullable', 'array:utm_source,utm_medium,utm_campaign,utm_content,utm_term,gclid,fbclid,fbc,fbp,ga_client_id,landing_page_url,referrer,captured_at'],
            'attribution.last_touch' => ['nullable', 'array:utm_source,utm_medium,utm_campaign,utm_content,utm_term,gclid,fbclid,fbc,fbp,ga_client_id,landing_page_url,referrer,captured_at'],
            'attribution.first_touch.*' => ['nullable', 'string', 'max:2048'],
            'attribution.last_touch.*' => ['nullable', 'string', 'max:2048'],
            'attribution.utm_source' => ['nullable', 'string', 'max:190'],
            'attribution.utm_medium' => ['nullable', 'string', 'max:190'],
            'attribution.utm_campaign' => ['nullable', 'string', 'max:190'],
            'attribution.utm_content' => ['nullable', 'string', 'max:190'],
            'attribution.utm_term' => ['nullable', 'string', 'max:190'],
            'attribution.gclid' => ['nullable', 'string', 'max:512'],
            'attribution.fbclid' => ['nullable', 'string', 'max:512'],
            'attribution.fbc' => ['nullable', 'string', 'max:512'],
            'attribution.fbp' => ['nullable', 'string', 'max:512'],
            'attribution.ga_client_id' => ['nullable', 'string', 'max:100'],
            'attribution.landing_page_url' => ['nullable', 'url', 'max:2048'],
            'attribution.referrer' => ['nullable', 'url', 'max:2048'],
            'attribution.captured_at' => ['nullable', 'date'],
        ]);

        $consent = $data['consent'];
        $attribution = $consent['analytics'] || $consent['marketing']
            ? ($data['attribution'] ?? [])
            : [];

        foreach (['first_touch', 'last_touch'] as $touchKey) {
            if (! isset($attribution[$touchKey]) || ! is_array($attribution[$touchKey])) continue;
            if (! $consent['marketing']) {
                unset($attribution[$touchKey]['gclid'], $attribution[$touchKey]['fbclid'], $attribution[$touchKey]['fbc'], $attribution[$touchKey]['fbp']);
            }
            if (! $consent['analytics']) {
                unset($attribution[$touchKey]['ga_client_id']);
            }
        }
        if (! $consent['marketing']) {
            unset($attribution['gclid'], $attribution['fbclid'], $attribution['fbc'], $attribution['fbp']);
        }
        if (! $consent['analytics']) {
            unset($attribution['ga_client_id']);
        }

        $request->session()->put('marketing_context', [
            'consent' => $consent,
            'attribution' => $attribution,
        ]);

        // Withdrawals apply to not-yet-delivered events created in this browser session.
        // Persist the new consent snapshot and remove identifiers that are no longer permitted.
        $sessionHash = hash('sha256', $request->session()->getId());
        $revokedProviders = [];
        if (! $consent['analytics']) $revokedProviders[] = 'ga4';
        if (! $consent['marketing']) $revokedProviders[] = 'meta';

        DB::transaction(function () use ($sessionHash, $consent, $revokedProviders): void {
            $orders = SalesOrder::query()
                ->where('marketing_session_hash', $sessionHash)
                ->lockForUpdate()
                ->get();

            foreach ($orders as $order) {
                $stored = (array) ($order->marketing_attribution ?? []);
                if (! $consent['analytics'] && ! $consent['marketing']) {
                    $stored = [];
                }
                foreach (['first_touch', 'last_touch'] as $touchKey) {
                    if (! isset($stored[$touchKey]) || ! is_array($stored[$touchKey])) continue;
                    if (! $consent['marketing']) {
                        unset($stored[$touchKey]['gclid'], $stored[$touchKey]['fbclid'], $stored[$touchKey]['fbc'], $stored[$touchKey]['fbp']);
                    }
                    if (! $consent['analytics']) {
                        unset($stored[$touchKey]['ga_client_id']);
                    }
                }
                if (! $consent['marketing']) {
                    unset($stored['gclid'], $stored['fbclid'], $stored['fbc'], $stored['fbp']);
                }
                if (! $consent['analytics']) {
                    unset($stored['ga_client_id']);
                }

                $previousConsent = (array) ($order->marketing_consent ?? []);
                $order->forceFill([
                    'marketing_consent' => array_merge($previousConsent, $consent),
                    'marketing_attribution' => $stored,
                ])->saveQuietly();
            }

            if ($revokedProviders === []) return;

            $orderIds = $orders->pluck('id');
            MarketingEventOutbox::query()
                ->whereIn('sales_order_id', $orderIds)
                ->whereIn('provider', $revokedProviders)
                ->whereIn('status', ['pending', 'failed'])
                ->update([
                    'status' => 'revoked',
                    'last_error' => 'Consent withdrawn before provider delivery.',
                    'updated_at' => now(),
                ]);

            // Scrub provider-specific identifiers from undelivered outbox snapshots.
            $events = MarketingEventOutbox::query()
                ->whereIn('sales_order_id', $orderIds)
                ->whereIn('provider', $revokedProviders)
                ->get();

            foreach ($events as $event) {
                $snapshot = (! $consent['analytics'] && ! $consent['marketing'])
                    ? []
                    : (array) ($event->attribution ?? []);
                foreach (['first_touch', 'last_touch'] as $touchKey) {
                    if (! isset($snapshot[$touchKey]) || ! is_array($snapshot[$touchKey])) continue;
                    if ($event->provider === 'meta') {
                        unset($snapshot[$touchKey]['gclid'], $snapshot[$touchKey]['fbclid'], $snapshot[$touchKey]['fbc'], $snapshot[$touchKey]['fbp']);
                    } else {
                        unset($snapshot[$touchKey]['ga_client_id']);
                    }
                }
                if ($event->provider === 'meta') {
                    unset($snapshot['gclid'], $snapshot['fbclid'], $snapshot['fbc'], $snapshot['fbp']);
                } else {
                    unset($snapshot['ga_client_id']);
                }
                $event->forceFill(['attribution' => $snapshot])->saveQuietly();
            }
        });
        try {
            app(\App\Services\ActivityLogService::class)->recordSystem(
                action: 'storefront.marketing_consent_updated',
                module: 'marketing',
                description: 'A storefront visitor updated analytics and advertising consent preferences.',
                newValues: [
                    'analytics_consent' => (bool) $consent['analytics'],
                    'marketing_consent' => (bool) $consent['marketing'],
                ],
                metadata: ['policy_version' => $consent['policy_version']],
            );
        } catch (\Throwable $exception) {
            report($exception);
        }

        return response()->json(['ok' => true]);
    }
}
