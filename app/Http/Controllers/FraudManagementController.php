<?php

namespace App\Http\Controllers;

use App\Models\OrderIpRestriction;
use App\Models\SalesOrderRiskAssessment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class FraudManagementController extends Controller
{
    public function page(Request $request): Response
    {
        abort_unless($request->user()?->can('system.orders.risk.manage'), 403);
        return Inertia::render('FraudManagement/Index', ['userName' => $request->user()->name, 'userEmail' => $request->user()->email]);
    }

    public function overview(Request $request): JsonResponse
    {
        $this->authorizeAccess($request);
        $this->expireDue();
        $assessments = SalesOrderRiskAssessment::query()->with('order:id,order_number,customer_name,customer_phone,status,created_at')->latest()->limit(30)->get();
        return response()->json(['data' => [
            'total_assessments' => SalesOrderRiskAssessment::count(),
            'high_risk' => SalesOrderRiskAssessment::where('level', 'high')->whereIn('decision', ['manual_review', 'verify'])->count(),
            'pending_review' => SalesOrderRiskAssessment::whereIn('decision', ['manual_review', 'verify'])->count(),
            'active_ip_blocks' => OrderIpRestriction::where('status', 'active')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->count(),
            'assessments' => $assessments,
            'ip_activity' => DB::table('sales_orders')->select('checkout_ip_address')->selectRaw('COUNT(*) as order_count, MAX(created_at) as last_order_at')->whereNotNull('checkout_ip_address')->where('created_at', '>=', now()->subDays(7))->groupBy('checkout_ip_address')->orderByDesc('order_count')->limit(30)->get(),
            'ip_restrictions' => OrderIpRestriction::with('creator:id,name')->latest()->limit(100)->get(),
        ]]);
    }

    public function blockIp(Request $request): JsonResponse
    {
        $this->authorizeAccess($request);
        $data = $request->validate([
            'ip_address' => ['required', 'ip'], 'reason' => ['required', 'string', 'min:3', 'max:500'],
            'duration' => ['required', Rule::in(['15m', '1h', '6h', '24h', '3d', '7d', '30d', 'custom', 'permanent'])],
            'expires_at' => ['required_if:duration,custom', 'nullable', 'date', 'after:now'],
        ]);
        $expiresAt = match ($data['duration']) {
            '15m' => now()->addMinutes(15), '1h' => now()->addHour(), '6h' => now()->addHours(6),
            '24h' => now()->addDay(), '3d' => now()->addDays(3), '7d' => now()->addDays(7),
            '30d' => now()->addDays(30), 'custom' => $data['expires_at'], default => null,
        };
        $restriction = DB::transaction(function () use ($data, $expiresAt, $request) {
            OrderIpRestriction::query()->where('ip_address', $data['ip_address'])->where('status', 'active')->update(['status' => 'superseded']);
            return OrderIpRestriction::create(['ip_address' => $data['ip_address'], 'reason' => trim($data['reason']), 'status' => 'active', 'starts_at' => now(), 'expires_at' => $expiresAt, 'created_by' => $request->user()->id]);
        });
        return response()->json(['message' => 'IP restriction created.', 'data' => $restriction], 201);
    }

    public function releaseIp(Request $request, OrderIpRestriction $restriction): JsonResponse
    {
        $this->authorizeAccess($request);
        $data = $request->validate(['release_note' => ['nullable', 'string', 'max:500']]);
        abort_unless($restriction->status === 'active', 409, 'This restriction is not active.');
        $restriction->update(['status' => 'released', 'released_by' => $request->user()->id, 'released_at' => now(), 'release_note' => $data['release_note'] ?? null]);
        return response()->json(['message' => 'IP restriction released.', 'data' => $restriction->refresh()]);
    }

    private function authorizeAccess(Request $request): void { abort_unless($request->user()?->can('system.orders.risk.manage'), 403); }

    private function expireDue(): void
    {
        OrderIpRestriction::query()->where('status', 'active')->whereNotNull('expires_at')->where('expires_at', '<=', now())->update(['status' => 'expired']);
    }
}
