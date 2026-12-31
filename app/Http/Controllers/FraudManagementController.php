<?php

namespace App\Http\Controllers;

use App\Models\OrderIpRestriction;
use App\Models\SalesOrderRiskAssessment;
use App\Services\SettingsService;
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
            'automatic_blocks' => OrderIpRestriction::where('source', 'automatic')->count(),
            'recent_automatic_blocks' => OrderIpRestriction::where('source', 'automatic')->where('created_at', '>=', now()->subDays(7))->count(),
            'automation_settings' => [
                'enabled' => (bool) app(SettingsService::class)->get('fraud.auto_ip_block_enabled', config('order_integrations.risk.auto_ip_block_enabled', true)),
                'threshold' => (int) app(SettingsService::class)->get('fraud.auto_ip_block_threshold', config('order_integrations.risk.auto_ip_block_threshold', 3)),
                'window_minutes' => (int) app(SettingsService::class)->get('fraud.ip_velocity_window_minutes', config('order_integrations.risk.ip_velocity_window_minutes', 10)),
                'duration_minutes' => (int) app(SettingsService::class)->get('fraud.auto_ip_block_duration_minutes', config('order_integrations.risk.auto_ip_block_duration_minutes', 60)),
            ],
            'assessments' => $assessments,
            'ip_activity' => DB::table('sales_orders')->select('checkout_ip_address')->selectRaw('COUNT(*) as order_count, MAX(created_at) as last_order_at')->whereNotNull('checkout_ip_address')->where('created_at', '>=', now()->subDays(7))->groupBy('checkout_ip_address')->orderByDesc('order_count')->limit(30)->get(),
            'ip_restrictions' => OrderIpRestriction::with('creator:id,name')->latest()->limit(100)->get(),
            'automatic_restrictions' => OrderIpRestriction::query()
                ->where('source', 'automatic')
                ->with(['creator:id,name', 'releaser:id,name'])
                ->latest()
                ->limit(50)
                ->get()
                ->map(function (OrderIpRestriction $restriction) {
                    $windowMinutes = max(1, (int) ($restriction->detection_window_minutes ?: 10));
                    $orders = DB::table('sales_orders')
                        ->where('checkout_ip_address', $restriction->ip_address)
                        ->whereBetween('created_at', [
                            $restriction->starts_at->copy()->subMinutes($windowMinutes),
                            $restriction->starts_at,
                        ])
                        ->orderBy('created_at')
                        ->limit(25)
                        ->get([
                            'id', 'order_number', 'customer_name', 'customer_phone',
                            'status', 'grand_total', 'payment_method', 'created_at',
                        ]);

                    return [
                        'id' => $restriction->id,
                        'ip_address' => $restriction->ip_address,
                        'reason' => $restriction->reason,
                        'status' => $restriction->status,
                        'starts_at' => $restriction->starts_at,
                        'expires_at' => $restriction->expires_at,
                        'released_at' => $restriction->released_at,
                        'release_note' => $restriction->release_note,
                        'released_by' => $restriction->releaser?->name,
                        'created_by' => $restriction->creator?->name,
                        'trigger_order_count' => $restriction->trigger_order_count,
                        'detection_window_minutes' => $windowMinutes,
                        'orders' => $orders,
                    ];
                }),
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
            return OrderIpRestriction::create(['ip_address' => $data['ip_address'], 'reason' => trim($data['reason']), 'status' => 'active', 'starts_at' => now(), 'expires_at' => $expiresAt, 'created_by' => $request->user()->id, 'source' => 'manual']);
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


    public function updateAutomationSettings(Request $request, SettingsService $settings): JsonResponse
    {
        $this->authorizeAccess($request);
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'threshold' => ['required', 'integer', 'min:2', 'max:100'],
            'window_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:43200'],
        ]);

        DB::transaction(function () use ($data, $settings, $request): void {
            $old = [
                'enabled' => $settings->get('fraud.auto_ip_block_enabled', true),
                'threshold' => $settings->get('fraud.auto_ip_block_threshold', 3),
                'window_minutes' => $settings->get('fraud.ip_velocity_window_minutes', 10),
                'duration_minutes' => $settings->get('fraud.auto_ip_block_duration_minutes', 60),
            ];

            $settings->set('fraud.auto_ip_block_enabled', (bool) $data['enabled'], 'fraud', 'boolean');
            $settings->set('fraud.auto_ip_block_threshold', (int) $data['threshold'], 'fraud', 'integer');
            $settings->set('fraud.ip_velocity_window_minutes', (int) $data['window_minutes'], 'fraud', 'integer');
            $settings->set('fraud.auto_ip_block_duration_minutes', (int) $data['duration_minutes'], 'fraud', 'integer');

            app(\App\Services\ActivityLogService::class)->recordForUser(
                user: $request->user(),
                action: 'fraud.automation_settings_updated',
                module: 'fraud_management',
                description: 'Automatic fraud protection settings were updated.',
                oldValues: $old,
                newValues: $data,
            );
        });

        return response()->json([
            'message' => 'Automatic fraud protection settings saved.',
            'data' => [
                'enabled' => (bool) $settings->get('fraud.auto_ip_block_enabled', true),
                'threshold' => (int) $settings->get('fraud.auto_ip_block_threshold', 3),
                'window_minutes' => (int) $settings->get('fraud.ip_velocity_window_minutes', 10),
                'duration_minutes' => (int) $settings->get('fraud.auto_ip_block_duration_minutes', 60),
            ],
        ]);
    }

    private function authorizeAccess(Request $request): void { abort_unless($request->user()?->can('system.orders.risk.manage'), 403); }

    private function expireDue(): void
    {
        OrderIpRestriction::query()->where('status', 'active')->whereNotNull('expires_at')->where('expires_at', '<=', now())->update(['status' => 'expired']);
    }
}
