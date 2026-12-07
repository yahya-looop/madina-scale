<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Location;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\User;
use App\Services\FeatureFlagService;
use App\Services\PricingEngine;
use App\Services\SalesOrderService;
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
            'payment_method' => ['nullable', 'string', 'in:cash_on_delivery,bank_transfer,sslcommerz'],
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

        $quote = $courierRates->quote($zone, $weight, $codAmount);
        $quote = $this->applyStorefrontDeliveryCharge(
            $quote,
            $zone,
            (string) ($data['payment_method'] ?? 'cash_on_delivery'),
        );
        $quote['product_weight_grams'] = $productWeight;
        $quote['packaging_weight_grams'] = $packagingWeight;
        return response()->json(['data' => $quote]);
    }

    public function checkout(Request $request, SalesOrderService $orders, CourierRateService $courierRates): JsonResponse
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
            'notes' => ['nullable', 'string', 'max:1000'],
            'payment_method' => ['required', 'string', 'in:cash_on_delivery,bank_transfer,sslcommerz'],
            'customer_preferred_courier_code' => ['nullable', 'string', 'in:steadfast,carrybee,bangladesh_post,pathao,redx'],
            'delivery_selection_mode' => ['required', 'string', 'in:customer_choice,no_preference'],
            'bank_sender_account' => ['required_if:payment_method,bank_transfer', 'nullable', 'string', 'max:80'],
            'bank_transaction_reference' => ['required_if:payment_method,bank_transfer', 'nullable', 'string', 'max:120'],
            'bank_transfer_amount' => ['required_if:payment_method,bank_transfer', 'nullable', 'numeric', 'gt:0', 'decimal:0,2'],
            'idempotency_key' => ['required', 'string', 'max:100'],
        ]);
        if ($data['payment_method'] === 'sslcommerz' && ! app(StorefrontPaymentService::class)->enabled()) {
            throw ValidationException::withMessages([
                'payment_method' => 'Online payment is temporarily unavailable. Please choose Cash on Delivery or Bank Transfer.',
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
        $deliveryQuote = $courierRates->quote($deliveryZone, $parcelWeightGrams, $codAmount, $courierCode);
        $deliveryQuote = $this->applyStorefrontDeliveryCharge($deliveryQuote, $deliveryZone, $data['payment_method']);
        $assignedCourierCode = $courierCode ?: $deliveryQuote['recommended_provider_code'];
        $location = Location::query()->active()->orderByDesc('is_primary')->orderBy('id')->first();
        if (! $location) {
            throw ValidationException::withMessages(['cart' => 'এই মুহূর্তে অর্ডার নেওয়া সম্ভব হচ্ছে না। অনুগ্রহ করে পরে চেষ্টা করুন।']);
        }

        $phone = preg_replace('/\D+/', '', $data['customer_phone']) ?? '';
        if (strlen($phone) === 13 && str_starts_with($phone, '880')) {
            $phone = '0'.substr($phone, 3);
        } elseif (strlen($phone) === 14 && str_starts_with($phone, '880')) {
            $phone = '0'.substr($phone, 3);
        }
        $providedCustomerName = trim((string) ($data['customer_name'] ?? ''));
        $customerName = $providedCustomerName ?: 'Online Customer';
        $addressLine = trim((string) ($data['address_line'] ?? ''));
        $district = trim((string) ($data['district'] ?? ''));
        $customer = Customer::query()->where('phone', $phone)->first();
        if (! $customer) {
            $customer = Customer::query()->create([
                'customer_code' => 'CUS-'.now()->format('ym').'-'.Str::upper(Str::random(6)),
                'name' => $customerName,
                'phone' => $phone,
                'address_line' => $addressLine ?: null,
                'area' => $data['area'] ?? null,
                'district' => $district ?: null,
                'division' => $data['division'] ?? null,
                'status' => 'active',
            ]);
        } else {
            $customer->fill([
                'name' => $providedCustomerName ?: $customer->name,
                'address_line' => $addressLine ?: $customer->address_line,
                'area' => filled($data['area'] ?? null) ? $data['area'] : $customer->area,
                'district' => $district ?: $customer->district,
                'division' => filled($data['division'] ?? null) ? $data['division'] : $customer->division,
            ])->save();
        }

        $paymentDetails = $data['payment_method'] === 'bank_transfer' ? [
            'sender_account' => trim((string) $data['bank_sender_account']),
            'transaction_reference' => trim((string) $data['bank_transaction_reference']),
            'declared_amount' => number_format((float) $data['bank_transfer_amount'], 2, '.', ''),
            'submitted_at' => now()->toIso8601String(),
        ] : null;

        $orderAlreadyExisted = SalesOrder::query()
            ->where('idempotency_key', $data['idempotency_key'])
            ->exists();

        $order = $orders->create([
            'location_id' => $location->id,
            'customer_id' => $customer->id,
            'customer_name' => $customerName,
            'customer_phone' => $phone,
            'notes' => mb_substr(trim(implode("\n", array_filter([$data['notes'] ?? null, $addressLine !== '' ? 'Delivery address: '.implode(', ', array_filter([$addressLine, $data['area'] ?? null, $district, $data['division'] ?? null])) : null]))), 0, 1000) ?: null,
            'channel' => 'storefront',
            'payment_method' => $data['payment_method'],
            'payment_status' => match ($data['payment_method']) { 'bank_transfer' => 'awaiting_verification', 'sslcommerz' => 'pending', default => 'unpaid' },
            'payment_details' => $data['payment_method'] === 'sslcommerz' ? [
                'provider' => 'sslcommerz',
                'initiated_at' => null,
                'regular_delivery_charge' => $deliveryQuote['regular_charge'] ?? $deliveryQuote['charge'],
                'prepaid_free_delivery_applied' => ($deliveryQuote['free_delivery_reason'] ?? null) === 'sslcommerz_prepaid',
            ] : $paymentDetails,
            'idempotency_key' => $data['idempotency_key'],
            'items' => collect($cart)->map(fn (array $item): array => [
                'product_variant_id' => $item['variant_id'],
                'quantity' => $item['quantity'],
            ])->values()->all(),
        ], null, true);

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
        $request->session()->forget('storefront_cart');
        $request->session()->put('storefront_last_order', [
            'order_number' => $order->order_number,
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
