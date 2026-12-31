<?php

namespace App\Http\Middleware;

use App\Models\OrderIpRestriction;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BlockRestrictedOrderIp
{
    public function handle(Request $request, Closure $next): Response
    {
        $ip = $request->ip();
        if ($ip && OrderIpRestriction::query()->where('ip_address', $ip)->where('status', 'active')
            ->where('starts_at', '<=', now())->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->exists()) {
            $restriction = OrderIpRestriction::query()->where('ip_address', $ip)->where('status', 'active')
                ->where('starts_at', '<=', now())
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->latest('id')->first();

            return response()->json([
                'message' => 'Checkout is temporarily restricted from this network due to unusual order activity. Please contact customer support if you believe this is an error.',
                'code' => 'ORDER_NETWORK_RESTRICTED',
                'retry_after' => $restriction?->expires_at?->toIso8601String(),
            ], 403);
        }
        return $next($request);
    }
}
