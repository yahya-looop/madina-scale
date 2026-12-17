<?php

namespace App\Console\Commands;

use App\Models\MarketingEventOutbox;
use App\Services\MarketingEventDeliveryService;
use App\Services\MarketingMeasurementService;
use Illuminate\Console\Command;

class DeliverMarketingEvents extends Command
{
    protected $signature = 'marketing:deliver-events {--limit=100 : Maximum events to process} {--retry-skipped : Requeue events skipped because provider credentials were not configured}';

    protected $description = 'Deliver consented ecommerce events to GA4 and Meta with retries and deduplication.';

    public function handle(MarketingEventDeliveryService $delivery, MarketingMeasurementService $measurement): int
    {
        if ($this->option('retry-skipped')) {
            MarketingEventOutbox::query()
                ->where('status', 'skipped')
                ->update(['status' => 'pending', 'next_attempt_at' => now(), 'updated_at' => now()]);
        }

        $backfilled = $measurement->backfillEligiblePurchases((int) $this->option('limit'));
        $summary = $delivery->processDue((int) $this->option('limit'));
        $summary = ['purchase_events_backfilled' => $backfilled, ...$summary];
        $this->table(['Metric', 'Count'], collect($summary)->map(fn ($value, $key) => [$key, $value])->values()->all());

        return self::SUCCESS;
    }
}
