<?php

namespace App\Console\Commands;

use App\Models\SalesOrderShipment;
use App\Services\Couriers\SteadfastTrackingService;
use App\Services\OrderSmsService;
use Illuminate\Console\Command;
use Throwable;

class SyncSteadfastShipments extends Command
{
    protected $signature = 'couriers:sync-steadfast {--limit=100 : Maximum shipments to check in one run}';
    protected $description = 'Refresh active Steadfast shipment statuses using the provider tracking API';

    public function handle(SteadfastTrackingService $tracking, OrderSmsService $sms): int
    {
        $limit = max(1, min(500, (int) $this->option('limit')));
        $ids = SalesOrderShipment::query()
            ->where('provider', 'steadfast')
            ->whereIn('status', ['booked','in_transit','delivery_failed','partially_delivered'])
            ->where(function ($query): void {
                $query->whereNull('metadata->tracking_sync->checked_at')
                    ->orWhereRaw("(metadata->'tracking_sync'->>'checked_at')::timestamptz <= ?", [now()->subMinutes(10)->toIso8601String()]);
            })
            ->orderBy('id')->limit($limit)->pluck('id');

        $checked = 0;
        $changed = 0;
        $failed = 0;
        foreach ($ids as $id) {
            try {
                $result = $tracking->sync(SalesOrderShipment::query()->findOrFail($id));
                $checked++;
                if ($result['changed']) {
                    $changed++;
                    if ($result['shipment']->status === 'delivered' && $result['shipment']->order?->customer_phone) {
                        $sms->sendOrderEvent($result['shipment']->order, 'delivered');
                    }
                }
            } catch (Throwable $exception) {
                $failed++;
                report($exception);
            }
        }
        $this->info("Steadfast tracking checked: {$checked}; changed: {$changed}; failed: {$failed}.");
        return self::SUCCESS;
    }
}
