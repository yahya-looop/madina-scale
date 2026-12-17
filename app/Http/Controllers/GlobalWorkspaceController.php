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
        if (mb_strlen($term) < 2) return response()->json(['data' => []]);

        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
        $items = [];

        if ($user->can('system.orders.view')) {
            $items = array_merge($items, SalesOrder::query()
                ->where(fn ($q) => $q->where('order_number', 'like', $like)->orWhere('customer_name', 'like', $like)->orWhere('customer_phone', 'like', $like))
                ->latest()->limit(5)->get(['id','order_number','customer_name','customer_phone','status'])
                ->map(fn ($x) => ['type'=>'order','title'=>$x->order_number,'subtitle'=>trim(($x->customer_name ?? '').' · '.($x->customer_phone ?? '')),'url'=>'/backend/orders/'.$x->id,'meta'=>$x->status])->all());
        }
        if ($user->can('system.customers.view')) {
            $items = array_merge($items, Customer::query()
                ->where(fn ($q) => $q->where('name','like',$like)->orWhere('phone','like',$like)->orWhere('email','like',$like)->orWhere('customer_code','like',$like))
                ->latest()->limit(5)->get(['id','customer_code','name','phone','email'])
                ->map(fn ($x) => ['type'=>'customer','title'=>$x->name,'subtitle'=>trim(($x->customer_code ?? '').' · '.($x->phone ?? '').' · '.($x->email ?? '')),'url'=>'/backend/customers/'.$x->id])->all());
        }
        if ($user->can('system.crm.leads.view')) {
            $items = array_merge($items, \App\Models\Lead::query()
                ->where(fn ($q) => $q->where('lead_code','like',$like)->orWhere('name','like',$like)->orWhere('phone','like',$like)->orWhere('email','like',$like))
                ->latest()->limit(4)->get(['id','lead_code','name','phone','status'])
                ->map(fn ($x) => ['type'=>'lead','title'=>$x->name,'subtitle'=>trim(($x->lead_code ?? '').' · '.($x->phone ?? '')),'url'=>'/backend/sales-crm/leads/'.$x->id,'meta'=>$x->status])->all());
        }
        if ($user->can('system.products.view')) {
            $items = array_merge($items, Product::query()
                ->where(fn ($q) => $q->where('name','like',$like)->orWhere('sku','like',$like)->orWhere('barcode','like',$like))
                ->limit(5)->get(['id','name','sku','status'])
                ->map(fn ($x) => ['type'=>'product','title'=>$x->name,'subtitle'=>$x->sku ?? 'Product','url'=>'/backend/products/'.$x->id.'/edit','meta'=>$x->status])->all());
        }
        return response()->json(['data'=>array_slice($items,0,12)]);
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
