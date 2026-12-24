<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Services\CustomerIdentityService;
use App\Services\LocationInventoryAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CustomerController extends Controller
{
    public function index(Request $request, LocationInventoryAccessService $locationAccess): JsonResponse
    {
        $query = Customer::query()->withCount([
            'orders' => function ($orders) use ($locationAccess, $request): void {
                $orders->whereNotIn('status', ['cancelled']);
                $locationAccess->scopeViewable($orders, $request->user());
            },
        ])->search($request->string('search')->toString());
        if ($request->filled('status') && $request->input('status') !== 'all') {
            $query->where('status', $request->validate(['status' => ['required', Rule::in(['active', 'inactive'])]])['status']);
        }
        $stats = [
            'total' => Customer::count(),
            'active' => Customer::where('status', 'active')->count(),
            'with_phone' => Customer::whereNotNull('phone')->where('phone', '<>', '')->count(),
        ];
        $customers = $query->orderByDesc('id')->paginate(min(max($request->integer('per_page', 15), 1), 50))->withQueryString();

        return response()->json(array_merge($customers->toArray(), ['stats' => $stats]));
    }

    public function options(Request $request): JsonResponse
    {
        $term = trim($request->string('search')->toString());
        $customers = Customer::query()
            ->where('status', 'active')
            ->search($term)
            ->orderBy('name')
            ->limit(10)
            ->get(['id', 'customer_code', 'name', 'phone', 'email', 'company_name', 'status', 'address_line', 'area', 'district', 'division', 'postal_code']);

        return response()->json(['data' => $customers]);
    }

    public function show(
        Request $request,
        Customer $customer,
        LocationInventoryAccessService $locationAccess,
    ): JsonResponse {
        $user = $request->user();

        $ordersQuery = $customer->orders()->getQuery();
        $locationAccess->scopeViewable($ordersQuery, $user);
        $orders = $ordersQuery
            ->with(['statusHistory:id,sales_order_id,from_status,to_status,reason,created_at', 'shipments:id,sales_order_id,provider,tracking_code,status,booked_at,delivered_at', 'storefrontPaymentAttempts:id,sales_order_id,provider,transaction_id,amount,currency,status,verified_at,created_at', 'returns:id,sales_order_id,return_number,status,refund_method,refund_amount,return_date,reason'])
            ->select('id', 'customer_id', 'order_number', 'status', 'payment_status', 'grand_total', 'currency', 'channel', 'source_type', 'source_id', 'created_at')
            ->latest()
            ->limit(25)
            ->get();
        $customer->setRelation('orders', $orders);

        $ordersCountQuery = $customer->orders()->getQuery()->whereNotIn('status', ['cancelled']);
        $locationAccess->scopeViewable($ordersCountQuery, $user);
        $customer->setAttribute('orders_count', (clone $ordersCountQuery)->count());

        // Lifetime value uses server-created order records and excludes
        // cancelled orders; browser events never contribute to this metric.
        $lifetimeValueQuery = $customer->orders()->getQuery()->whereNotIn('status', ['cancelled']);
        $locationAccess->scopeViewable($lifetimeValueQuery, $user);
        $customer->setAttribute('lifetime_value', (string) $lifetimeValueQuery->sum('grand_total'));

        $repeatQuery = $customer->orders()->getQuery()->whereNotIn('status', ['cancelled']);
        $locationAccess->scopeViewable($repeatQuery, $user);
        $customer->setAttribute('is_repeat_customer', (clone $repeatQuery)->count() > 1);

        $leadsQuery = $customer->leads()->getQuery();
        if (! app(\App\Services\AuthorizationService::class)->isDeveloper($user)) {
            $viewableLocationIds = $user->locations()->where('locations.is_active', true)->pluck('locations.id');
            $leadsQuery->where(function ($query) use ($viewableLocationIds): void {
                $query->whereNull('location_id')->orWhereIn('location_id', $viewableLocationIds);
            });
        }
        $leads = $leadsQuery->with(['marketingCampaign:id,name', 'activities' => fn ($query) => $query->latest('occurred_at')->limit(20)])
            ->latest()->limit(20)->get();
        $customer->setRelation('leads', $leads);

        $timeline = collect();
        foreach ($leads as $lead) {
            $timeline->push(['type' => 'lead', 'occurred_at' => $lead->created_at, 'title' => 'Lead captured', 'description' => trim(implode(' · ', array_filter([$lead->source, $lead->marketingCampaign?->name, $lead->landing_page_url, $lead->marketing_consent ? 'Marketing consent granted' : null]))), 'reference' => $lead->lead_code]);
            foreach ($lead->activities as $activity) {
                $timeline->push(['type' => 'lead_activity', 'occurred_at' => $activity->occurred_at, 'title' => ucfirst(str_replace('_', ' ', $activity->activity_type)), 'description' => $activity->summary, 'reference' => $lead->lead_code]);
            }
        }
        foreach ($orders as $order) {
            $timeline->push(['type' => 'order', 'occurred_at' => $order->created_at, 'title' => 'Order '.$order->order_number, 'description' => $order->status, 'reference' => $order->order_number]);
            foreach ($order->statusHistory as $history) {
                $timeline->push(['type' => 'order_status', 'occurred_at' => $history->created_at, 'title' => 'Order status updated', 'description' => trim(($history->from_status ?: 'new').' → '.$history->to_status.' '.($history->reason ?: '')), 'reference' => $order->order_number]);
            }
            foreach ($order->shipments as $shipment) {
                $timeline->push(['type' => 'shipment', 'occurred_at' => $shipment->delivered_at ?: $shipment->booked_at ?: $shipment->created_at, 'title' => 'Shipment '.$shipment->status, 'description' => trim($shipment->provider.' '.($shipment->tracking_code ?: '')), 'reference' => $order->order_number]);
            }
            foreach ($order->storefrontPaymentAttempts as $payment) {
                $timeline->push([
                    'type' => 'payment',
                    'occurred_at' => $payment->verified_at ?: $payment->created_at,
                    'title' => 'Payment '.$payment->status,
                    'description' => trim($payment->provider.' '.$payment->amount.' '.$payment->currency),
                    'reference' => $payment->transaction_id,
                ]);
            }
            foreach ($order->returns as $return) {
                $timeline->push([
                    'type' => 'return',
                    'occurred_at' => $return->return_date,
                    'title' => 'Return '.$return->status,
                    'description' => trim($return->return_number.' · '.$return->refund_amount.' · '.($return->reason ?: '')),
                    'reference' => $return->return_number,
                ]);
            }
        }
        $paymentsQuery = $customer->financialTransactions()->getQuery()
            ->where('type', 'customer_receipt');
        $locationAccess->scopeViewable($paymentsQuery, $user);
        $receipts = $paymentsQuery->latest('transaction_date')->limit(50)
            ->get(['id', 'customer_id', 'type', 'transaction_date', 'amount', 'payment_method', 'reference', 'description', 'location_id']);
        foreach ($receipts as $receipt) {
            $timeline->push([
                'type' => 'payment',
                'occurred_at' => $receipt->transaction_date,
                'title' => 'Customer payment received',
                'description' => trim($receipt->amount.' · '.($receipt->payment_method ?: '').' · '.($receipt->description ?: '')),
                'reference' => $receipt->reference ?: 'RECEIPT-'.$receipt->id,
            ]);
        }

        $conversations = $customer->supportConversations()
            ->latest('last_message_at')->limit(20)
            ->get(['id', 'customer_id', 'type', 'status', 'subject', 'last_message_at', 'created_at']);
        foreach ($conversations as $conversation) {
            $timeline->push([
                'type' => 'support',
                'occurred_at' => $conversation->last_message_at ?: $conversation->created_at,
                'title' => 'Support conversation · '.$conversation->status,
                'description' => $conversation->subject ?: ucfirst($conversation->type),
                'reference' => 'CHAT-'.$conversation->id,
            ]);
        }
        $customer->setAttribute('timeline', $timeline->sortByDesc('occurred_at')->take(100)->values());

        return response()->json(['data' => $customer]);
    }

    public function store(Request $request, CustomerIdentityService $identities): JsonResponse
    {
        $data = $this->validated($request);
        $customer = DB::transaction(function () use ($data, $identities): Customer {
            $identities->assertAvailable($data['phone'] ?? null, $data['email'] ?? null);
            $data['customer_code'] = $this->newCode();

            return Customer::create($data);
        });

        return response()->json(['message' => 'Customer created successfully.', 'data' => $customer], 201);
    }

    public function update(Request $request, Customer $customer, CustomerIdentityService $identities): JsonResponse
    {
        $data = $this->validated($request, $customer);
        DB::transaction(function () use ($customer, $data, $identities): void {
            $identities->assertAvailable($data['phone'] ?? null, $data['email'] ?? null, (int) $customer->id);
            $customer->update($data);
        });

        return response()->json(['message' => 'Customer updated successfully.', 'data' => $customer->fresh()]);
    }

    public function destroy(Customer $customer): JsonResponse
    {
        if ($customer->orders()->exists()) {
            throw ValidationException::withMessages(['customer' => 'This customer has order history and cannot be deleted. Mark the customer inactive instead.']);
        }
        $customer->delete();

        return response()->json(['message' => 'Customer deleted successfully.']);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Customer $customer = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+()\- .]{7,40}$/'],
            'email' => ['nullable', 'email', 'max:190'],
            'company_name' => ['nullable', 'string', 'max:160'],
            'address_line' => ['nullable', 'string', 'max:500'],
            'area' => ['nullable', 'string', 'max:120'],
            'district' => ['nullable', 'string', 'max:120'],
            'division' => ['nullable', 'string', 'max:120'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);
    }

    private function newCode(): string
    {
        do {
            $code = 'CUS-'.now()->format('ym').'-'.Str::upper(Str::random(6));
        } while (Customer::where('customer_code', $code)->exists());

        return $code;
    }
}
