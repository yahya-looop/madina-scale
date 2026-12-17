<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Models\SalesOrder;
use App\Models\MarketingEventOutbox;

class StorefrontMarketingContextController extends Controller
{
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
        $revokedProviders = [];
        if (! $consent['analytics']) $revokedProviders[] = 'ga4';
        if (! $consent['marketing']) $revokedProviders[] = 'meta';
        if ($revokedProviders !== []) {
            $sessionHash = hash('sha256', $request->session()->getId());
            $orderIds = SalesOrder::query()->where('marketing_session_hash', $sessionHash)->pluck('id');
            MarketingEventOutbox::query()
                ->whereIn('sales_order_id', $orderIds)
                ->whereIn('provider', $revokedProviders)
                ->whereIn('status', ['pending', 'failed'])
                ->update([
                    'status' => 'revoked',
                    'last_error' => 'Consent withdrawn before provider delivery.',
                    'updated_at' => now(),
                ]);
        }

        return response()->json(['ok' => true]);
    }
}
