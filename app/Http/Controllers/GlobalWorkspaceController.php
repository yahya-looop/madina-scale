<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class GlobalWorkspaceController extends Controller
{
    public function search(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user, 401);

        $term = trim((string) $request->query('q', ''));
        if (mb_strlen($term) < 2) {
            return response()->json(['data' => []]);
        }

        // LOWER() keeps matching case-insensitive on PostgreSQL, MySQL and SQLite.
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($term));
        $like = '%' . $escaped . '%';
        $matches = [];

        $add = static function (iterable $rows) use (&$matches): void {
            foreach ($rows as $row) {
                $matches[] = $row;
            }
        };

        if ($user->can('system.orders.view')) {
            $orders = SalesOrder::query()
                ->where(function ($query) use ($like): void {
                    foreach (['order_number', 'customer_name', 'customer_phone', 'customer_email'] as $index => $column) {
                        $method = $index === 0 ? 'whereRaw' : 'orWhereRaw';
                        $query->{$method}("LOWER(COALESCE({$column}, '')) LIKE ?", [$like]);
                    }
                    $query->orWhereHas('items', function ($itemQuery) use ($like): void {
                        $itemQuery->whereRaw("LOWER(COALESCE(product_name, '')) LIKE ?", [$like])
                            ->orWhereRaw("LOWER(COALESCE(sku, '')) LIKE ?", [$like])
                            ->orWhereHas('product', function ($productQuery) use ($like): void {
                                $productQuery->whereRaw("LOWER(COALESCE(name, '')) LIKE ?", [$like])
                                    ->orWhereRaw("LOWER(COALESCE(sku, '')) LIKE ?", [$like])
                                    ->orWhereRaw("LOWER(COALESCE(model_number, '')) LIKE ?", [$like]);
                            })
                            ->orWhereHas('variant', function ($variantQuery) use ($like): void {
                                $variantQuery->whereRaw("LOWER(COALESCE(name, '')) LIKE ?", [$like])
                                    ->orWhereRaw("LOWER(COALESCE(sku, '')) LIKE ?", [$like])
                                    ->orWhereRaw("LOWER(COALESCE(barcode, '')) LIKE ?", [$like]);
                            });
                    });
                })
                ->latest()->limit(8)
                ->get(['id', 'order_number', 'customer_name', 'customer_phone', 'status']);

            $add($orders->map(fn ($order) => [
                'type' => 'order',
                'title' => $order->order_number,
                'subtitle' => trim(($order->customer_name ?? '') . ' · ' . ($order->customer_phone ?? '')),
                'url' => '/backend/orders/' . $order->id,
                'meta' => $order->status,
            ]));
        }

        if ($user->can('system.customers.view')) {
            $customers = Customer::query()
                ->where(function ($query) use ($like): void {
                    foreach (['name', 'phone', 'email', 'customer_code', 'company_name'] as $index => $column) {
                        $method = $index === 0 ? 'whereRaw' : 'orWhereRaw';
                        $query->{$method}("LOWER(COALESCE({$column}, '')) LIKE ?", [$like]);
                    }
                })->latest()->limit(8)->get(['id', 'customer_code', 'name', 'phone', 'email', 'company_name']);

            $add($customers->map(fn ($customer) => [
                'type' => 'customer',
                'title' => $customer->name,
                'subtitle' => trim(($customer->customer_code ?? '') . ' · ' . ($customer->phone ?? '') . ' · ' . ($customer->email ?? '')),
                'url' => '/backend/customers/' . $customer->id,
            ]));
        }

        if ($user->can('system.products.view')) {
            $products = Product::query()
                ->where(function ($query) use ($like): void {
                    foreach (['name', 'sku', 'barcode', 'model_number'] as $index => $column) {
                        $method = $index === 0 ? 'whereRaw' : 'orWhereRaw';
                        $query->{$method}("LOWER(COALESCE({$column}, '')) LIKE ?", [$like]);
                    }
                    $query->orWhereHas('variants', function ($variantQuery) use ($like): void {
                        $variantQuery->whereRaw("LOWER(COALESCE(name, '')) LIKE ?", [$like])
                            ->orWhereRaw("LOWER(COALESCE(sku, '')) LIKE ?", [$like])
                            ->orWhereRaw("LOWER(COALESCE(barcode, '')) LIKE ?", [$like]);
                    });
                })
                ->limit(8)->get(['id', 'name', 'sku', 'model_number', 'status']);

            $add($products->map(fn ($product) => [
                'type' => 'product',
                'title' => $product->name,
                'subtitle' => trim(($product->sku ?? '') . ' · ' . ($product->model_number ?? '')),
                'url' => '/backend/products/' . $product->id . '/edit',
                'meta' => $product->status,
            ]));
        }

        if ($user->can('system.crm.leads.view')) {
            $leads = \App\Models\Lead::query()
                ->where(function ($query) use ($like): void {
                    foreach (['lead_code', 'name', 'phone', 'email'] as $index => $column) {
                        $method = $index === 0 ? 'whereRaw' : 'orWhereRaw';
                        $query->{$method}("LOWER(COALESCE({$column}, '')) LIKE ?", [$like]);
                    }
                })->latest()->limit(5)->get(['id', 'lead_code', 'name', 'phone', 'status']);

            $add($leads->map(fn ($lead) => [
                'type' => 'lead',
                'title' => $lead->name,
                'subtitle' => trim(($lead->lead_code ?? '') . ' · ' . ($lead->phone ?? '')),
                'url' => '/backend/sales-crm/leads/' . $lead->id,
                'meta' => $lead->status,
            ]));
        }

        if ($user->can('system.finance.view') || $user->can('system.finance.transactions.view')) {
            $transactions = \App\Models\FinancialTransaction::query()
                ->where(function ($query) use ($like): void {
                    foreach (['transaction_number', 'reference', 'description'] as $index => $column) {
                        $method = $index === 0 ? 'whereRaw' : 'orWhereRaw';
                        $query->{$method}("LOWER(COALESCE({$column}, '')) LIKE ?", [$like]);
                    }
                })->latest()->limit(5)->get(['id', 'transaction_number', 'reference', 'description', 'type']);

            $add($transactions->map(fn ($transaction) => [
                'type' => 'transaction',
                'title' => $transaction->transaction_number ?: ($transaction->reference ?: 'Transaction #' . $transaction->id),
                'subtitle' => trim(($transaction->type ?? '') . ' · ' . ($transaction->description ?? '')),
                'url' => '/backend/finance/transactions',
            ]));
        }

        if ($user->can('system.procurement.view')) {
            $invoices = \App\Models\SupplierInvoice::query()
                ->where(function ($query) use ($like): void {
                    $query->whereRaw("LOWER(COALESCE(invoice_number, '')) LIKE ?", [$like])
                        ->orWhereHas('supplier', fn ($supplierQuery) => $supplierQuery->whereRaw("LOWER(COALESCE(name, '')) LIKE ?", [$like]));
                })->latest()->limit(5)->get(['id', 'invoice_number', 'status']);

            $add($invoices->map(fn ($invoice) => [
                'type' => 'invoice',
                'title' => $invoice->invoice_number,
                'subtitle' => 'Supplier invoice · ' . $invoice->status,
                'url' => '/backend/procurement',
                'meta' => $invoice->status,
            ]));
        }

        return response()->json([
            'data' => collect($matches)->unique(fn ($item) => $item['type'] . ':' . $item['url'] . ':' . $item['title'])->take(25)->values(),
        ]);
    }

    public function notifications(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user, 401);
        $rows = $user->notifications()->where('type', 'not like', '%message%')->where('type', 'not like', '%chat%')->latest()->limit(50)->get();
        return response()->json([
            'unread_count' => $user->notifications()->whereNull('read_at')->where('type', 'not like', '%message%')->where('type', 'not like', '%chat%')->count(),
            'data' => $rows->map(fn ($n) => [
                'id'=>$n->id, 'type'=>$n->type, 'data'=>$n->data,
                'read_at'=>$n->read_at?->toISOString(), 'created_at'=>$n->created_at?->toISOString(),
            ]),
        ]);
    }

    public function markNotificationRead(Request $request, string $notification): JsonResponse
    {
        $record = $request->user()->notifications()->whereKey($notification)->firstOrFail();
        $record->markAsRead();
        return response()->json(['unread_count'=>$request->user()->unreadNotifications()->count()]);
    }

    public function calendarIndex(Request $request): JsonResponse
    {
        abort_unless($request->user(), 401);
        $from = $request->date('from') ?? now()->startOfMonth();
        $to = $request->date('to') ?? now()->endOfMonth();
        $rows = DB::table('workspace_calendar_events as e')
            ->leftJoin('users as u','u.id','=','e.assigned_to')
            ->leftJoin('customers as c','c.id','=','e.customer_id')
            ->whereBetween('e.starts_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->where(function ($q) use ($request) { $q->whereNull('e.assigned_to')->orWhere('e.assigned_to',$request->user()->id)->orWhere('e.created_by',$request->user()->id); })
            ->orderBy('e.starts_at')
            ->get(['e.*','u.name as assignee_name','c.name as customer_name','c.phone as customer_phone']);
        return response()->json(['data'=>$rows]);
    }

    public function calendarUsers(Request $request): JsonResponse
    {
        abort_unless($request->user(), 401);
        return response()->json(['current_user_id'=>$request->user()->id,'data'=>User::query()->where('status','active')->orderBy('name')->get(['id','name','email','designation'])]);
    }

    public function calendarCustomers(Request $request): JsonResponse
    {
        abort_unless($request->user(), 401);
        return response()->json(['data'=>Customer::query()->orderBy('name')->limit(500)->get(['id','name','phone','customer_code'])]);
    }

    public function calendarStore(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user, 401);
        $data = $request->validate([
            'title'=>['required','string','max:180'],
            'description'=>['nullable','string','max:5000'],
            'type'=>['required',Rule::in(['task','follow_up','meeting','reminder'])],
            'starts_at'=>['required','date'],
            'ends_at'=>['nullable','date','after_or_equal:starts_at'],
            'assigned_to'=>['nullable','integer','exists:users,id'],
            'customer_id'=>['nullable','integer','exists:customers,id'],
            'priority'=>['required',Rule::in(['low','normal','high','urgent'])],
        ]);
        $id = DB::table('workspace_calendar_events')->insertGetId([
            ...$data, 'status'=>'pending', 'created_by'=>$user->id,
            'created_at'=>now(), 'updated_at'=>now(),
        ]);
        if (! empty($data['assigned_to']) && (int) $data['assigned_to'] !== (int) $user->id && Schema::hasTable('notifications')) {
            DB::table('notifications')->insert([
                'id'=>(string) \Illuminate\Support\Str::uuid(),
                'type'=>'workspace.task.assigned',
                'notifiable_type'=>User::class,
                'notifiable_id'=>(int)$data['assigned_to'],
                'data'=>json_encode([
                    'category'=>'task',
                    'title'=>'New task assigned',
                    'body'=>$data['title'],
                    'url'=>'/backend/dashboard',
                    'event_id'=>$id,
                ], JSON_THROW_ON_ERROR),
                'read_at'=>null, 'created_at'=>now(), 'updated_at'=>now(),
            ]);
        }
        return response()->json(['data'=>DB::table('workspace_calendar_events')->where('id',$id)->first()],201);
    }

    public function calendarUpdate(Request $request, int $event): JsonResponse
    {
        $user = $request->user();
        $row = DB::table('workspace_calendar_events')->where('id',$event)->first();
        $canManageSystemFollowUp = $row
            && $row->created_by === null
            && ($row->source_type ?? null) === 'lead_follow_up'
            && $user->can('system.crm.leads.view');
        abort_unless($row && ((int)$row->created_by === (int)$user->id || (int)$row->assigned_to === (int)$user->id || $user->can('system.settings.manage') || $canManageSystemFollowUp), 403);
        $data = $request->validate([
            'title'=>['sometimes','required','string','max:180'],
            'description'=>['nullable','string','max:5000'],
            'type'=>['sometimes',Rule::in(['task','follow_up','meeting','reminder'])],
            'starts_at'=>['sometimes','required','date'],
            'ends_at'=>['nullable','date'],
            'assigned_to'=>['nullable','integer','exists:users,id'],
            'customer_id'=>['nullable','integer','exists:customers,id'],
            'priority'=>['sometimes',Rule::in(['low','normal','high','urgent'])],
            'status'=>['sometimes',Rule::in(['pending','in_progress','completed','cancelled'])],
        ]);
        $data['updated_at']=now();
        DB::table('workspace_calendar_events')->where('id',$event)->update($data);
        return response()->json(['data'=>DB::table('workspace_calendar_events')->where('id',$event)->first()]);
    }

    public function calendarDelete(Request $request, int $event): JsonResponse
    {
        $user=$request->user();
        $row=DB::table('workspace_calendar_events')->where('id',$event)->first();
        $canManageSystemFollowUp = $row
            && $row->created_by === null
            && ($row->source_type ?? null) === 'lead_follow_up'
            && $user->can('system.crm.leads.view');
        abort_unless($row && ((int)$row->created_by === (int)$user->id || (int)$row->assigned_to === (int)$user->id || $user->can('system.settings.manage') || $canManageSystemFollowUp), 403);
        DB::table('workspace_calendar_events')->where('id',$event)->delete();
        return response()->json(['success'=>true]);
    }
}
