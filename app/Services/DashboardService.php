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

        $stock = DB::table('inventory_stocks');
        $this->locations->scopeViewable($stock, $user, 'location_id');
        $inventory = (clone $stock)->selectRaw("COUNT(*) as stock_records, COALESCE(SUM(quantity),0) as on_hand, COALESCE(SUM(GREATEST(quantity-reserved_quantity,0)),0) as available")
            ->selectRaw("SUM(CASE WHEN quantity-reserved_quantity <= 0 THEN 1 ELSE 0 END) as out_of_stock")
            ->selectRaw("SUM(CASE WHEN low_stock_threshold > 0 AND quantity-reserved_quantity > 0 AND quantity-reserved_quantity <= low_stock_threshold THEN 1 ELSE 0 END) as low_stock")
            ->first();

        $productsCount = (int) DB::table('products')->whereNull('deleted_at')->count();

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
        $newCustomers = (int) DB::table('customers')->whereBetween('created_at', [$growthFrom, $growthTo])->count();
        $previousNewCustomers = (int) DB::table('customers')->whereBetween('created_at', [$growthPreviousFrom, $growthPreviousTo])->count();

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
