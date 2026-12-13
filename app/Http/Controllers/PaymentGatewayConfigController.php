<?php

namespace App\Http\Controllers;

use App\Models\PaymentGatewayConfig;
use App\Services\ActivityLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PaymentGatewayConfigController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('system.payments.view'), 403);

        $managed = PaymentGatewayConfig::query()->where('provider', 'sslcommerz')->first();
        $credentials = is_array($managed?->credentials) ? $managed->credentials : [];

        // Legacy .env configuration remains a migration fallback only until
        // an Admin-managed record is saved. It is never returned unmasked.
        $storeId = $managed
            ? (string) ($credentials['store_id'] ?? '')
            : (string) config('sslcommerz.store_id', '');
        $password = $managed
            ? (string) ($credentials['store_password'] ?? '')
            : (string) config('sslcommerz.store_password', '');
        $environment = $managed
            ? (string) $managed->environment
            : (string) config('sslcommerz.mode', 'sandbox');
        $enabled = $managed
            ? (bool) $managed->is_enabled
            : ($storeId !== '' && $password !== '');

        return response()->json([
            'data' => [
                'provider' => 'sslcommerz',
                'is_enabled' => $enabled,
                'environment' => $environment,
                'has_store_id' => $storeId !== '',
                'masked_store_id' => $this->mask($storeId),
                'has_store_password' => $password !== '',
                'source' => $managed ? 'admin_managed' : 'environment_fallback',
                'updated_at' => $managed?->updated_at?->toIso8601String(),
            ],
        ]);
    }

    public function update(Request $request, ActivityLogService $activityLog): JsonResponse
    {
        abort_unless($request->user()->can('system.payments.update'), 403);

        $data = $request->validate([
            'is_enabled' => ['required', 'boolean'],
            'environment' => ['required', Rule::in(['sandbox', 'live'])],
            'store_id' => ['nullable', 'string', 'max:120'],
            'store_password' => ['nullable', 'string', 'max:255'],
        ]);

        if ($data['is_enabled'] && $data['environment'] === 'live') {
            $apiScheme = strtolower((string) parse_url((string) config('app.url'), PHP_URL_SCHEME));
            $storefrontUrl = (string) config('sslcommerz.frontend_url', '');
            if ($storefrontUrl === '') {
                $storefrontUrl = (string) config('app.url');
            }
            $storefrontScheme = strtolower((string) parse_url($storefrontUrl, PHP_URL_SCHEME));

            if ($apiScheme !== 'https' || $storefrontScheme !== 'https') {
                throw ValidationException::withMessages([
                    'environment' => 'Live SSLCommerz requires both APP_URL and STOREFRONT_URL to use public HTTPS origins.',
                ]);
            }
        }

        $config = DB::transaction(function () use ($request, $data, $activityLog): PaymentGatewayConfig {
            if (DB::connection()->getDriverName() === 'pgsql') {
                DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['payment-gateway-config:sslcommerz']);
            }

            $managed = PaymentGatewayConfig::query()
                ->where('provider', 'sslcommerz')
                ->lockForUpdate()
                ->first();
            $credentials = is_array($managed?->credentials) ? $managed->credentials : [];

            $storeId = trim((string) ($data['store_id'] ?? ''));
            $storePassword = trim((string) ($data['store_password'] ?? ''));

            if ($storeId !== '') {
                $credentials['store_id'] = $storeId;
            }
            if ($storePassword !== '') {
                $credentials['store_password'] = $storePassword;
            }

            if ($data['is_enabled'] && (blank($credentials['store_id'] ?? null) || blank($credentials['store_password'] ?? null))) {
                throw ValidationException::withMessages([
                    'store_id' => 'Store ID and Store Password are required before enabling SSLCommerz.',
                ]);
            }

            $oldState = [
                'is_enabled' => (bool) ($managed?->is_enabled ?? false),
                'environment' => $managed?->environment ?? null,
                'has_store_id' => filled($managed?->credentials['store_id'] ?? null),
                'has_store_password' => filled($managed?->credentials['store_password'] ?? null),
            ];

            $config = PaymentGatewayConfig::query()->updateOrCreate(
                ['provider' => 'sslcommerz'],
                [
                    'is_enabled' => (bool) $data['is_enabled'],
                    'environment' => $data['environment'],
                    'credentials' => $credentials,
                    'updated_by' => $request->user()->id,
                ],
            );

            $activityLog->recordForUser(
                user: $request->user(),
                action: 'payment_gateway.config_updated',
                module: 'payments',
                description: 'SSLCommerz merchant configuration was updated.',
                oldValues: $oldState,
                newValues: [
                    'is_enabled' => (bool) $config->is_enabled,
                    'environment' => $config->environment,
                    'has_store_id' => filled($credentials['store_id'] ?? null),
                    'has_store_password' => filled($credentials['store_password'] ?? null),
                ],
            );

            return $config;
        });

        return response()->json([
            'message' => 'SSLCommerz configuration saved. Merchant credentials remain encrypted and are never returned by this API.',
            'data' => [
                'provider' => 'sslcommerz',
                'is_enabled' => $config->is_enabled,
                'environment' => $config->environment,
                'has_store_id' => filled($config->credentials['store_id'] ?? null),
                'masked_store_id' => $this->mask((string) ($config->credentials['store_id'] ?? '')),
                'has_store_password' => filled($config->credentials['store_password'] ?? null),
                'source' => 'admin_managed',
                'updated_at' => $config->updated_at?->toIso8601String(),
            ],
        ]);
    }

    private function mask(string $value): ?string
    {
        if ($value === '') {
            return null;
        }

        if (strlen($value) <= 5) {
            return str_repeat('*', strlen($value));
        }

        return substr($value, 0, 3).str_repeat('*', max(3, strlen($value) - 5)).substr($value, -2);
    }
}
