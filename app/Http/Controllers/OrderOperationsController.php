<?php

namespace App\Http\Controllers;

use App\Models\CourierProvider;
use App\Models\SalesOrder;
use App\Models\SalesOrderRiskAssessment;
use App\Models\SalesOrderShipment;
use App\Models\SalesOrderStatusHistory;
use App\Services\CourierIntegrationService;
use App\Services\Couriers\SteadfastTrackingService;
use App\Services\LocationInventoryAccessService;
use App\Services\OrderPhoneVerificationService;
use App\Services\OrderRiskService;
use App\Services\OrderSmsService;
use App\Services\SalesRevenueRecognitionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class OrderOperationsController extends Controller
{
    public function __construct(private readonly LocationInventoryAccessService $locationAccess, private readonly OrderRiskService $risk, private readonly OrderSmsService $sms, private readonly OrderPhoneVerificationService $verification, private readonly CourierIntegrationService $couriers) {}

    public function assessRisk(Request $request, SalesOrder $order): JsonResponse
    {
        // Creating an assessment is a state-changing risk operation, not a read.
        $this->locationAccess->assertManage($request->user(), (int) $order->location_id);
        $assessment = $this->risk->assess($order);

        return response()->json(['message' => 'Risk assessment completed.', 'data' => $assessment]);
    }

    public function reviewRisk(Request $request, SalesOrderRiskAssessment $assessment): JsonResponse
    {
        $this->locationAccess->assertManage($request->user(), (int) $assessment->order->location_id);
        $data = $request->validate(['decision' => ['required', Rule::in(['allow', 'verify', 'manual_review', 'reject'])], 'review_note' => ['required', 'string', 'min:3', 'max:1000']]);
        $assessment->update(['decision' => $data['decision'], 'review_note' => trim($data['review_note']), 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);

        return response()->json(['message' => 'Risk review saved.', 'data' => $assessment->refresh()]);
    }

    public function sendSms(Request $request, SalesOrder $order): JsonResponse
    {
        $this->locationAccess->assertManage($request->user(), (int) $order->location_id);
        $data = $request->validate(['event' => ['required', Rule::in(['confirmed', 'shipment_booked', 'delivered'])], 'message' => ['nullable', 'string', 'max:1000']]);
        $log = $data['message'] ?? null
            ? $this->sms->send($order, $data['event'], $data['message'])
            : $this->sms->sendOrderEvent($order, $data['event']);

        return response()->json(['message' => 'SMS request processed; check status for gateway delivery confirmation.', 'data' => $log], 202);
    }

    public function requestPhoneVerification(Request $request, SalesOrder $order): JsonResponse
    {
        $this->locationAccess->assertManage($request->user(), (int) $order->location_id);
        $this->verification->send($order);

        return response()->json(['message' => 'Verification code requested. Delivery depends on SMS gateway configuration.'], 202);
    }

    public function verifyPhone(Request $request, SalesOrder $order): JsonResponse
    {
        $this->locationAccess->assertManage($request->user(), (int) $order->location_id);
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $this->verification->verify($order, $data['code']);

        return response()->json(['message' => 'Customer phone verified.']);
    }

    /**
     * Refresh and summarize the courier history for the same customer phone.
     *
     * The current integrations expose consignment-level tracking for Steadfast,
     * not a provider-wide phone lookup API. Other courier rows are therefore
     * included from verified webhooks / saved provider responses and clearly
     * marked with their last synchronization source.
     */
    public function customerCourierHistory(
        Request $request,
        SalesOrder $order,
        SteadfastTrackingService $steadfastTracking,
    ): JsonResponse {
        return $this->buildCustomerCourierHistory($request, $order, $steadfastTracking, false);
    }

    public function refreshCustomerCourierHistory(
        Request $request,
        SalesOrder $order,
        SteadfastTrackingService $steadfastTracking,
    ): JsonResponse {
        return $this->buildCustomerCourierHistory($request, $order, $steadfastTracking, true);
    }

    private function buildCustomerCourierHistory(
        Request $request,
        SalesOrder $order,
        SteadfastTrackingService $steadfastTracking,
        bool $refreshProviders,
    ): JsonResponse {
        if ($refreshProviders) {
            $this->locationAccess->assertManage($request->user(), (int) $order->location_id);
        } else {
            $this->locationAccess->assertView($request->user(), (int) $order->location_id);
        }

        $phone = preg_replace('/\D+/', '', (string) $order->customer_phone) ?: '';
        if (strlen($phone) < 10) {
            return response()->json([
                'message' => 'A valid customer phone number is required to review courier history.',
                'data' => [
                    'phone' => $order->customer_phone,
                    'orders_count' => 0,
                    'received_count' => 0,
                    'cancelled_count' => 0,
                    'returned_count' => 0,
                    'failed_count' => 0,
                    'active_count' => 0,
                    'recent_orders' => [],
                    'provider_breakdown' => [],
                    'sync' => ['refreshed' => 0, 'failed' => 0, 'unsupported' => 0],
                    'coverage_note' => 'No usable customer phone number is saved on this order.',
                    'checked_at' => now()->toIso8601String(),
                ],
            ], 422);
        }

        $historyQuery = SalesOrder::query()
            ->where(function ($query) use ($order): void {
                $query->where('customer_phone', $order->customer_phone);
                if ($order->customer_id) {
                    $query->orWhere('customer_id', $order->customer_id);
                }
            });
        $this->locationAccess->scopeViewable($historyQuery, $request->user());

        $orders = $historyQuery
            ->with(['shipments'])
            ->latest('created_at')
            ->get();

        $sync = ['refreshed' => 0, 'failed' => 0, 'unsupported' => 0];
        if ($refreshProviders) {
            $activeShipments = $orders->flatMap(fn (SalesOrder $historyOrder) => $historyOrder->shipments)
                ->filter(fn (SalesOrderShipment $shipment) => in_array(
                    $shipment->status,
                    ['booking', 'queued', 'booked', 'in_transit', 'at_courier', 'delivery_failed', 'partially_delivered'],
                    true,
                ))
                ->sortByDesc('id')
                ->take(20);

            foreach ($activeShipments as $shipment) {
                if ($shipment->provider !== 'steadfast') {
                    $sync['unsupported']++;
                    continue;
                }

                try {
                    $steadfastTracking->sync($shipment);
                    $sync['refreshed']++;
                } catch (\Throwable $exception) {
                    report($exception);
                    $sync['failed']++;
                }
            }

        }

        // Re-read after provider refresh so the summary reflects newly applied statuses.
        $historyQuery = SalesOrder::query()
            ->where(function ($query) use ($order): void {
                $query->where('customer_phone', $order->customer_phone);
                if ($order->customer_id) {
                    $query->orWhere('customer_id', $order->customer_id);
                }
            });
        $this->locationAccess->scopeViewable($historyQuery, $request->user());
        $orders = $historyQuery->with(['shipments'])->latest('created_at')->get();

        $shipments = $orders->flatMap(fn (SalesOrder $historyOrder) => $historyOrder->shipments);
        $shipmentStatusByOrder = $shipments->groupBy('sales_order_id');
        $hasShipmentStatus = static function (SalesOrder $historyOrder, array $statuses) use ($shipmentStatusByOrder): bool {
            return $shipmentStatusByOrder->get($historyOrder->id, collect())
                ->contains(fn (SalesOrderShipment $shipment) => in_array($shipment->status, $statuses, true));
        };

        $receivedCount = $orders->filter(fn (SalesOrder $historyOrder) => $hasShipmentStatus($historyOrder, ['delivered']))->count();
        $returnedCount = $orders->filter(fn (SalesOrder $historyOrder) => $hasShipmentStatus($historyOrder, ['returned']))->count();
        $cancelledCount = $orders->filter(fn (SalesOrder $historyOrder) => $historyOrder->status === 'cancelled'
            || $hasShipmentStatus($historyOrder, ['cancelled']))->count();
        $failedCount = $orders->filter(fn (SalesOrder $historyOrder) => $hasShipmentStatus($historyOrder, ['delivery_failed']))->count();
        $activeCount = $orders->filter(fn (SalesOrder $historyOrder) => $hasShipmentStatus($historyOrder, [
            'booking', 'queued', 'booked', 'in_transit', 'at_courier', 'partially_delivered',
        ]))->count();

        $providerBreakdown = $shipments->groupBy('provider')->map(function ($providerShipments, $provider) {
            return [
                'provider' => (string) $provider,
                'shipments' => $providerShipments->count(),
                'delivered' => $providerShipments->where('status', 'delivered')->count(),
                'returned' => $providerShipments->where('status', 'returned')->count(),
                'cancelled' => $providerShipments->where('status', 'cancelled')->count(),
                'active' => $providerShipments->whereIn('status', ['booking', 'queued', 'booked', 'in_transit', 'at_courier', 'partially_delivered'])->count(),
            ];
        })->values();

        $shipmentIds = $shipments->pluck('id')->all();
        $lastCourierEvents = $shipmentIds
            ? DB::table('sales_order_shipment_events')
                ->whereIn('sales_order_shipment_id', $shipmentIds)
                ->select('sales_order_shipment_id')
                ->selectRaw('MAX(received_at) as last_received_at')
                ->groupBy('sales_order_shipment_id')
                ->pluck('last_received_at', 'sales_order_shipment_id')
            : collect();

        $recentOrders = $orders->take(12)->map(function (SalesOrder $historyOrder) use ($lastCourierEvents) {
            $latestShipment = $historyOrder->shipments->sortByDesc('id')->first();
            $metadata = is_array($latestShipment?->metadata) ? $latestShipment->metadata : [];
            $lastCheckedAt = data_get($metadata, 'tracking_sync.checked_at')
                ?? ($latestShipment ? $lastCourierEvents->get($latestShipment->id) : null);
            $syncSource = data_get($metadata, 'tracking_sync.checked_at')
                ? 'live_api'
                : ($lastCheckedAt ? 'provider_event' : 'saved_record');
            return [
                'id' => $historyOrder->id,
                'order_number' => $historyOrder->order_number,
                'order_status' => $historyOrder->status,
                'created_at' => $historyOrder->created_at?->toIso8601String(),
                'grand_total' => (string) $historyOrder->grand_total,
                'courier' => $latestShipment ? [
                    'provider' => $latestShipment->provider,
                    'status' => $latestShipment->status,
                    'tracking_code' => $latestShipment->tracking_code,
                    'last_checked_at' => $lastCheckedAt,
                    'sync_source' => $syncSource,
                    'last_error' => $latestShipment->last_error,
                ] : null,
            ];
        })->values();

        $providerNames = $providerBreakdown->pluck('provider')->all();
        $unsupportedProviders = array_values(array_diff($providerNames, ['steadfast', 'manual']));
        $coverageNote = ! $refreshProviders
            ? 'Showing the latest saved order, courier webhook and tracking records. Use Refresh courier history to query active Steadfast consignments; other providers update through their configured authenticated webhooks.'
            : ($unsupportedProviders
                ? 'Steadfast consignments were refreshed from its tracking API. Other providers are shown from saved webhook/provider records; their current integration does not expose a verified customer-phone history lookup in this application.'
                : 'Steadfast consignments were refreshed from its tracking API where active references were available. Manual records use the saved audited status history.');

        return response()->json([
            'message' => 'Customer order and courier history refreshed.',
            'data' => [
                'phone' => $order->customer_phone,
                'orders_count' => $orders->count(),
                'received_count' => $receivedCount,
                'cancelled_count' => $cancelledCount,
                'returned_count' => $returnedCount,
                'failed_count' => $failedCount,
                'active_count' => $activeCount,
                'without_courier_count' => $orders->filter(fn (SalesOrder $historyOrder) => $historyOrder->shipments->isEmpty())->count(),
                'provider_breakdown' => $providerBreakdown,
                'recent_orders' => $recentOrders,
                'sync' => $sync,
                'coverage_note' => $coverageNote,
                'checked_at' => now()->toIso8601String(),
            ],
        ]);
    }

    public function shipments(Request $request, SalesOrder $order): JsonResponse
    {
        $this->locationAccess->assertView($request->user(), (int) $order->location_id);

        return response()->json(['data' => $order->shipments()->latest('id')->get()]);
    }

    public function bookShipment(Request $request, SalesOrder $order): JsonResponse
    {
        $this->locationAccess->assertManage($request->user(), (int) $order->location_id);
        $data = $request->validate([
            'provider' => ['required', Rule::in(['steadfast', 'redx', 'pathao', 'carrybee', 'custom'])],
            'idempotency_key' => ['required', 'string', 'max:100'],
            'recipient_name' => ['nullable', 'string', 'max:160'], 'recipient_phone' => ['nullable', 'string', 'max:40'],
            'recipient_address' => ['required', 'string', 'max:500'],
            'cod_amount' => ['nullable', 'numeric', 'min:0', 'max:'.max(0, (float) $order->grand_total)],
            'delivery_area' => ['nullable', 'integer', 'min:1'],
        ]);
        if ($order->status !== 'fulfilled') {
            return response()->json(['message' => 'Prepare every ordered unit before booking a courier shipment. The order must be Ready for Courier.'], 422);
        }
        if ($data['provider'] === 'redx' && empty($data['delivery_area'])) {
            return response()->json(['message' => 'REDX requires a valid delivery area ID from your merchant account.'], 422);
        }
        if (! empty($data['delivery_area'])) {
            $data['metadata']['delivery_area'] = $data['delivery_area'];
        }
        // Handle idempotent replays before triggering any customer-facing side effects.
        // A previously failed/unfinished booking must never be represented as successful.
        $existingShipment = SalesOrderShipment::query()
            ->where('provider', $data['provider'])
            ->where('idempotency_key', $data['idempotency_key'])
            ->first();

        if ($existingShipment) {
            if ((int) $existingShipment->sales_order_id !== (int) $order->id) {
                // Keep the service's canonical cross-order idempotency validation.
                $this->couriers->book($order, $data['provider'], $data, (int) $request->user()->id);
            }

            if ($existingShipment->status === 'failed') {
                return response()->json([
                    'message' => 'The previous courier booking failed. Review the shipment record before starting a controlled retry.',
                    'data' => $existingShipment,
                ], 422);
            }

            if ($existingShipment->status === 'booking') {
                return response()->json([
                    'message' => 'A courier booking attempt is already in progress or requires reconciliation. Do not retry it blindly.',
                    'data' => $existingShipment,
                ], 202);
            }

            if (! in_array($existingShipment->status, ['booked', 'in_transit', 'partially_delivered', 'delivered'], true)) {
                return response()->json([
                    'message' => 'The existing shipment is not in a state that can be treated as a successful booking.',
                    'data' => $existingShipment,
                ], 422);
            }

            return response()->json([
                'message' => 'Existing shipment returned; no new courier booking or SMS was created.',
                'data' => $existingShipment,
            ], 200);
        }

        $activeShipment = SalesOrderShipment::query()->where('sales_order_id', $order->id)
            ->whereNotIn('status', ['cancelled', 'returned'])->latest('id')->first();
        if ($activeShipment) {
            return response()->json([
                'message' => 'This order already has a courier shipment. Reconcile or complete its cancellation/return before booking another consignment.',
                'data' => $activeShipment,
            ], 409);
        }

        $shipment = $this->couriers->book($order, $data['provider'], $data, (int) $request->user()->id);
        if ($shipment->status !== 'booked') {
            return response()->json([
                'message' => 'Courier booking did not reach a confirmed booked state.',
                'data' => $shipment,
            ], 422);
        }

        if ($order->customer_phone) {
            $this->sms->send($order, 'shipment_booked', 'আপনার অর্ডার '.$order->order_number.' কুরিয়ারে বুক করা হয়েছে। ট্র্যাকিং: '.($shipment->tracking_code ?: 'কুরিয়ার ট্র্যাকিং আপডেট অপেক্ষমাণ।'));
        }

        return response()->json(['message' => 'Shipment booking processed.', 'data' => $shipment], 201);
    }

    public function retryShipment(Request $request, SalesOrder $order, SalesOrderShipment $shipment): JsonResponse
    {
        $this->locationAccess->assertManage($request->user(), (int) $order->location_id);
        abort_unless((int) $shipment->sales_order_id === (int) $order->id, 404);
        if ($order->status !== 'fulfilled') {
            return response()->json(['message' => 'Shipment retry is available only while the order is Ready for Courier.'], 422);
        }

        $data = $request->validate([
            'confirm_no_existing_shipment' => ['required', 'accepted'],
            'retry_reason' => ['required', 'string', 'min:10', 'max:1000'],
        ]);

        // Serialize retry requests. Never start a second attempt while another request is booking.
        $locked = DB::transaction(function () use ($shipment): SalesOrderShipment {
            $locked = SalesOrderShipment::query()->lockForUpdate()->findOrFail($shipment->id);
            if ($locked->status !== 'failed') {
                abort(response()->json([
                    'message' => 'Only failed shipments can be retried; booking or successful shipments require reconciliation instead.',
                    'data' => $locked,
                ], $locked->status === 'booking' ? 202 : 422));
            }
            $locked->update(['status' => 'booking']);

            return $locked->fresh();
        });

        $retried = $this->couriers->retryFailed($locked, (int) $request->user()->id, trim($data['retry_reason']));
        if ($retried->status !== 'booked') {
            return response()->json(['message' => 'Courier retry did not reach a confirmed booked state.', 'data' => $retried], 422);
        }

        // Retry success is audited in shipment metadata; don't emit another booking SMS automatically.
        return response()->json(['message' => 'Courier retry succeeded. No additional booking SMS was sent.', 'data' => $retried], 200);
    }

    public function manualBookShipment(Request $request, SalesOrder $order): JsonResponse
    {
        $this->locationAccess->assertManage($request->user(), (int) $order->location_id);
        $data = $request->validate([
            'idempotency_key' => ['required','string','max:100'],
            'tracking_code' => ['required','string','max:160'],
            'recipient_name' => ['nullable','string','max:160'],
            'recipient_phone' => ['nullable','string','max:40'],
            'recipient_address' => ['required','string','max:500'],
            'cod_amount' => ['required','numeric','min:0','max:'.max(0, (float) $order->grand_total)],
            'reason' => ['required','string','min:10','max:1000'],
        ]);
        if ($order->status !== 'fulfilled') {
            return response()->json(['message' => 'Prepare every ordered unit before recording a courier handover.'], 422);
        }
        if (blank($data['recipient_phone'] ?? $order->customer_phone)) {
            throw ValidationException::withMessages(['recipient_phone' => 'A recipient phone number is required for courier booking.']);
        }
        $booking = DB::transaction(function () use ($request, $order, $data): array {
            $lockedOrder = SalesOrder::query()->lockForUpdate()->findOrFail($order->id);
            $existing = SalesOrderShipment::query()->where('provider', 'manual')->where('idempotency_key', $data['idempotency_key'])->lockForUpdate()->first();
            if ($existing) {
                abort_unless((int) $existing->sales_order_id === (int) $order->id, 422, 'This idempotency key belongs to another order.');
                return ['shipment' => $existing, 'created' => false];
            }
            $active = SalesOrderShipment::query()->where('sales_order_id', $lockedOrder->id)->whereNotIn('status', ['cancelled', 'returned'])->exists();
            abort_if($active, 422, 'This order already has an active courier shipment. Reconcile it before creating a manual booking.');
            $duplicateTracking = SalesOrderShipment::query()->where('provider', 'manual')->where('tracking_code', trim($data['tracking_code']))->exists();
            abort_if($duplicateTracking, 422, 'This manual courier reference is already assigned to another shipment.');
            $shipment = SalesOrderShipment::query()->create([
                'sales_order_id' => $lockedOrder->id, 'provider' => 'manual', 'idempotency_key' => $data['idempotency_key'],
                'tracking_code' => trim($data['tracking_code']), 'status' => 'booked',
                'recipient_name' => $data['recipient_name'] ?? $lockedOrder->customer_name,
                'recipient_phone' => $data['recipient_phone'] ?? $lockedOrder->customer_phone,
                'recipient_address' => trim($data['recipient_address']), 'cod_amount' => $data['cod_amount'],
                'booked_at' => now(), 'created_by' => $request->user()->id,
                'metadata' => ['manual_booking' => ['reason' => trim($data['reason']), 'actor_id' => $request->user()->id, 'created_at' => now()->toIso8601String()]],
            ]);
            DB::table('sales_order_shipment_events')->insert([
                'sales_order_shipment_id' => $shipment->id, 'provider' => 'manual',
                'event_hash' => hash('sha256', 'manual-booking|'.$shipment->id.'|'.$data['idempotency_key']),
                'previous_status' => null, 'received_status' => 'booked', 'outcome' => 'applied',
                'payload' => json_encode(['reason' => trim($data['reason']), 'tracking_code' => trim($data['tracking_code']), 'actor_id' => $request->user()->id], JSON_THROW_ON_ERROR),
                'received_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            return ['shipment' => $shipment, 'created' => true];
        });
        /** @var SalesOrderShipment $shipment */
        $shipment = $booking['shipment'];
        return response()->json(['message' => $booking['created'] ? 'Manual courier booking recorded with audit history.' : 'Existing manual courier booking returned; no duplicate record was created.', 'data' => $shipment], $booking['created'] ? 201 : 200);
    }

    public function requestShipmentReturn(Request $request, SalesOrder $order, SalesOrderShipment $shipment): JsonResponse
    {
        $this->locationAccess->assertManage($request->user(), (int) $order->location_id);
        abort_unless((int) $shipment->sales_order_id === (int) $order->id, 404);
        $data = $request->validate(['reason' => ['required','string','min:5','max:1000'], 'idempotency_key' => ['required','string','max:100']]);
        $locked = DB::transaction(function () use ($shipment, $request, $data): SalesOrderShipment {
            $locked = SalesOrderShipment::query()->lockForUpdate()->findOrFail($shipment->id);
            $metadata = is_array($locked->metadata) ? $locked->metadata : [];
            $existing = $metadata['return_request'] ?? null;
            if (is_array($existing) && in_array(($existing['status'] ?? ''), ['requesting', 'submitted', 'manual_review'], true)) {
                abort(409, 'A return request already exists or requires provider reconciliation.');
            }
            if (is_array($existing) && ($existing['idempotency_key'] ?? null) === $data['idempotency_key']) {
                abort(409, 'This return request idempotency key has already been used.');
            }
            abort_unless($locked->provider === 'steadfast' && in_array($locked->status, ['booked','in_transit','delivery_failed','delivered'], true), 422, 'Only eligible Steadfast shipments can request a return.');
            $metadata['return_request'] = ['idempotency_key' => $data['idempotency_key'], 'reason' => trim($data['reason']), 'status' => 'requesting', 'requested_by' => $request->user()->id, 'requested_at' => now()->toIso8601String()];
            $locked->update(['metadata' => $metadata]);
            return $locked->fresh();
        });
        try {
            $providerResponse = $this->couriers->requestSteadfastReturn($locked, trim($data['reason']));
            $metadata = is_array($locked->metadata) ? $locked->metadata : [];
            $metadata['return_request']['status'] = 'submitted';
            $metadata['return_request']['provider_response'] = $providerResponse;
            $locked->update(['metadata' => $metadata]);
            DB::table('sales_order_shipment_events')->insertOrIgnore([
                'sales_order_shipment_id' => $locked->id, 'provider' => 'manual',
                'event_hash' => hash('sha256', 'return-request|'.$locked->id.'|'.$data['idempotency_key']),
                'previous_status' => $locked->status, 'received_status' => 'return_requested', 'outcome' => 'applied',
                'payload' => json_encode(['reason' => trim($data['reason']), 'provider' => 'steadfast', 'provider_response' => $providerResponse, 'actor_id' => $request->user()->id], JSON_THROW_ON_ERROR),
                'received_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            $metadata = is_array($locked->fresh()->metadata) ? $locked->fresh()->metadata : [];
            if (isset($metadata['return_request'])) {
                $metadata['return_request']['status'] = 'manual_review';
                $metadata['return_request']['error'] = 'Provider outcome requires reconciliation.';
                $locked->update(['metadata' => $metadata]);
            }
            throw $exception;
        }
        return response()->json(['message' => 'Steadfast return request submitted. Shipment status will change only after provider confirmation.', 'data' => $locked->fresh()], 202);
    }

    public function courierWebhook(Request $request, string $provider, SalesRevenueRecognitionService $revenueRecognition): JsonResponse
    {
        abort_unless(in_array($provider, ['steadfast', 'redx', 'pathao', 'carrybee', 'custom'], true), 404);

        $managedProvider = CourierProvider::query()->where('code', $provider)->first();
        $managedCredentials = is_array($managedProvider?->credentials) ? $managedProvider->credentials : [];
        $secret = $provider === 'steadfast' && filled($managedCredentials['webhook_token'] ?? null)
            ? (string) $managedCredentials['webhook_token']
            : (string) config('order_integrations.webhook_secret', '');
        $provided = (string) $request->bearerToken();
        if ($secret === '' || ! hash_equals($secret, $provided)) {
            abort(401);
        }

        $request->merge(['status' => $request->input('status', $request->input('delivery_status'))]);
        $data = $request->validate([
            'tracking_code' => ['required_without:consignment_id', 'nullable', 'string', 'max:160'],
            'consignment_id' => ['required_without:tracking_code', 'nullable', 'string', 'max:120'],
            'status' => ['required', 'string', 'max:40'],
            'delivered_at' => ['nullable', 'date'],
            'event_id' => ['nullable', 'string', 'max:160'],
        ]);

        $shipmentQuery = SalesOrderShipment::query()->where('provider', $provider)->where(function ($query) use ($data): void {
            if (! empty($data['tracking_code'])) {
                $query->orWhere('tracking_code', $data['tracking_code']);
            }
            if (! empty($data['consignment_id'])) {
                $query->orWhere('provider_shipment_id', $data['consignment_id']);
            }
        });
        $shipment = $shipmentQuery->first();
        if (! $shipment) {
            return response()->json(['message' => 'Shipment not found.'], 404);
        }

        $normalized = strtolower(str_replace([' ', '-'], '_', trim($data['status'])));
        $map = [
            'booked' => 'booked', 'pending' => 'booked', 'in_review' => 'booked',
            'shipped' => 'shipped', 'picked' => 'shipped', 'picked_up' => 'shipped',
            'collected' => 'shipped', 'parcel_collected' => 'shipped', 'handed_over' => 'shipped',
            'in_transit' => 'in_transit', 'on_the_way' => 'in_transit', 'on_route' => 'in_transit',
            'at_courier' => 'at_courier', 'in_courier' => 'at_courier',
            'at_hub' => 'at_courier', 'reached_hub' => 'at_courier',
            'arrived_at_hub' => 'at_courier', 'received_at_hub' => 'at_courier',
            'received_at_courier' => 'at_courier', 'at_delivery_hub' => 'at_courier',
            'received_at_delivery_hub' => 'at_courier', 'reached_destination_hub' => 'at_courier',
            'delivered' => 'delivered', 'completed' => 'delivered',
            'cancelled' => 'cancelled', 'canceled' => 'cancelled',
            'returned' => 'returned', 'return_to_origin' => 'returned',
            'partial_delivered' => 'partially_delivered', 'partial_delivery' => 'partially_delivered',
            'failed' => 'delivery_failed', 'delivery_failed' => 'delivery_failed',
        ];
        if (! isset($map[$normalized])) {
            $unknownHash = isset($data['event_id']) && $data['event_id'] !== ''
                ? hash('sha256', $provider.'|event|'.$data['event_id'])
                : hash('sha256', $provider.'|unknown|'.($data['tracking_code'] ?? '').'|'.($data['consignment_id'] ?? '').'|'.$normalized.'|'.($data['delivered_at'] ?? ''));
            DB::transaction(function () use ($shipment, $provider, $data, $normalized, $unknownHash): void {
                $locked = SalesOrderShipment::query()->lockForUpdate()->findOrFail($shipment->id);
                $now = now();
                DB::table('sales_order_shipment_events')->insertOrIgnore([
                    'sales_order_shipment_id' => $locked->id, 'provider' => $provider,
                    'event_hash' => $unknownHash, 'event_id' => $data['event_id'] ?? null,
                    'previous_status' => $locked->status, 'received_status' => 'exception',
                    'outcome' => 'unsupported_status', 'payload' => json_encode($data, JSON_THROW_ON_ERROR),
                    'received_at' => $now, 'created_at' => $now, 'updated_at' => $now,
                ]);
                $metadata = is_array($locked->metadata) ? $locked->metadata : [];
                $metadata['webhook_exception'] = ['provider_status' => $normalized, 'received_at' => $now->toIso8601String()];
                $locked->update(['metadata' => $metadata, 'last_error' => 'Unrecognized courier webhook status: '.mb_substr($normalized, 0, 120)]);
            });
            return response()->json(['message' => 'Unsupported courier status recorded as an exception; shipment status was not changed.'], 202);
        }
        $status = $map[$normalized];
        // A provider event ID identifies one immutable event. Do not let a replay
        // with a changed status or payload become a second event. Providers that
        // omit event IDs retain deterministic payload-based deduplication.
        $eventHash = isset($data['event_id']) && $data['event_id'] !== ''
            ? hash('sha256', $provider.'|event|'.$data['event_id'])
            : hash('sha256', $provider.'|'.($data['event_id'] ?? '').'|'.($data['tracking_code'] ?? '').'|'.($data['consignment_id'] ?? '').'|'.$normalized.'|'.($data['delivered_at'] ?? ''));

        $result = DB::transaction(function () use ($shipment, $provider, $data, $status, $eventHash): array {
            $locked = SalesOrderShipment::query()->lockForUpdate()->findOrFail($shipment->id);
            $previousStatus = (string) $locked->status;
            $allowed = [
                'booking' => ['booked', 'delivery_failed', 'cancelled'],
                'queued' => ['booked', 'delivery_failed', 'cancelled'],
                'booked' => ['booked', 'shipped', 'in_transit', 'at_courier', 'delivery_failed', 'partially_delivered', 'delivered', 'returned', 'cancelled'],
                'shipped' => ['shipped', 'in_transit', 'at_courier', 'delivery_failed', 'partially_delivered', 'delivered', 'returned', 'cancelled'],
                'in_transit' => ['in_transit', 'at_courier', 'delivery_failed', 'partially_delivered', 'delivered', 'returned', 'cancelled'],
                'at_courier' => ['at_courier', 'in_transit', 'delivery_failed', 'partially_delivered', 'delivered', 'returned', 'cancelled'],
                'delivery_failed' => ['delivery_failed', 'in_transit', 'at_courier', 'partially_delivered', 'delivered', 'returned', 'cancelled'],
                'partially_delivered' => ['partially_delivered', 'delivered', 'returned'],
                'delivered' => ['delivered', 'returned'],
                'returned' => ['returned'],
                'cancelled' => ['cancelled'],
                'failed' => ['booked', 'delivery_failed', 'cancelled'],
            ];
            $ignored = ! in_array($status, $allowed[$previousStatus] ?? [$previousStatus], true);
            $payload = json_encode($data, JSON_THROW_ON_ERROR);
            $now = now();

            // insertOrIgnore + the existing unique(provider, event_hash) index
            // makes deduplication safe even when concurrent callbacks target
            // different shipment rows with the same provider event ID.
            $inserted = DB::table('sales_order_shipment_events')->insertOrIgnore([
                'sales_order_shipment_id' => $locked->id,
                'provider' => $provider,
                'event_hash' => $eventHash,
                'event_id' => $data['event_id'] ?? null,
                'previous_status' => $previousStatus,
                'received_status' => $status,
                'outcome' => $ignored ? 'ignored_transition' : 'applied',
                'payload' => $payload,
                'received_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($inserted === 0) {
                return ['duplicate' => true, 'ignored' => false, 'shipment' => $locked, 'send_delivered_sms' => false];
            }

            if ($ignored) {
                return ['duplicate' => false, 'ignored' => true, 'shipment' => $locked, 'send_delivered_sms' => false];
            }

            $locked->update([
                'status' => $status,
                'delivered_at' => $status === 'delivered' ? ($data['delivered_at'] ?? $locked->delivered_at ?? now()) : $locked->delivered_at,
                'provider_response' => $data,
            ]);

            // Synchronize authoritative courier milestones to the order lifecycle.
            // Booking alone does not mean the parcel has been handed to the courier.
            $orderTarget = match ($status) {
                'shipped' => 'shipped',
                'in_transit' => 'in_transit',
                'at_courier' => 'at_courier',
                'partially_delivered' => 'partially_delivered',
                'delivered' => 'delivered',
                'delivery_failed' => 'delivery_failed',
                'returned' => 'returned',
                default => null,
            };
            if ($orderTarget !== null) {
                $order = SalesOrder::query()->lockForUpdate()->find($locked->sales_order_id);
                if ($order) {
                    $allowedOrderTransitions = [
                        'fulfilled' => ['shipped', 'in_transit', 'at_courier', 'delivered', 'delivery_failed', 'returned'],
                        'partially_fulfilled' => ['shipped', 'in_transit', 'at_courier', 'partially_delivered', 'delivered', 'delivery_failed', 'returned'],
                        'shipped' => ['in_transit', 'at_courier', 'partially_delivered', 'delivered', 'delivery_failed', 'returned'],
                        'in_transit' => ['in_transit', 'at_courier', 'partially_delivered', 'delivered', 'delivery_failed', 'returned'],
                        'at_courier' => ['in_transit', 'at_courier', 'partially_delivered', 'delivered', 'delivery_failed', 'returned'],
                        'delivery_failed' => ['in_transit', 'partially_delivered', 'delivered', 'returned'],
                        'partially_delivered' => ['partially_delivered', 'delivered', 'returned'],
                        'delivered' => ['returned'],
                    ];
                    $fromOrderStatus = (string) $order->status;
                    if ($fromOrderStatus !== $orderTarget
                        && in_array($orderTarget, $allowedOrderTransitions[$fromOrderStatus] ?? [], true)) {
                        $order->status = $orderTarget;
                        $order->save();
                        SalesOrderStatusHistory::query()->create([
                            'sales_order_id' => $order->id,
                            'from_status' => $fromOrderStatus,
                            'to_status' => $orderTarget,
                            'reason' => 'Courier webhook from '.$provider.' reported '.$status.'.',
                            'metadata' => [
                                'source' => 'courier_webhook',
                                'shipment_id' => $locked->id,
                                'provider' => $provider,
                                'tracking_code' => $locked->tracking_code,
                                'provider_status' => $status,
                            ],
                            'changed_by' => null,
                            'created_at' => $now,
                        ]);
                    }
                }
            }

            return [
                'duplicate' => false, 'ignored' => false, 'shipment' => $locked->fresh(),
                'send_delivered_sms' => $status === 'delivered' && $previousStatus !== 'delivered',
            ];
        });

        $revenueRecognitionPending = false;
        if ($result['shipment']->status === 'delivered') {
            try {
                $revenueRecognition->recognizeDeliveredShipment($result['shipment']);
            } catch (\Throwable $exception) {
                report($exception);
                $revenueRecognitionPending = true;
            }
        }
        if (! empty($result['send_delivered_sms']) && $result['shipment']->order?->customer_phone) {
            $this->sms->sendOrderEvent($result['shipment']->order, 'delivered');
        }
        if (! empty($result['ignored'])) {
            return response()->json(['message' => 'Out-of-order courier event recorded and ignored.', 'data' => ['shipment_id' => $result['shipment']->id, 'status' => $result['shipment']->status]], 202);
        }

        return response()->json([
            'message' => ! empty($result['duplicate']) ? 'Duplicate courier event accepted.' : 'Webhook accepted.',
            'data' => ['shipment_id' => $result['shipment']->id, 'status' => $result['shipment']->status, 'duplicate' => (bool) $result['duplicate'], 'revenue_recognition_pending' => $revenueRecognitionPending],
        ]);
    }
}
