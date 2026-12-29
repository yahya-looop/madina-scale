<?php

namespace App\Http\Controllers;

use App\Models\SalesCrmFeedback;
use App\Models\SalesCrmSupportTicket;
use App\Models\SalesCrmSupportUpdate;
use App\Models\SalesOrder;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SalesCrmWorkspaceController extends Controller
{
    public function deliveredOrders(Request $request): JsonResponse
    {
        $query = SalesOrder::query()->with('customer:id,name,phone,email')
            ->where('status', 'delivered')
            ->withCount('items')
            ->withCount('crmFeedback')
            ->withMax('crmFeedback', 'contacted_at');
        $this->searchOrders($query, $request);
        return response()->json([
            'stats' => [
                'delivered' => SalesOrder::where('status', 'delivered')->count(),
                'called' => SalesCrmFeedback::whereDate('contacted_at', today())->count(),
                'follow_up' => SalesCrmFeedback::whereNotNull('next_follow_up_at')->where('next_follow_up_at', '<=', now())->count(),
            ],
            'data' => $query->latest('id')->paginate(15),
        ]);
    }

    public function feedbackHistory(Request $request, SalesOrder $order): JsonResponse
    {
        abort_unless($order->status === 'delivered', 422, 'Feedback can only be recorded for delivered orders.');
        return response()->json(['data' => SalesCrmFeedback::with('caller:id,name')->where('sales_order_id', $order->id)->latest('contacted_at')->get()]);
    }

    public function storeFeedback(Request $request, SalesOrder $order): JsonResponse
    {
        abort_unless($order->status === 'delivered', 422, 'Feedback can only be recorded for delivered orders.');
        $data = $request->validate([
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'outcome' => ['required', Rule::in(['answered', 'no_answer', 'busy', 'wrong_number', 'callback'])],
            'sentiment' => ['required', Rule::in(['positive', 'neutral', 'negative'])],
            'feedback' => ['nullable', 'string', 'max:5000'],
            'issue_notes' => ['nullable', 'string', 'max:3000'],
            'contacted_at' => ['required', 'date'],
            'next_follow_up_at' => ['nullable', 'date', 'after_or_equal:contacted_at'],
        ]);
        $data['sales_order_id'] = $order->id;
        $data['customer_id'] = $order->customer_id;
        $data['called_by'] = $request->user()->id;
        $feedback = SalesCrmFeedback::create($data);
        return response()->json(['data' => $feedback->load('caller:id,name')], 201);
    }

    public function returnsAndCancellations(Request $request): JsonResponse
    {
        $returns = DB::table('sales_returns as r')
            ->join('sales_orders as o', 'o.id', '=', 'r.sales_order_id')
            ->selectRaw("'return' as record_type, r.id, r.return_number as reference, r.status, r.reason, r.refund_amount as amount, r.return_date as event_date, o.order_number, o.customer_name, o.customer_phone")
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.$request->string('search')->toString().'%';
                $q->where(fn ($w) => $w->where('r.return_number', 'like', $term)->orWhere('o.order_number', 'like', $term)->orWhere('o.customer_name', 'like', $term)->orWhere('o.customer_phone', 'like', $term));
            });
        $cancelled = DB::table('sales_orders as o')
            ->where('o.status', 'cancelled')
            ->selectRaw("'cancellation' as record_type, o.id, o.order_number as reference, o.status, o.cancellation_reason as reason, o.grand_total as amount, o.cancelled_at as event_date, o.order_number, o.customer_name, o.customer_phone")
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.$request->string('search')->toString().'%';
                $q->where(fn ($w) => $w->where('o.order_number', 'like', $term)->orWhere('o.customer_name', 'like', $term)->orWhere('o.customer_phone', 'like', $term));
            });
        $rows = $returns->unionAll($cancelled);
        return response()->json([
            'stats' => ['returns' => DB::table('sales_returns')->count(), 'cancelled' => SalesOrder::where('status', 'cancelled')->count()],
            'data' => DB::query()->fromSub($rows, 'crm_events')->orderByDesc('event_date')->paginate(20),
        ]);
    }

    public function supportIndex(Request $request): JsonResponse
    {
        $query = SalesCrmSupportTicket::query()->with(['order:id,order_number,status', 'customer:id,name,phone', 'assignee:id,name', 'serviceTicket:id,ticket_number,status,priority,assigned_to']);
        if ($request->filled('status') && $request->input('status') !== 'all') $query->where('status', $request->input('status'));
        if ($request->filled('priority') && $request->input('priority') !== 'all') $query->where('priority', $request->input('priority'));
        if ($request->filled('search')) {
            $term = '%'.$request->string('search')->toString().'%';
            $query->where(fn ($q) => $q->where('ticket_number', 'like', $term)->orWhere('subject', 'like', $term)->orWhereHas('order', fn ($o) => $o->where('order_number', 'like', $term))->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $term)->orWhere('phone', 'like', $term))->orWhereHas('serviceTicket', fn ($service) => $service->where('ticket_number', 'like', $term)));
        }
        return response()->json([
            'stats' => ['open' => SalesCrmSupportTicket::whereIn('status', ['open', 'in_progress'])->count(), 'waiting' => SalesCrmSupportTicket::where('status', 'waiting_customer')->count(), 'resolved' => SalesCrmSupportTicket::where('status', 'resolved')->count(), 'urgent' => SalesCrmSupportTicket::where('priority', 'urgent')->whereNotIn('status', ['resolved', 'closed'])->count()],
            'members' => User::query()->orderBy('name')->get(['id', 'name']),
            'orders' => SalesOrder::query()->where('status', 'delivered')->latest('id')->limit(100)->get(['id', 'order_number', 'customer_name', 'customer_phone', 'status']),
            'data' => $query->latest('id')->paginate(15),
        ]);
    }

    public function storeSupport(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sales_order_id' => ['required', 'integer', 'exists:sales_orders,id'],
            'subject' => ['required', 'string', 'max:180'],
            'description' => ['required', 'string', 'max:5000'],
            'category' => ['required', Rule::in(['product', 'delivery', 'payment', 'warranty', 'service', 'general'])],
            'priority' => ['required', Rule::in(['low', 'normal', 'high', 'urgent'])],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
        ]);
        $order = SalesOrder::findOrFail($data['sales_order_id']);
        abort_unless($order->status === 'delivered', 422, 'Support tickets can only be opened for delivered orders.');
        $ticket = DB::transaction(function () use ($data, $order, $request) {
            $ticket = SalesCrmSupportTicket::create($data + [
                'ticket_number' => 'SUP-'.now()->format('ymd').'-'.Str::upper(Str::random(5)),
                'customer_id' => $order->customer_id,
                'created_by' => $request->user()->id,
            ]);
            $ticket->updates()->create(['user_id' => $request->user()->id, 'event' => 'created', 'note' => 'Support request created.']);
            return $ticket;
        });
        return response()->json(['data' => $ticket->load(['order:id,order_number,status', 'customer:id,name,phone', 'assignee:id,name'])], 201);
    }

    public function updateSupport(Request $request, SalesCrmSupportTicket $ticket): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['open', 'in_progress', 'waiting_customer', 'resolved', 'closed'])],
            'priority' => ['required', Rule::in(['low', 'normal', 'high', 'urgent'])],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'note' => ['nullable', 'string', 'max:3000'],
            'resolution' => ['nullable', 'string', 'max:5000'],
        ]);
        DB::transaction(function () use ($ticket, $data, $request) {
            $oldStatus = $ticket->status;
            $ticket->fill(collect($data)->only(['status', 'priority', 'assigned_to', 'resolution'])->all());
            if ($ticket->status === 'resolved' && $oldStatus !== 'resolved') $ticket->resolved_at = now();
            if ($ticket->status !== 'resolved') $ticket->resolved_at = null;
            $ticket->save();
            $ticket->updates()->create(['user_id' => $request->user()->id, 'event' => $oldStatus === $ticket->status ? 'updated' : 'status_changed', 'note' => $data['note'] ?? null, 'meta' => ['from' => $oldStatus, 'to' => $ticket->status]]);
        });
        return response()->json(['data' => $ticket->fresh()->load(['order:id,order_number,status', 'customer:id,name,phone', 'assignee:id,name', 'updates.user:id,name'])]);
    }

    public function supportDetail(SalesCrmSupportTicket $ticket): JsonResponse
    {
        return response()->json(['data' => $ticket->load(['order', 'customer', 'assignee:id,name', 'creator:id,name', 'updates.user:id,name', 'serviceTicket:id,ticket_number,status,priority,assigned_to,received_at,resolved_at'])]);
    }

    private function searchOrders($query, Request $request): void
    {
        if ($request->filled('search')) {
            $term = '%'.$request->string('search')->toString().'%';
            $query->where(fn ($q) => $q->where('order_number', 'like', $term)->orWhere('customer_name', 'like', $term)->orWhere('customer_phone', 'like', $term));
        }
    }
}
