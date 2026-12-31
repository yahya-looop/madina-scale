<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\AbandonedCheckoutCapture;
use App\Models\Location;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\User;
use App\Services\FeatureFlagService;
use App\Services\PricingEngine;
use App\Services\SalesOrderService;
use App\Services\StorefrontInventoryAvailability;
use App\Services\CourierRateService;
use App\Services\Payments\StorefrontPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StorefrontCartController extends Controller
{
    public function __construct(private readonly FeatureFlagService $featureFlags) {}

    private function ensureStorefrontEnabled(Request $request): void
    {
        $user = $request->user();
        $context = $request->hasSession() ? $request->session()->getId() : null;

        abort_unless(
            $this->featureFlags->enabled(
                'storefront.checkout.enabled',
                $user instanceof User ? $user : null,
                $context,
            ),
            404,
        );
    }

    public function deliveryQuotes(Request $request, CourierRateService $courierRates): JsonResponse
    {
        $this->ensureStorefrontEnabled($request);
        $data = $request->validate([
            'division' => ['nullable', 'string', 'max:120'],
            'district' => ['nullable', 'string', 'max:120'],
            'area' => ['nullable', 'string', 'max:120'],
            'payment_method' => ['nullable', 'string', 'in:cash_on_delivery,sslcommerz'],
        ]);
        $cart = $this->resolvedCart($request);
        if ($cart === []) {
            return response()->json(['data' => ['zone' => null, 'parcel_weight_grams' => 0, 'quotes' => [], 'recommended_provider_code' => null, 'charge' => '0.00']]);
        }
        $missingWeightItems = collect($cart)->filter(fn (array $item): bool => (int) ($item['shipping_weight_grams'] ?? 0) <= 0);
        if ($missingWeightItems->isNotEmpty()) {
            throw ValidationException::withMessages([
                'delivery' => 'প্রকৃত delivery charge হিসাব করতে Admin থেকে প্রতিটি পণ্যের packed weight (grams) যোগ করুন: '.$missingWeightItems->pluck('product_name')->unique()->implode(', '),
            ]);
        }

        $productWeight = (int) collect($cart)->sum(fn (array $item): int => (int) $item['shipping_weight_grams'] * (int) $item['quantity']);
        $packagingWeight = max(0, (int) app(\App\Services\SettingsService::class)->get('shipping.packaging_weight_grams', 0));
        $weight = $productWeight + $packagingWeight;
        $codAmount = ($data['payment_method'] ?? 'cash_on_delivery') === 'cash_on_delivery'
            ? (float) collect($cart)->sum(fn (array $item): float => (float) $item['price'] * (int) $item['quantity'])
            : 0.0;
        $zone = $this->resolveDeliveryZone((string) ($data['district'] ?? ''), (string) ($data['area'] ?? ''));

        $location = Location::query()->active()->orderByDesc('is_primary')->orderBy('id')->first();
        $quote = $courierRates->quote($zone, $weight, $codAmount, null, $location?->id);
        $quote = $this->applyStorefrontDeliveryCharge(
            $quote,
            $zone,
            (string) ($data['payment_method'] ?? 'cash_on_delivery'),
        );
        $quote['product_weight_grams'] = $productWeight;
        $quote['packaging_weight_grams'] = $packagingWeight;
        return response()->json(['data' => $quote]);
    }

    /**
     * Persist a checkout follow-up draft only after explicit marketing consent.
     * The scheduled processor waits 60 minutes and creates a CRM lead only if
     * no order has been completed for this customer in the meantime.
     */
    public function captureAbandonedCheckout(Request $request): JsonResponse
    {
        $this->ensureStorefrontEnabled($request);

        $data = $request->validate([
            'customer_name' => ['required', 'string', 'max:160'],
            'customer_phone' => ['required', 'string', 'max:40', 'regex:/^(?:\\+?88)?01[3-9]\\d{8}$/'],
            'customer_email' => ['nullable', 'email:rfc', 'max:190'],
            'division' => ['nullable', 'string', 'max:120'],
            'district' => ['nullable', 'string', 'max:120'],
            'area' => ['nullable', 'string', 'max:120'],
            'address_line' => ['nullable', 'string', 'max:500'],
            'marketing_consent' => ['required', 'accepted'],
            'marketing_campaign_id' => ['nullable', 'integer', 'exists:marketing_campaigns,id'],
            'landing_page_url' => ['nullable', 'url', 'max:2048'],
            'utm_source' => ['nullable', 'string', 'max:190'],
            'utm_medium' => ['nullable', 'string', 'max:190'],
            'utm_campaign' => ['nullable', 'string', 'max:190'],
            'gclid' => ['nullable', 'string', 'max:512'],
            'fbclid' => ['nullable', 'string', 'max:512'],
        ]);

        $identity = app(\App\Services\CustomerIdentityService::class);
        $phone = $identity->normalizePhone($data['customer_phone']);
        if (! $phone || ! preg_match('/^01[3-9]\\d{8}$/', $phone)) {
            throw ValidationException::withMessages([
                'customer_phone' => 'Please enter a valid Bangladeshi mobile number.',
            ]);
        }

        // Consent is required before any contact data is persisted for follow-up.
        if (! (bool) $data['marketing_consent']) {
            return response()->json(['message' => 'No follow-up details were saved.'], 202);
        }

        $cart = $this->resolvedCart($request);
        if ($cart === []) {
            return response()->json(['message' => 'Your cart is empty; no checkout draft was saved.'], 202);
        }

        $sessionHash = hash('sha256', $request->session()->getId());
        $cartSnapshot = collect($cart)->map(fn (array $item): array => [
            'variant_id' => (int) $item['variant_id'],
            'product_name' => mb_substr((string) $item['product_name'], 0, 190),
            'quantity' => (int) $item['quantity'],
        ])->values()->all();
        $normalizedEmail = $identity->normalizeEmail($data['customer_email'] ?? null);
        $referer = (string) $request->headers->get('referer', '');
        $attribution = [
            'landing_page_url' => $data['landing_page_url'] ?? null,
            // Keep only the referring host; query strings may contain personal data.
            'referrer_host' => parse_url($referer, PHP_URL_HOST) ?: null,
            'utm_source' => $data['utm_source'] ?? null,
            'utm_medium' => $data['utm_medium'] ?? null,
            'utm_campaign' => $data['utm_campaign'] ?? null,
            'gclid' => $data['gclid'] ?? null,
            'fbclid' => $data['fbclid'] ?? null,
        ];
        $dedupeKey = hash('sha256', $sessionHash.'|'.$phone.'|'.json_encode($cartSnapshot));

        $capture = DB::transaction(function () use ($data, $phone, $normalizedEmail, $sessionHash, $cartSnapshot, $attribution, $dedupeKey): AbandonedCheckoutCapture {
            $lockKey = 'phone:'.hash('sha256', $phone);
            DB::table('customer_identity_locks')->insertOrIgnore([
                'identity_key' => $lockKey, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('customer_identity_locks')->where('identity_key', $lockKey)->lockForUpdate()->first();

            $capture = AbandonedCheckoutCapture::query()->firstOrNew(['dedupe_key' => $dedupeKey]);
            $needsFreshConsentWindow = in_array($capture->status, ['revoked', 'ordered'], true);
            $capture->fill([
                'session_hash' => $sessionHash,
                'name' => trim($data['customer_name']),
                'phone' => $phone,
                'normalized_phone' => $phone,
                'email' => $normalizedEmail,
                'normalized_email' => $normalizedEmail,
                'division' => $data['division'] ?? null,
                'district' => $data['district'] ?? null,
                'area' => $data['area'] ?? null,
                'address_line' => $data['address_line'] ?? null,
                'cart_snapshot' => $cartSnapshot,
                'attribution' => $attribution,
                'marketing_campaign_id' => $data['marketing_campaign_id'] ?? null,
                'marketing_consent' => true,
                'marketing_consent_at' => $needsFreshConsentWindow ? now() : ($capture->marketing_consent_at ?: now()),
                'consent_source' => 'storefront_checkout',
                'status' => $needsFreshConsentWindow ? 'pending' : ($capture->status ?: 'pending'),
            ]);
            $capture->save();

            return $capture;
        }, 3);

        try {
            app(\App\Services\ActivityLogService::class)->recordSystem(
                action: 'storefront.checkout_followup_consent_saved',
                module: 'storefront',
                description: 'A visitor saved consent for abandoned-checkout follow-up.',
                subject: $capture,
                newValues: ['status' => $capture->status, 'marketing_consent' => true],
                metadata: ['source' => 'storefront_checkout'],
            );
        } catch (\Throwable $exception) {
            report($exception);
        }

        return response()->json([
            'message' => 'Checkout follow-up preference saved.',
            'data' => ['capture_id' => $capture->id, 'status' => $capture->status],
        ], 202);
    }

    public function revokeAbandonedCheckoutConsent(Request $request): JsonResponse
    {
        // Consent withdrawal must remain available even when the storefront is paused.
        $data = $request->validate([
            'customer_phone' => ['required', 'string', 'max:40'],
        ]);

        $revoked = app(\App\Services\AbandonedCheckoutService::class)
            ->revokeConsent($data['customer_phone']);

        return response()->json([
            'message' => $revoked > 0
                ? 'Marketing follow-up consent withdrawn.'
                : 'No saved checkout follow-up preference was found.',
        ]);
    }

    public function checkout(Request $request, SalesOrderService $orders, CourierRateService $courierRates, StorefrontInventoryAvailability $inventoryAvailability): JsonResponse
    {
        $this->ensureStorefrontEnabled($request);
        $phoneInput = (string) $request->input('customer_phone', '');
        $phoneInput = strtr($phoneInput, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
        $phoneInput = preg_replace('/[\s-]+/', '', $phoneInput) ?? $phoneInput;
        $request->merge(['customer_phone' => $phoneInput]);

        $data = $request->validate([
            'customer_name' => ['nullable', 'string', 'max:160'],
            'customer_phone' => ['required', 'string', 'max:40', 'regex:/^(?:\+?88)?01[3-9]\d{8}$/'],
            'division' => ['nullable', 'string', 'max:120'],
            'district' => ['nullable', 'string', 'max:120'],
            'area' => ['nullable', 'string', 'max:120'],
            'address_line' => ['nullable', 'string', 'max:500'],
            'recipient_alternative_phone' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'payment_method' => ['required', 'string', 'in:cash_on_delivery,sslcommerz'],
            'customer_preferred_courier_code' => ['nullable', 'string', 'in:steadfast,carrybee,bangladesh_post,pathao,redx'],
            'delivery_selection_mode' => ['required', 'string', 'in:customer_choice,no_preference'],
            'idempotency_key' => ['required', 'string', 'max:100'],
        ]);
        if ($data['payment_method'] === 'sslcommerz' && ! app(StorefrontPaymentService::class)->enabled()) {
            throw ValidationException::withMessages([
                'payment_method' => 'Online payment is temporarily unavailable. Please choose Cash on Delivery.',
            ]);
        }
        $cart = $this->resolvedCart($request);
        if ($cart === []) {
            $lastOrder = $request->session()->get('storefront_last_order');
            if (is_array($lastOrder) && ($lastOrder['idempotency_key'] ?? null) === $data['idempotency_key']) {
                return response()->json(['message' => 'Order already placed.', 'data' => $lastOrder]);
            }
            throw ValidationException::withMessages(['cart' => 'আপনার কার্টে কোনো পণ্য নেই।']);
        }

        $cartVariants = ProductVariant::query()
            ->whereIn('id', collect($cart)->pluck('variant_id'))
            ->where('status', 'active')
            ->get()
            ->keyBy('id');
        foreach ($cart as $item) {
            $variant = $cartVariants->get((int) $item['variant_id']);
            if ($variant) {
                $inventoryAvailability->assertPurchasable($variant, (int) $item['quantity']);
            }
        }

        $missingWeightItems = collect($cart)->filter(fn (array $item): bool => (int) ($item['shipping_weight_grams'] ?? 0) <= 0);
        if ($missingWeightItems->isNotEmpty()) {
            throw ValidationException::withMessages([
                'delivery' => 'অর্ডার করার আগে Admin থেকে প্রতিটি পণ্যের packed weight (grams) যোগ করতে হবে: '.$missingWeightItems->pluck('product_name')->unique()->implode(', '),
            ]);
        }
        $productWeightGrams = (int) collect($cart)->sum(fn (array $item): int => (int) $item['shipping_weight_grams'] * (int) $item['quantity']);
        $packagingWeightGrams = max(0, (int) app(\App\Services\SettingsService::class)->get('shipping.packaging_weight_grams', 0));
        $parcelWeightGrams = $productWeightGrams + $packagingWeightGrams;
        $deliveryZone = $this->resolveDeliveryZone((string) ($data['district'] ?? ''), (string) ($data['area'] ?? ''));
        $courierCode = $data['delivery_selection_mode'] === 'customer_choice' ? ($data['customer_preferred_courier_code'] ?? null) : null;
        if ($data['delivery_selection_mode'] === 'customer_choice' && ! $courierCode) {
            throw ValidationException::withMessages(['customer_preferred_courier_code' => 'Please select an available delivery partner.']);
        }
        $codAmount = $data['payment_method'] === 'cash_on_delivery'
            ? (float) collect($cart)->sum(fn (array $item): float => (float) $item['price'] * (int) $item['quantity'])
            : 0.0;
        $location = Location::query()->active()->orderByDesc('is_primary')->orderBy('id')->first();
        if (! $location) {
            throw ValidationException::withMessages(['cart' => 'এই মুহূর্তে অর্ডার নেওয়া সম্ভব হচ্ছে না। অনুগ্রহ করে পরে চেষ্টা করুন।']);
        }
        $deliveryQuote = $courierRates->quote($deliveryZone, $parcelWeightGrams, $codAmount, $courierCode, (int) $location->id);
        $deliveryQuote = $this->applyStorefrontDeliveryCharge($deliveryQuote, $deliveryZone, $data['payment_method']);
        $assignedCourierCode = $courierCode ?: $deliveryQuote['recommended_provider_code'];

        $identityService = app(\App\Services\CustomerIdentityService::class);
        $phone = $identityService->normalizePhone($data['customer_phone']);
        if (! $phone || ! preg_match('/^01[3-9]\d{8}$/', $phone)) {
            throw ValidationException::withMessages(['customer_phone' => 'Please enter a valid Bangladeshi mobile number.']);
        }
        $providedCustomerName = trim((string) ($data['customer_name'] ?? ''));
        $customerName = $providedCustomerName ?: 'Online Customer';
        $addressLine = trim((string) ($data['address_line'] ?? ''));
        $district = trim((string) ($data['district'] ?? ''));

        $marketingContext = app(\App\Services\MarketingMeasurementService::class)->snapshotFromSession($request);

        [$customer, $order, $orderAlreadyExisted] = DB::transaction(function () use (
            $identityService, $phone, $customerName, $orders, $location, $data, $addressLine, $marketingContext,
            $district, $deliveryQuote, $cart, $request
        ): array {
            $customer = $identityService->resolveCheckout($phone, $customerName);
            $orderAlreadyExisted = SalesOrder::query()
                ->where('idempotency_key', $data['idempotency_key'])
                ->exists();

            $order = $orders->create([
                'location_id' => $location->id,
                'customer_id' => $customer->id,
                'customer_name' => $customerName,
                'customer_phone' => $phone,
                'delivery_address' => implode(', ', array_filter([
                    $addressLine, $data['area'] ?? null, $district, $data['division'] ?? null,
                ])),
                'recipient_alternative_phone' => $data['recipient_alternative_phone'] ?? null,
                'notes' => isset($data['notes']) ? mb_substr(trim((string) $data['notes']), 0, 1000) : null,
                'channel' => 'storefront',
                'checkout_ip_address' => $request->ip(),
                'checkout_user_agent_hash' => hash('sha256', (string) $request->userAgent()),
                'source_type' => 'storefront',
                'marketing_attribution' => $marketingContext['attribution'],
                'marketing_consent' => $marketingContext['consent'],
                'marketing_session_hash' => hash('sha256', $request->session()->getId()),
                'payment_method' => $data['payment_method'],
                'payment_status' => $data['payment_method'] === 'sslcommerz' ? 'pending' : 'unpaid',
                'payment_details' => $data['payment_method'] === 'sslcommerz' ? [
                    'provider' => 'sslcommerz',
                    'initiated_at' => null,
                    'regular_delivery_charge' => $deliveryQuote['regular_charge'] ?? $deliveryQuote['charge'],
                    'prepaid_free_delivery_applied' => ($deliveryQuote['free_delivery_reason'] ?? null) === 'sslcommerz_prepaid',
                ] : null,
                'idempotency_key' => $data['idempotency_key'],
                'items' => collect($cart)->map(fn (array $item): array => [
                    'product_variant_id' => $item['variant_id'],
                    'quantity' => $item['quantity'],
                ])->values()->all(),
            ], null, true);

            if (! $orderAlreadyExisted) {
                $order->forceFill([
                    'marketing_attribution' => $marketingContext['attribution'],
                    'marketing_consent' => $marketingContext['consent'],
                    'marketing_session_hash' => hash('sha256', $request->session()->getId()),
                ])->save();
            }

            return [$customer, $order, $orderAlreadyExisted];
        });

        if ($orderAlreadyExisted && (int) $order->customer_id !== (int) $customer->id) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'This checkout request key is already associated with a different customer. Start a new checkout attempt.',
            ]);
        }

        if ($orderAlreadyExisted && $order->payment_method !== $data['payment_method']) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'This order request was already submitted with a different payment method. Start a new checkout attempt.',
            ]);
        }

        // Keep the pre-delivery order total so a failed prepaid attempt can
        // restore/reapply the free-delivery benefit without double-charging.
        if (! $orderAlreadyExisted && $data['payment_method'] === 'sslcommerz') {
            $paymentDetails = $order->payment_details ?? [];
            $paymentDetails['order_total_before_delivery'] = (string) $order->grand_total;
            $order->forceFill(['payment_details' => $paymentDetails])->save();
        }

        // Delivery amounts are recalculated by Laravel from the active Admin rate rules; client prices are never trusted.
        // An idempotent replay must not add the delivery amount to an order a second time.
        if (! $orderAlreadyExisted) {
            $order->forceFill([
            'delivery_charge' => $deliveryQuote['charge'],
            'parcel_weight_grams' => $parcelWeightGrams,
            'product_weight_grams' => $productWeightGrams,
            'packaging_weight_grams' => $packagingWeightGrams,
            'parcel_weight_snapshot' => [
                'calculation' => 'sum(item_weight_grams * quantity) + fixed_packaging_weight',
                'product_weight_grams' => $productWeightGrams,
                'packaging_weight_grams' => $packagingWeightGrams,
                'parcel_weight_grams' => $parcelWeightGrams,
                'items' => collect($cart)->map(fn (array $item): array => [
                    'variant_id' => $item['variant_id'], 'product_name' => $item['product_name'],
                    'unit_weight_grams' => (int) $item['shipping_weight_grams'], 'quantity' => (int) $item['quantity'],
                ])->values()->all(),
                'snapshotted_at' => now()->toIso8601String(),
            ],
            'delivery_zone' => $deliveryZone,
            'delivery_selection_mode' => $data['delivery_selection_mode'],
            'customer_preferred_courier_code' => $courierCode,
            'system_recommended_courier_code' => $deliveryQuote['recommended_provider_code'],
            'assigned_courier_code' => $assignedCourierCode,
            'delivery_quote_snapshot' => $deliveryQuote,
            'grand_total' => bcadd((string) $order->grand_total, (string) $deliveryQuote['charge'], 2),
        ])->save();
        }

        $order = $order->fresh();
        if (! $orderAlreadyExisted && $order->payment_method === 'cash_on_delivery') {
            try {
                app(\App\Services\MarketingMeasurementService::class)->recordPurchaseIfEligible($order);
                $order->refresh();
            } catch (\Throwable $exception) {
                report($exception);
            }
        }
        if (! $orderAlreadyExisted) {
            try {
                app(\App\Services\ActivityLogService::class)->recordSystem(
                    action: 'storefront.order_placed',
                    module: 'storefront',
                    description: 'A customer placed an order through the storefront.',
                    subject: $order,
                    newValues: [
                        'order_number' => $order->order_number,
                        'payment_method' => $order->payment_method,
                        'payment_status' => $order->payment_status,
                        'grand_total' => (string) $order->grand_total,
                    ],
                    metadata: ['channel' => 'storefront'],
                );
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        try {
            app(\App\Services\AbandonedCheckoutService::class)->markOrdered(
                $request->session()->getId(),
                $phone,
                $customer,
                $order,
            );
        } catch (\Throwable $exception) {
            // Checkout completion must not be blocked by a secondary CRM follow-up link.
            report($exception);
        }
        $request->session()->forget('storefront_cart');
        $request->session()->put('storefront_last_order', [
            'order_number' => $order->order_number,
            'marketing_event_id' => $order->marketing_event_id,
            'customer_phone' => $phone,
            'grand_total' => $order->grand_total,
            'payment_method' => $order->payment_method,
            'payment_status' => $order->payment_status,
            'idempotency_key' => $data['idempotency_key'],
        ]);

        $paymentRedirectUrl = null;
        $paymentError = null;
        $paymentAmount = null;
        $remainingDue = null;
        if ($data['payment_method'] === 'sslcommerz') {
            try {
                $paymentSession = app(StorefrontPaymentService::class)->initiate($order->fresh());
                $paymentRedirectUrl = $paymentSession['redirect_url'];
                $paymentAmount = $paymentSession['amount'] ?? null;
                $remainingDue = $paymentSession['remaining_due'] ?? null;
            } catch (\Throwable $exception) {
                report($exception);
                $paymentError = 'Your order was created but online payment could not start. Please contact support with your order number or choose an available payment method.';
            }
        }
        $order = $order->fresh();

        return response()->json(['message' => 'Your order has been placed.', 'data' => [
            'order_number' => $order->order_number,
            'marketing_event_id' => $order->marketing_event_id,
            'customer_phone' => $phone,
            'grand_total' => $order->grand_total,
            'payment_method' => $order->payment_method,
            'payment_status' => $order->payment_status,
            'delivery_charge' => $order->delivery_charge,
            'assigned_courier_code' => $order->assigned_courier_code,
            'parcel_weight_grams' => $order->parcel_weight_grams,
            'product_weight_grams' => $order->product_weight_grams,
            'packaging_weight_grams' => $order->packaging_weight_grams,
            'redirect_url' => $paymentRedirectUrl,
            'payment_error' => $paymentError,
            'payment_amount' => $paymentAmount,
            'remaining_due' => $remainingDue,
        ]], 201);
    }

    public function retrySslCommerzPayment(Request $request, StorefrontPaymentService $payments): JsonResponse
    {
        $this->ensureStorefrontEnabled($request);
        $data = $request->validate([
            'order_number' => ['required', 'string', 'max:40'],
        ]);
        $lastOrder = $request->session()->get('storefront_last_order');
        if (! is_array($lastOrder) || ! hash_equals((string) ($lastOrder['order_number'] ?? ''), (string) $data['order_number'])) {
            throw ValidationException::withMessages(['order_number' => 'This order is not available in the current checkout session.']);
        }

        $order = SalesOrder::query()
            ->where('order_number', $data['order_number'])
            ->where('customer_phone', (string) ($lastOrder['customer_phone'] ?? ''))
            ->firstOrFail();

        if ($order->payment_method !== 'sslcommerz' || in_array($order->payment_status, ['paid', 'manual_review', 'partially_refunded', 'refunded'], true)) {
            throw ValidationException::withMessages(['payment' => 'This order is not eligible for another SSLCommerz payment attempt.']);
        }

        try {
            $payment = $payments->initiate($order);
        } catch (\RuntimeException $exception) {
            $order->refresh();
            if (in_array($order->payment_status, ['paid', 'partially_paid', 'manual_review'], true)) {
                return response()->json(['data' => [
                    'order_number' => $order->order_number,
                    'payment_status' => $order->payment_status,
                ]]);
            }
            throw ValidationException::withMessages(['payment' => $exception->getMessage()]);
        }

        return response()->json([
            'data' => [
                'order_number' => $order->order_number,
                'payment_status' => $order->payment_status,
                'redirect_url' => $payment['redirect_url'],
                'transaction_id' => $payment['transaction_id'],
                'amount' => $payment['amount'],
                'remaining_due' => $payment['remaining_due'],
            ],
        ]);
    }

    private function resolveDeliveryZone(string $district, string $area): string
    {
        $districtName = mb_strtolower(trim($district));
        $areaName = mb_strtolower(trim($area));
        $remoteDistricts = [
            'bandarban', 'khagrachhari', 'rangamati', 'bhola', 'patuakhali',
            'barguna', 'sunamganj', 'কক্সবাজার', 'বান্দরবান', 'খাগড়াছড়ি',
            'রাঙ্গামাটি', 'ভোলা', 'পটুয়াখালী', 'বরগুনা', 'সুনামগঞ্জ',
        ];

        foreach ($remoteDistricts as $name) {
            if (str_contains($districtName, $name)) {
                return 'remote_special';
            }
        }

        $dhakaCityAreas = app(\App\Services\SettingsService::class)->get(
            'shipping.dhaka_city_areas',
            [
                'dhaka city', 'dhaka metropolitan', 'gulshan', 'banani', 'uttara', 'dhanmondi', 'mirpur',
                'mohammadpur', 'tejgaon', 'motijheel', 'paltan', 'ramna',
                'badda', 'bashundhara', 'lalbagh', 'jatrabari', 'khilgaon',
                'shyamoli', 'farmgate', 'wari', 'old dhaka',
                'ঢাকা সিটি', 'ঢাকা মহানগর', 'গুলশান', 'বনানী', 'উত্তরা', 'ধানমন্ডি', 'মিরপুর',
                'মোহাম্মদপুর', 'তেজগাঁও', 'মতিঝিল', 'পল্টন', 'রমনা',
                'বাড্ডা', 'বসুন্ধরা', 'লালবাগ', 'যাত্রাবাড়ী', 'খিলগাঁও',
            ],
        );

        if (is_string($dhakaCityAreas)) {
            $dhakaCityAreas = array_filter(array_map('trim', explode(',', $dhakaCityAreas)));
        }
        foreach (is_array($dhakaCityAreas) ? $dhakaCityAreas : [] as $name) {
            $normalized = mb_strtolower(trim((string) $name));
            if ($normalized !== '' && str_contains($areaName, $normalized)) {
                return 'inside_dhaka';
            }
        }

        // The full Dhaka district is not treated as Dhaka City. Unknown or
        // non-metropolitan areas are billed using the outside-city tariff.
        return 'outside_dhaka';
    }

    /**
     * Apply the public storefront tariff while retaining courier availability
     * and recommendation data from the existing courier-rate engine.
     *
     * @param array<string, mixed> $quote
     * @return array<string, mixed>
     */
    private function applyStorefrontDeliveryCharge(array $quote, string $zone, string $paymentMethod): array
    {
        $settings = app(\App\Services\SettingsService::class);
        $freeDeliveryEnabled = (bool) $settings->get('shipping.free_delivery_on_sslcommerz', true);
        $isEligiblePrepaid = $paymentMethod === 'sslcommerz'
            && $freeDeliveryEnabled
            && app(StorefrontPaymentService::class)->enabled();

        $charge = match ($zone) {
            'inside_dhaka' => (float) $settings->get('shipping.storefront_inside_dhaka_charge', 70),
            'remote_special' => (float) $settings->get('shipping.storefront_remote_charge', 135),
            default => (float) $settings->get('shipping.storefront_outside_dhaka_charge', 135),
        };
        if ($isEligiblePrepaid) {
            $charge = 0.0;
            $quote['free_delivery_reason'] = 'sslcommerz_prepaid';
        }

        $regularCharge = number_format($charge, 2, '.', '');
        $formatted = $isEligiblePrepaid ? '0.00' : $regularCharge;
        $quote['regular_charge'] = $regularCharge;
        $quote['charge'] = $formatted;
        $quote['quotes'] = collect($quote['quotes'] ?? [])->map(function (array $item) use ($formatted): array {
            if ($item['is_available'] ?? false) {
                $item['charge'] = $formatted;
            }
            return $item;
        })->all();
        $quote['available_quotes'] = collect($quote['available_quotes'] ?? [])
            ->map(fn (array $item): array => array_merge($item, ['charge' => $formatted]))->all();
        $quote['storefront_tariff'] = true;

        return $quote;
    }

    /** @return array<int, array<string, mixed>> */
    private function resolvedCart(Request $request): array
    {
        $cart = $request->session()->get('storefront_cart', []);
        if (! is_array($cart) || $cart === []) {
            return [];
        }

        // Bound storefront query size even for legacy sessions created before
        // the cart-line cap was introduced.
        $cart = array_slice($cart, 0, 100, true);
        $variants = ProductVariant::query()->with(['product.primaryMedia'])
            ->whereIn('id', array_keys($cart))->where('status', 'active')->get()->keyBy('id');
        $items = [];
        foreach ($cart as $id => $quantity) {
            $variant = $variants[(int) $id] ?? null;
            if (! $variant || $variant->product->status !== 'active' || $variant->product->visibility !== 'visible') {
                continue;
            }
            $items[] = [
                'variant_id' => $variant->id,
                'product_name' => $variant->product->name,
                'variant_name' => $variant->name ?: 'Standard',
                'sku' => $variant->sku ?: $variant->product->sku,
                'price' => app(PricingEngine::class)->flashSalePriceForVariant($variant->id) ?? $variant->effectiveSellingPrice(),
                'shipping_weight_grams' => $variant->shipping_weight_override_grams ?? $variant->product->shipping_weight_grams,
                'quantity' => min(99, max(1, (int) $quantity)),
            ];
        }

        return $items;
    }
}
