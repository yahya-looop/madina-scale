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
            return response()->json(['message' => 'Checkout is temporarily unavailable from this network. If you believe this is an error, please contact customer support.', 'code' => 'ORDER_NETWORK_RESTRICTED'], 403);
        }
        return $next($request);
    }
}
