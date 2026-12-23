<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Carbon;

class DashboardService
{
    public function __construct(
        protected AuthorizationService $authorization,
        protected LocationInventoryAccessService $locations,
    ) {}

    /** @return array<string, mixed> */
    public function data(User $user, ?string $from = null, ?string $to = null, string $rangeKey = 'custom'): array
    {
        $toDate = $to ? now()->parse($to)->endOfDay() : now()->endOfDay();
        $fromDate = $from ? now()->parse($from)->startOfDay() : $toDate->copy()->subDays(29)->startOfDay();
        $days = max(1, $fromDate->diffInDays($toDate) + 1);
        $previousFrom = $fromDate->copy()->subDays($days);
        $previousTo = $fromDate->copy()->subSecond();

        $orders = fn () => $this->scopeOrders(DB::table('sales_orders'), $user);
        $current = $orders()->whereBetween('created_at', [$fromDate, $toDate]);
        $valid = (clone $current)->whereNotIn('status', ['cancelled', 'canceled', 'rejected']);
        $previous = $orders()->whereBetween('created_at', [$previousFrom, $previousTo])
            ->whereNotIn('status', ['cancelled', 'canceled', 'rejected']);

        $revenue = (float) (clone $valid)->sum('grand_total');
        $orderCount = (int) (clone $valid)->count();
        $previousRevenue = (float) (clone $previous)->sum('grand_total');
        $previousOrders = (int) (clone $previous)->count();
        $customers = (int) (clone $valid)->whereNotNull('customer_id')->distinct()->count('customer_id');
        $previousCustomers = (int) (clone $previous)->whereNotNull('customer_id')->distinct()->count('customer_id');
        $aov = $orderCount ? $revenue / $orderCount : 0;
        $previousAov = $previousOrders ? $previousRevenue / $previousOrders : 0;

        // Dashboard sections follow the same permission boundaries as their ERP modules.
        $canViewOrders = $this->authorization->can($user, 'system.orders.view');
        $canViewCustomers = $this->authorization->can($user, 'system.customers.view');
        $canViewProducts = $this->authorization->can($user, 'system.products.view');
        $canViewInventory = $this->authorization->can($user, 'system.inventory.view');
        $canViewFinance = $this->authorization->can($user, 'system.finance.view');
        $canViewProcurement = $this->authorization->can($user, 'system.procurement.view');
        $canViewMarketing = $this->authorization->can($user, 'system.marketing.view');
        $canViewAnalytics = $this->authorization->can($user, 'system.analytics.view');
        $canViewReturns = $this->authorization->can($user, 'system.sales_returns.view');
        $canViewShipping = $this->authorization->can($user, 'system.shipping.view');


        // Cost analytics use fulfilled-cost snapshots only. Uncosted/unfulfilled
        // lines are excluded rather than presenting a misleading profit estimate.
        $costAnalytics = ['costed_revenue' => 0.0, 'fulfilled_cogs' => 0.0, 'gross_profit' => 0.0, 'gross_margin' => null, 'costed_lines' => 0];
        if ($canViewOrders && Schema::hasColumn('sales_order_items', 'fulfilled_cost_value')) {
            $costRows = DB::table('sales_order_items as soi')
                ->join('sales_orders as so', 'so.id', '=', 'soi.sales_order_id')
                ->whereBetween('so.created_at', [$fromDate, $toDate])
                ->whereNotIn('so.status', ['cancelled', 'canceled', 'rejected'])
                ->where('soi.fulfilled_cost_quantity', '>', 0);
            $this->scopeOrders($costRows, $user, 'so.location_id');
            $cost = $costRows->selectRaw('COALESCE(SUM(soi.unit_price * soi.fulfilled_cost_quantity),0) as costed_revenue, COALESCE(SUM(soi.fulfilled_cost_value),0) as fulfilled_cogs, COUNT(*) as costed_lines')->first();
            $costAnalytics['costed_revenue'] = (float) ($cost->costed_revenue ?? 0);
            $costAnalytics['fulfilled_cogs'] = (float) ($cost->fulfilled_cogs ?? 0);
            $costAnalytics['gross_profit'] = $costAnalytics['costed_revenue'] - $costAnalytics['fulfilled_cogs'];
            $costAnalytics['gross_margin'] = $costAnalytics['costed_revenue'] > 0
                ? round(($costAnalytics['gross_profit'] / $costAnalytics['costed_revenue']) * 100, 1)
                : null;
            $costAnalytics['costed_lines'] = (int) ($cost->costed_lines ?? 0);
        }

        $returningCustomers = 0;
        if ($canViewOrders) {
            $currentCustomerIds = (clone $valid)->whereNotNull('customer_id')->select('customer_id')->distinct();
            $priorCustomerIds = $orders()
                ->whereNotIn('status', ['cancelled', 'canceled', 'rejected'])
                ->whereNotNull('customer_id')
                ->select('customer_id')
                ->groupBy('customer_id')
                ->havingRaw('COUNT(*) > 1');
            $returningCustomers = DB::query()->fromSub($currentCustomerIds, 'current_customers')
                ->joinSub($priorCustomerIds, 'prior_customers', 'prior_customers.customer_id', '=', 'current_customers.customer_id')
                ->count();
        }

        $fulfillment = ['delivered' => 0, 'pending' => 0, 'cancelled' => 0, 'rate' => 0.0, 'pending_value' => 0.0];
        if ($canViewOrders) {
            $fulfillmentRows = (clone $current)->selectRaw("
                SUM(CASE WHEN status IN ('delivered','completed') THEN 1 ELSE 0 END) as delivered,
                SUM(CASE WHEN status IN ('pending','confirmed','processing','packed','ready_to_ship') THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN status IN ('cancelled','canceled','rejected') THEN 1 ELSE 0 END) as cancelled,
                COALESCE(SUM(CASE WHEN status IN ('pending','confirmed','processing','packed','ready_to_ship') THEN grand_total ELSE 0 END),0) as pending_value
            ")->first();
            $fulfillment['delivered'] = (int) ($fulfillmentRows->delivered ?? 0);
            $fulfillment['pending'] = (int) ($fulfillmentRows->pending ?? 0);
            $fulfillment['cancelled'] = (int) ($fulfillmentRows->cancelled ?? 0);
            $fulfillment['pending_value'] = (float) ($fulfillmentRows->pending_value ?? 0);
            $fulfillment['rate'] = $orderCount > 0 ? round(($fulfillment['delivered'] / $orderCount) * 100, 1) : 0.0;
        }

        // Lifetime totals make the dashboard a business-history view as well as a period report.
        $businessHistory = ['lifetime_orders' => 0, 'lifetime_revenue' => 0.0, 'lifetime_customers' => 0, 'first_order_at' => null];
        if ($canViewOrders) {
            $historyQuery = $orders()->whereNotIn('status', ['cancelled', 'canceled', 'rejected']);
            $history = (clone $historyQuery)->selectRaw('COUNT(*) as orders, COALESCE(SUM(grand_total),0) as revenue, COUNT(DISTINCT customer_id) as customers, MIN(created_at) as first_order_at')->first();
            $businessHistory = [
                'lifetime_orders' => (int) ($history->orders ?? 0),
                'lifetime_revenue' => (float) ($history->revenue ?? 0),
                'lifetime_customers' => (int) ($history->customers ?? 0),
                'first_order_at' => $history->first_order_at,
            ];
        }

        $procurement = ['open_purchase_orders' => 0, 'open_commitment' => 0.0, 'overdue_invoices' => 0, 'payables_outstanding' => 0.0];
        if ($canViewProcurement && Schema::hasTable('purchase_orders')) {
            $poQuery = DB::table('purchase_orders');
            $this->locations->scopeViewable($poQuery, $user, 'location_id');
            $po = (clone $poQuery)->whereNotIn('status', ['received', 'completed', 'closed', 'cancelled', 'rejected'])
                ->selectRaw('COUNT(*) as total, COALESCE(SUM(grand_total),0) as commitment')->first();
            $procurement['open_purchase_orders'] = (int) ($po->total ?? 0);
            $procurement['open_commitment'] = (float) ($po->commitment ?? 0);

            if (Schema::hasTable('supplier_invoices')) {
                $invoiceQuery = DB::table('supplier_invoices as si')
                    ->join('purchase_orders as po', 'po.id', '=', 'si.purchase_order_id')
                    ->whereNotIn('si.status', ['draft', 'cancelled', 'void'])
                    ->whereRaw('si.grand_total > si.paid_total');
                $this->locations->scopeViewable($invoiceQuery, $user, 'po.location_id');
                $invoice = $invoiceQuery->selectRaw("
                    SUM(CASE WHEN si.due_date IS NOT NULL AND si.due_date < ? THEN 1 ELSE 0 END) as overdue,
                    COALESCE(SUM(si.grand_total - si.paid_total),0) as outstanding
                ", [now()->toDateString()])->first();
                $procurement['overdue_invoices'] = (int) ($invoice->overdue ?? 0);
                $procurement['payables_outstanding'] = (float) ($invoice->outstanding ?? 0);
            }
        }

        $returns = ['count' => 0, 'refund_amount' => 0.0, 'open' => 0];
        if ($canViewReturns && Schema::hasTable('sales_returns')) {
            $returnQuery = DB::table('sales_returns');
            $this->locations->scopeViewable($returnQuery, $user, 'location_id');
            $returnRows = (clone $returnQuery)->whereBetween('return_date', [$fromDate->toDateString(), $toDate->toDateString()])
                ->selectRaw("COUNT(*) as total, COALESCE(SUM(refund_amount),0) as refunds, SUM(CASE WHEN status NOT IN ('completed','rejected','cancelled','canceled') THEN 1 ELSE 0 END) as open")
                ->first();
            $returns = [
                'count' => (int) ($returnRows->total ?? 0),
                'refund_amount' => (float) ($returnRows->refunds ?? 0),
                'open' => (int) ($returnRows->open ?? 0),
            ];
        }

        $shipping = [
            'total_in_period' => 0,
            'active_shipments' => 0,
            'pending_dispatch' => 0,
            'in_transit' => 0,
            'out_for_delivery' => 0,
            'delivered_in_period' => 0,
            'delivered_today' => 0,
            'failed_shipments' => 0,
            'returned_shipments' => 0,
            'delayed_shipments' => 0,
            'delivery_success_rate' => null,
            'average_delivery_hours' => null,
            'status_breakdown' => [],
            'courier_performance' => [],
            'location_performance' => [],
            'recent_shipments' => [],
        ];

        if ($canViewShipping && Schema::hasTable('sales_order_shipments')) {
            // Every operational query is scoped through the parent order location.
            // Build a fresh query each time so aggregate filters cannot leak between metrics.
            $shipmentBase = function () use ($user) {
                $query = DB::table('sales_order_shipments as sh')
                    ->join('sales_orders as so', 'so.id', '=', 'sh.sales_order_id');
                $this->scopeOrders($query, $user, 'so.location_id');

                return $query;
            };

            $periodShipments = $shipmentBase()->whereBetween('sh.created_at', [$fromDate, $toDate]);
            $ship = (clone $periodShipments)->selectRaw("
                COUNT(*) as total,
                SUM(CASE WHEN sh.status IN ('failed','exception','delivery_failed') OR sh.last_error IS NOT NULL THEN 1 ELSE 0 END) as failed,
                SUM(CASE WHEN sh.status = 'returned' THEN 1 ELSE 0 END) as returned
            ")->first();

            // Pipeline cards are point-in-time operational counts, not restricted
            // to shipments created inside the selected reporting window.
            $pipeline = $shipmentBase()->selectRaw("
                SUM(CASE WHEN sh.status NOT IN ('delivered','completed','cancelled','returned','failed','exception','delivery_failed') THEN 1 ELSE 0 END) as active,
                SUM(CASE WHEN sh.status IN ('queued','booking','booked') THEN 1 ELSE 0 END) as pending_dispatch,
                SUM(CASE WHEN sh.status IN ('in_transit','partially_delivered') THEN 1 ELSE 0 END) as in_transit,
                SUM(CASE WHEN sh.status = 'out_for_delivery' THEN 1 ELSE 0 END) as out_for_delivery
            ")->first();

            $deliveredInPeriod = (int) $shipmentBase()
                ->where('sh.status', 'delivered')
                ->whereBetween('sh.delivered_at', [$fromDate, $toDate])
                ->count();

            $deliveredToday = (int) $shipmentBase()
                ->where('sh.status', 'delivered')
                ->whereDate('sh.delivered_at', now()->toDateString())
                ->count();

            $delayedShipments = (int) $shipmentBase()
                ->whereNotIn('sh.status', ['delivered','completed','cancelled','returned','failed','exception','delivery_failed'])
                ->where('sh.created_at', '<=', now()->subHours(48))
                ->count();

            $completedForRate = $deliveredInPeriod
                + (int) ($ship->failed ?? 0)
                + (int) ($ship->returned ?? 0);
            $deliverySuccessRate = $completedForRate > 0
                ? round(($deliveredInPeriod / $completedForRate) * 100, 1)
                : null;

            $deliveryDurations = $shipmentBase()
                ->where('sh.status', 'delivered')
                ->whereBetween('sh.delivered_at', [$fromDate, $toDate])
                ->whereNotNull('sh.delivered_at')
                ->get(['sh.booked_at', 'sh.created_at', 'sh.delivered_at']);
            $averageDeliveryHours = $deliveryDurations->isNotEmpty()
                ? round($deliveryDurations->avg(function ($row): float {
                    $start = $row->booked_at ? Carbon::parse($row->booked_at) : Carbon::parse($row->created_at);
                    return max(0, $start->diffInMinutes(Carbon::parse($row->delivered_at)) / 60);
                }), 1)
                : null;

            $statusBreakdown = (clone $periodShipments)
                ->select('sh.status')
                ->selectRaw('COUNT(*) as total')
                ->groupBy('sh.status')
                ->orderByDesc('total')
                ->get()
                ->map(fn ($row) => ['status' => (string) $row->status, 'total' => (int) $row->total])
                ->values()
                ->all();

            $courierPerformance = (clone $periodShipments)
                ->select('sh.provider')
                ->selectRaw("
                    COUNT(*) as total,
                    SUM(CASE WHEN sh.status = 'delivered' THEN 1 ELSE 0 END) as delivered,
                    SUM(CASE WHEN sh.status IN ('failed','exception','delivery_failed') OR sh.last_error IS NOT NULL THEN 1 ELSE 0 END) as exceptions
                ")
                ->groupBy('sh.provider')
                ->orderByDesc('total')
                ->limit(6)
                ->get()
                ->map(fn ($row) => [
                    'provider' => (string) $row->provider,
                    'total' => (int) $row->total,
                    'delivered' => (int) $row->delivered,
                    'exceptions' => (int) $row->exceptions,
                    'success_rate' => ((int) $row->total) > 0 ? round(((int) $row->delivered / (int) $row->total) * 100, 1) : 0,
                ])
                ->values()
                ->all();

            $locationPerformance = (clone $periodShipments)
                ->join('locations as loc', 'loc.id', '=', 'so.location_id')
                ->select('loc.id', 'loc.name')
                ->selectRaw("
                    COUNT(*) as total,
                    SUM(CASE WHEN sh.status = 'delivered' THEN 1 ELSE 0 END) as delivered,
                    SUM(CASE WHEN sh.status IN ('failed','exception','delivery_failed') OR sh.last_error IS NOT NULL THEN 1 ELSE 0 END) as exceptions
                ")
                ->groupBy('loc.id', 'loc.name')
                ->orderByDesc('total')
                ->limit(6)
                ->get()
                ->map(fn ($row) => [
                    'location_id' => (int) $row->id,
                    'location' => (string) $row->name,
                    'total' => (int) $row->total,
                    'delivered' => (int) $row->delivered,
                    'exceptions' => (int) $row->exceptions,
                ])
                ->values()
                ->all();

            $recentShipments = $shipmentBase()
                ->join('locations as loc', 'loc.id', '=', 'so.location_id')
                ->whereBetween('sh.created_at', [$fromDate, $toDate])
                ->orderByDesc('sh.created_at')
                ->limit(8)
                ->get([
                    'sh.id', 'sh.provider', 'sh.tracking_code', 'sh.status',
                    'sh.recipient_name', 'sh.created_at', 'sh.delivered_at',
                    'so.order_number', 'so.customer_name', 'loc.name as location',
                ])
                ->map(fn ($row) => [
                    'id' => (int) $row->id,
                    'provider' => (string) $row->provider,
                    'tracking_code' => $row->tracking_code,
                    'status' => (string) $row->status,
                    'recipient_name' => (string) $row->recipient_name,
                    'order_number' => (string) $row->order_number,
                    'customer_name' => (string) $row->customer_name,
                    'location' => (string) $row->location,
                    'created_at' => $row->created_at,
                    'delivered_at' => $row->delivered_at,
                    'is_delayed' => ! in_array((string) $row->status, ['delivered','completed','cancelled','returned','failed','exception','delivery_failed'], true)
                        && Carbon::parse($row->created_at)->lte(now()->subHours(48)),
                ])
                ->values()
                ->all();

            $shipping = [
                'total_in_period' => (int) ($ship->total ?? 0),
                'active_shipments' => (int) ($pipeline->active ?? 0),
                'pending_dispatch' => (int) ($pipeline->pending_dispatch ?? 0),
                'in_transit' => (int) ($pipeline->in_transit ?? 0),
                'out_for_delivery' => (int) ($pipeline->out_for_delivery ?? 0),
                'delivered_in_period' => $deliveredInPeriod,
                'delivered_today' => $deliveredToday,
                'failed_shipments' => (int) ($ship->failed ?? 0),
                'returned_shipments' => (int) ($ship->returned ?? 0),
                'delayed_shipments' => $delayedShipments,
                'delivery_success_rate' => $deliverySuccessRate,
                'average_delivery_hours' => $averageDeliveryHours,
                'status_breakdown' => $statusBreakdown,
                'courier_performance' => $courierPerformance,
                'location_performance' => $locationPerformance,
                'recent_shipments' => $recentShipments,
            ];
        }

        $finance = ['cash_balance' => null, 'receivables' => null, 'payables' => null];
        if ($canViewFinance && Schema::hasTable('journal_entry_lines') && Schema::hasTable('financial_accounts')) {
            $ledger = DB::table('journal_entry_lines as jel')
                ->join('journal_entries as je', 'je.id', '=', 'jel.journal_entry_id')
                ->join('financial_accounts as fa', 'fa.id', '=', 'jel.account_id')
                ->where('je.status', 'posted')
                ->whereIn('fa.code', ['1000', '1010', '1020', '1100', '2000']);
            $this->locations->scopeViewable($ledger, $user, 'je.location_id');
            $balances = $ledger->select('fa.code')
                ->selectRaw('COALESCE(SUM(jel.debit),0) as debit, COALESCE(SUM(jel.credit),0) as credit')
                ->groupBy('fa.code')->get()->keyBy('code');
            $balance = fn (string $code, bool $creditNormal = false): float =>
                (float) (($balances->get($code)->credit ?? 0) - ($balances->get($code)->debit ?? 0)) * ($creditNormal ? 1 : -1);
            $finance = [
                'cash_balance' => array_sum([$balance('1000'), $balance('1010'), $balance('1020')]),
                'receivables' => $balance('1100'),
                'payables' => $balance('2000', true),
            ];
        }

        $salesChannels = collect();
        if ($canViewOrders) {
            $salesChannels = (clone $valid)->select('channel')
                ->selectRaw('COUNT(*) as orders, COALESCE(SUM(grand_total),0) as revenue')
                ->groupBy('channel')->orderByDesc('revenue')->limit(6)->get()
                ->map(fn ($row) => ['channel' => (string) $row->channel, 'orders' => (int) $row->orders, 'revenue' => (float) $row->revenue])
                ->values();
        }

        $statuses = (clone $current)->select('status')->selectRaw('COUNT(*) as total')
            ->groupBy('status')->orderByDesc('total')->get()->map(function ($row) use ($current) {
                $tones = ['pending'=>'warning','processing'=>'blue','confirmed'=>'blue','shipped'=>'sky','in_transit'=>'sky','delivered'=>'success','completed'=>'success','cancelled'=>'danger','canceled'=>'danger','rejected'=>'danger'];
                return ['label'=>ucwords(str_replace('_',' ',$row->status)), 'value'=>(int)$row->total, 'tone'=>$tones[$row->status] ?? 'purple'];
            })->values();

        $dailyRows = (clone $valid)->selectRaw('DATE(created_at) as date, COUNT(*) as orders, COUNT(DISTINCT customer_id) as customers, COALESCE(SUM(grand_total),0) as revenue')
            ->groupByRaw('DATE(created_at)')->orderByRaw('DATE(created_at)')->get()->keyBy('date');

        // Fill every calendar day so charts do not skip dates without sales.
        $daily = collect();
        $day = $fromDate->copy()->startOfDay();
        while ($day->lte($toDate)) {
            $key = $day->toDateString();
            $row = $dailyRows->get($key);
            $daily->push([
                'date' => $key,
                'orders' => (int) ($row->orders ?? 0),
                'customers' => (int) ($row->customers ?? 0),
                'revenue' => (float) ($row->revenue ?? 0),
            ]);
            $day = $day->addDay();
        }

        $topProducts = DB::table('sales_order_items as soi')->join('sales_orders as so','so.id','=','soi.sales_order_id')
            ->whereBetween('so.created_at', [$fromDate,$toDate])->whereNotIn('so.status',['cancelled','canceled','rejected']);
        $this->scopeOrders($topProducts, $user, 'so.location_id');
        $topProducts = $topProducts->select('soi.product_name')->selectRaw('SUM(soi.quantity) as sold, SUM(soi.line_total) as revenue')
            ->groupBy('soi.product_name')->orderByDesc('revenue')->limit(5)->get()
            ->map(fn($r)=>['name'=>$r->product_name,'sold'=>(float)$r->sold,'revenue'=>(float)$r->revenue])->values();

        $recent = $orders()->orderByDesc('created_at')->limit(6)->get(['id','order_number','customer_name','grand_total','status','created_at'])
            ->map(fn($r)=>['id'=>(int)$r->id,'number'=>$r->order_number,'customer'=>$r->customer_name,'amount'=>(float)$r->grand_total,'status'=>$r->status,'created_at'=>$r->created_at])->values();

        if (! $canViewOrders) {
            $revenue = $orderCount = $previousRevenue = $previousOrders = $customers = $previousCustomers = 0;
            $aov = $previousAov = 0.0;
            $statuses = collect();
            $daily = collect();
            $topProducts = collect();
            $recent = collect();
        } elseif (! $canViewProducts) {
            $topProducts = collect();
        }

        $stock = DB::table('inventory_stocks');
        $this->locations->scopeViewable($stock, $user, 'location_id');
        $inventory = (clone $stock)->selectRaw("COUNT(*) as stock_records, COALESCE(SUM(quantity),0) as on_hand, COALESCE(SUM(GREATEST(quantity-reserved_quantity,0)),0) as available")
            ->selectRaw("SUM(CASE WHEN quantity-reserved_quantity <= 0 THEN 1 ELSE 0 END) as out_of_stock")
            ->selectRaw("SUM(CASE WHEN low_stock_threshold > 0 AND quantity-reserved_quantity > 0 AND quantity-reserved_quantity <= low_stock_threshold THEN 1 ELSE 0 END) as low_stock")
            ->first();

        $productsCount = $canViewProducts ? (int) DB::table('products')->whereNull('deleted_at')->count() : 0;
        if (! $canViewInventory) {
            $inventory = (object) ['stock_records' => 0, 'on_hand' => 0, 'available' => 0, 'low_stock' => 0, 'out_of_stock' => 0];
        }

        // Customer acquisition is calculated from actual customer records, never sample chart data.
        $growthTo = now()->endOfDay();
        $growthFrom = now()->subDays(29)->startOfDay();
        $growthPreviousFrom = $growthFrom->copy()->subDays(30);
        $growthPreviousTo = $growthFrom->copy()->subSecond();
        $growthRows = DB::table('customers')
            ->whereBetween('created_at', [$growthFrom, $growthTo])
            ->selectRaw('DATE(created_at) as date, COUNT(*) as total')
            ->groupByRaw('DATE(created_at)')
            ->orderByRaw('DATE(created_at)')
            ->get()->keyBy('date');
        $customerGrowthDaily = collect();
        $growthDay = $growthFrom->copy()->startOfDay();
        while ($growthDay->lte($growthTo)) {
            $dateKey = $growthDay->toDateString();
            $customerGrowthDaily->push([
                'date' => $dateKey,
                'label' => $growthDay->format('j M'),
                'count' => (int) ($growthRows->get($dateKey)->total ?? 0),
            ]);
            $growthDay = $growthDay->addDay();
        }
        $newCustomers = $canViewCustomers ? (int) DB::table('customers')->whereBetween('created_at', [$growthFrom, $growthTo])->count() : 0;
        if (! $canViewCustomers) {
            $customerGrowthDaily = collect();
        }
        $previousNewCustomers = $canViewCustomers ? (int) DB::table('customers')->whereBetween('created_at', [$growthPreviousFrom, $growthPreviousTo])->count() : 0;

        // Today's assigned/created work items are sourced from the calendar workspace.
        $todayTasks = collect();
        if (Schema::hasTable('workspace_calendar_events')) {
            $todayTasks = DB::table('workspace_calendar_events as e')
                ->leftJoin('users as assignee', 'assignee.id', '=', 'e.assigned_to')
                ->leftJoin('customers as customer', 'customer.id', '=', 'e.customer_id')
                ->whereDate('e.starts_at', now()->toDateString())
                ->whereNotIn('e.status', ['cancelled'])
                ->where(function ($query) use ($user): void {
                    $query->where('e.assigned_to', $user->id)
                        ->orWhere('e.created_by', $user->id);
                })
                ->orderByRaw("CASE e.priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END")
                ->orderBy('e.starts_at')
                ->limit(8)
                ->get(['e.id','e.title','e.type','e.starts_at','e.priority','e.status','e.assigned_to','assignee.name as assignee_name','customer.name as customer_name'])
                ->map(fn ($task) => [
                    'id' => (int) $task->id,
                    'title' => $task->title,
                    'type' => $task->type,
                    'starts_at' => $task->starts_at,
                    'time_label' => Carbon::parse($task->starts_at)->format('g:i A'),
                    'priority' => $task->priority,
                    'status' => $task->status,
                    'assignee_name' => $task->assignee_name,
                    'customer_name' => $task->customer_name,
                ])->values();
        }
        $range = ['key'=>$rangeKey,'from'=>$fromDate->toDateString(),'to'=>$toDate->toDateString()];

        return [
            'user'=>['id'=>$user->id,'name'=>$user->name,'email'=>$user->email],
            'roles'=>$user->roles()->where('roles.is_active',true)->orderBy('roles.name')->get(['roles.id','roles.name','roles.slug']),
            'capabilities'=>[
                'canManageUsers'=>$this->authorization->canAny($user,['system.users.create','system.users.update','system.users.deactivate','system.users.manage_roles']),
                'canManageRoles'=>$this->authorization->canAny($user,['system.roles.create','system.roles.update','system.roles.delete','system.roles.manage_permissions']),
                'canViewReports'=>$this->authorization->can($user,'system.reports.view'),
                'canViewOrders'=>$canViewOrders,
                'canViewCustomers'=>$canViewCustomers,
                'canViewProducts'=>$canViewProducts,
                'canCreateProducts'=>$this->authorization->can($user,'system.products.create'),
                'canViewInventory'=>$canViewInventory,
                'canViewFinance'=>$canViewFinance,
                'canViewProcurement'=>$canViewProcurement,
                'canViewMarketing'=>$canViewMarketing,
                'canViewAnalytics'=>$canViewAnalytics,
                'canViewReturns'=>$canViewReturns,
                'canViewShipping'=>$canViewShipping,
            ],
            'dashboard'=>[
                'range'=>$range,
                'summary'=>[
                    'revenue'=>$revenue,'orders'=>$orderCount,'customers'=>$customers,'average_order_value'=>$aov,
                    'previous_revenue'=>$previousRevenue,'previous_orders'=>$previousOrders,'previous_customers'=>$previousCustomers,'previous_average_order_value'=>$previousAov,
                    'revenue_change'=>$this->change($revenue,$previousRevenue),'orders_change'=>$this->change($orderCount,$previousOrders),
                    'customers_change'=>$this->change($customers,$previousCustomers),'aov_change'=>$this->change($aov,$previousAov),
                ],
                'order_status'=>$statuses,'daily'=>$daily,'top_products'=>$topProducts,'recent_orders'=>$recent,
                'inventory'=>['products'=>$productsCount,'stock_records'=>(int)($inventory->stock_records ?? 0),'on_hand'=>(float)($inventory->on_hand ?? 0),'available'=>(float)($inventory->available ?? 0),'low_stock'=>(int)($inventory->low_stock ?? 0),'out_of_stock'=>(int)($inventory->out_of_stock ?? 0)],
                'customer_growth'=>[
                    'total'=>$newCustomers,
                    'change'=>$this->change($newCustomers, $previousNewCustomers),
                    'daily'=>$customerGrowthDaily,
                ],
                'today_tasks'=>$todayTasks,
                'cost_analytics'=>$costAnalytics,
                'returning_customers'=>$returningCustomers,
                'fulfillment'=>$fulfillment,
                'business_history'=>$businessHistory,
                'procurement'=>$procurement,
                'shipping'=>$shipping,
                'returns'=>$returns,
                'finance'=>$finance,
                'sales_channels'=>$salesChannels,
                'tracking'=>['traffic'=>'not_configured','product_views'=>'not_configured','conversion'=>'not_configured'],
            ],
        ];
    }

    private function scopeOrders(Builder $query, User $user, string $column = 'location_id'): Builder
    {
        return $this->locations->scopeViewable($query, $user, $column);
    }

    private function change(float|int $current, float|int $previous): ?float
    {
        if ($previous == 0) return $current == 0 ? 0.0 : null;
        return round((($current - $previous) / abs($previous)) * 100, 1);
    }
}
