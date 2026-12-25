<?php
namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\CustomerSegment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CustomerAudienceController extends Controller
{
    public function groups(): JsonResponse
    {
        $groups = CustomerGroup::query()->withCount('customers')->orderByDesc('id')->paginate(20);
        return response()->json($groups);
    }
    public function storeGroup(Request $request): JsonResponse
    {
        $data = $request->validate(['name'=>['required','string','max:120','unique:customer_groups,name'],'description'=>['nullable','string','max:500'],'color'=>['nullable','string','max:20'],'is_active'=>['sometimes','boolean']]);
        $data['created_by'] = $request->user()->id;
        return response()->json(['data'=>CustomerGroup::create($data)],201);
    }
    public function updateGroup(Request $request, CustomerGroup $group): JsonResponse
    {
        $data = $request->validate(['name'=>['required','string','max:120',Rule::unique('customer_groups')->ignore($group->id)],'description'=>['nullable','string','max:500'],'color'=>['nullable','string','max:20'],'is_active'=>['required','boolean']]);
        $group->update($data); return response()->json(['data'=>$group->fresh()->loadCount('customers')]);
    }
    public function deleteGroup(CustomerGroup $group): JsonResponse
    { $group->delete(); return response()->json(['message'=>'Customer group deleted.']); }
    public function groupMembers(CustomerGroup $group): JsonResponse
    {
        return response()->json([
            'data' => $group->customers()
                ->select('customers.id', 'customers.name', 'customers.customer_code', 'customers.phone', 'customers.email')
                ->orderBy('customers.name')
                ->get(),
        ]);
    }
    public function syncMembers(Request $request, CustomerGroup $group): JsonResponse
    {
        $data=$request->validate(['customer_ids'=>['required','array','max:1000'],'customer_ids.*'=>['integer','distinct','exists:customers,id']]);
        $group->customers()->syncWithPivotValues($data['customer_ids'], ['added_by'=>$request->user()->id]);
        return response()->json(['message'=>'Group membership updated.','members_count'=>$group->customers()->count()]);
    }
    public function segments(): JsonResponse
    { return response()->json(CustomerSegment::query()->orderByDesc('id')->paginate(20)); }
    public function storeSegment(Request $request): JsonResponse
    {
        $data=$this->validateSegment($request); $data['created_by']=$request->user()->id;
        $segment=CustomerSegment::create($data);
        return response()->json(['data'=>$segment,'matched_count'=>$this->querySegment($segment)->count()],201);
    }
    public function updateSegment(Request $request, CustomerSegment $segment): JsonResponse
    { $segment->update($this->validateSegment($request, $segment)); return response()->json(['data'=>$segment->fresh(),'matched_count'=>$this->querySegment($segment)->count()]); }
    public function deleteSegment(CustomerSegment $segment): JsonResponse
    { $segment->delete(); return response()->json(['message'=>'Customer segment deleted.']); }
    public function segmentPreview(CustomerSegment $segment): JsonResponse
    { $query=$this->querySegment($segment); return response()->json(['matched_count'=>(clone $query)->count(),'data'=>$query->orderBy('name')->paginate(25)]); }
    private function validateSegment(Request $request, ?CustomerSegment $segment = null): array
    {
        return $request->validate([
            'name'=>['required','string','max:120',Rule::unique('customer_segments','name')->ignore($segment?->id)],
            'description'=>['nullable','string','max:500'],'is_active'=>['sometimes','boolean'],
            'rules'=>['required','array','min:1','max:8'],
            'rules.*.field'=>['required',Rule::in(['status','district','division','has_phone','has_email','min_orders','min_spend','last_order_days','repeat_customer'])],
            'rules.*.operator'=>['required',Rule::in(['=','>=','<=','contains','is_true','is_false'])],
            'rules.*.value'=>['nullable'],
        ]);
    }
    private function querySegment(CustomerSegment $segment)
    {
        $query=Customer::query()->withCount(['orders' => fn ($orders) => $orders->whereNotIn('status', ['cancelled'])]);
        foreach (($segment->rules ?? []) as $rule) {
            $field=$rule['field']; $op=$rule['operator']; $value=$rule['value'] ?? null;
            switch ($field) {
                case 'status': $query->where('status',$value); break;
                case 'district': $op==='contains' ? $query->where('district','like','%'.addcslashes((string)$value,'%_').'%') : $query->where('district',$value); break;
                case 'division': $query->where('division',$value); break;
                case 'has_phone': $query->where(fn($q)=>$op==='is_true'?$q->whereNotNull('normalized_phone')->where('normalized_phone','<>',''):$q->whereNull('normalized_phone')->orWhere('normalized_phone','')); break;
                case 'has_email': $query->where(fn($q)=>$op==='is_true'?$q->whereNotNull('normalized_email')->where('normalized_email','<>',''):$q->whereNull('normalized_email')->orWhere('normalized_email','')); break;
                case 'min_orders': $query->whereHas('orders', fn ($orders) => $orders->whereNotIn('status', ['cancelled']), '>=', max(1, (int) $value)); break;
                case 'min_spend':
                    // Server-authoritative sales orders are the source of this
                    // customer segment metric; cancelled orders are excluded.
                    $query->whereIn('id', function ($subquery) use ($value): void {
                        $subquery->select('customer_id')
                            ->from('sales_orders')
                            ->whereNotIn('status', ['cancelled'])
                            ->whereNotNull('customer_id')
                            ->groupBy('customer_id')
                            ->havingRaw('SUM(grand_total) >= ?', [(float) $value]);
                    });
                    break;
                case 'last_order_days': $query->whereHas('orders', fn ($orders) => $orders->whereNotIn('status', ['cancelled'])->where('created_at', '>=', now()->subDays(max(0, (int) $value)))); break;
                case 'repeat_customer':
                    if ($op === 'is_true') {
                        $query->whereHas('orders', fn ($orders) => $orders->whereNotIn('status', ['cancelled']), '>=', 2);
                    } else {
                        $query->where(function ($customerQuery): void {
                            $customerQuery->whereDoesntHave('orders', fn ($orders) => $orders->whereNotIn('status', ['cancelled']))
                                ->orWhereHas('orders', fn ($orders) => $orders->whereNotIn('status', ['cancelled']), '<', 2);
                        });
                    }
                    break;
            }
        }
        return $query;
    }
}
