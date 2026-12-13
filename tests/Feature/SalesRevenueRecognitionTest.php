<?php

namespace Tests\Feature;

use App\Models\JournalEntry;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\SalesOrderFulfillment;
use App\Models\SalesOrderFulfillmentItem;
use App\Models\SalesOrderItem;
use App\Models\SalesOrderShipment;
use App\Services\SalesRevenueRecognitionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SalesRevenueRecognitionTest extends TestCase
{
    use RefreshDatabase;

    public function test_delivered_cod_order_recognizes_revenue_once_and_moves_cod_to_courier_clearing(): void
    {
        $location = \inventoryTestLocation();
        $product = \inventoryTestProduct('variable');
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'name' => 'Revenue Test Variant',
            'sku' => 'REV-'.Str::upper(Str::random(8)),
            'selling_price' => 100,
            'cost_price' => 60,
            'status' => 'active',
            'is_default' => true,
        ]);
        $order = SalesOrder::query()->create([
            'order_number' => 'REV-'.Str::upper(Str::random(8)),
            'status' => 'fulfilled',
            'channel' => 'storefront',
            'location_id' => $location->id,
            'customer_name' => 'Revenue Test Customer',
            'customer_phone' => '01700000001',
            'currency' => 'BDT',
            'subtotal' => '100.00',
            'discount_total' => '0.00',
            'tax_total' => '10.00',
            'grand_total' => '110.00',
            'payment_method' => 'cash_on_delivery',
            'payment_status' => 'unpaid',
        ]);
        $item = SalesOrderItem::query()->create([
            'sales_order_id' => $order->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'product_name' => $product->name,
            'variant_name' => $variant->name,
            'sku' => $variant->sku,
            'quantity' => '1.0000',
            'unit_price' => '100.00',
            'line_total' => '100.00',
        ]);
        $fulfillment = SalesOrderFulfillment::query()->create([
            'fulfillment_number' => 'FUL-REV-'.Str::upper(Str::random(8)),
            'sales_order_id' => $order->id,
            'status' => 'completed',
            'fulfilled_at' => now(),
            'cogs_amount' => '60.00',
        ]);
        SalesOrderFulfillmentItem::query()->create([
            'sales_order_fulfillment_id' => $fulfillment->id,
            'sales_order_item_id' => $item->id,
            'quantity' => '1.0000',
        ]);
        $shipment = SalesOrderShipment::query()->create([
            'sales_order_id' => $order->id,
            'provider' => 'steadfast',
            'idempotency_key' => 'rev-'.Str::uuid(),
            'tracking_code' => 'REV-TRACK-'.Str::upper(Str::random(6)),
            'recipient_name' => $order->customer_name,
            'recipient_phone' => $order->customer_phone,
            'recipient_address' => 'Test address, Dhaka, Bangladesh',
            'status' => 'delivered',
            'cod_amount' => '110.00',
            'delivered_at' => now(),
        ]);

        $service = app(SalesRevenueRecognitionService::class);
        $recognition = $service->recognizeDeliveredShipment($shipment);
        $replayed = $service->recognizeDeliveredShipment($shipment);

        expect($recognition)->not->toBeNull()
            ->and($replayed?->id)->toBe($recognition?->id)
            ->and($recognition?->recognized_amount)->toBe('110.00')
            ->and($recognition?->revenue_amount)->toBe('100.00')
            ->and($recognition?->tax_amount)->toBe('10.00')
            ->and($recognition?->courier_cod_receivable)->toBe('110.00');

        $journal = JournalEntry::query()->with('lines.account')->findOrFail($recognition->journal_entry_id);
        expect($journal->status)->toBe('posted')
            ->and($journal->source)->toBe('sales_delivery_revenue')
            ->and(bcadd((string) $journal->lines->where('account.code', '1040')->sum('debit'), '0', 2))->toBe('110.00')
            ->and(bcadd((string) $journal->lines->where('account.code', '4000')->sum('credit'), '0', 2))->toBe('100.00')
            ->and(bcadd((string) $journal->lines->where('account.code', '2200')->sum('credit'), '0', 2))->toBe('10.00');

        $this->assertDatabaseCount('sales_order_revenue_recognitions', 1);
        $this->assertDatabaseCount('journal_entries', 1);
    }

    public function test_non_delivered_shipment_does_not_recognize_revenue(): void
    {
        $location = \inventoryTestLocation();
        $order = SalesOrder::query()->create([
            'order_number' => 'REV-PEND-'.Str::upper(Str::random(8)),
            'status' => 'fulfilled',
            'channel' => 'storefront',
            'location_id' => $location->id,
            'customer_name' => 'Pending Revenue Customer',
            'customer_phone' => '01700000002',
            'currency' => 'BDT',
            'subtotal' => '100.00',
            'discount_total' => '0.00',
            'tax_total' => '0.00',
            'grand_total' => '100.00',
        ]);
        $shipment = SalesOrderShipment::query()->create([
            'sales_order_id' => $order->id,
            'provider' => 'steadfast',
            'idempotency_key' => 'rev-pending-'.Str::uuid(),
            'tracking_code' => 'REV-PENDING-'.Str::upper(Str::random(6)),
            'recipient_name' => $order->customer_name,
            'recipient_phone' => $order->customer_phone,
            'recipient_address' => 'Test address, Dhaka, Bangladesh',
            'status' => 'in_transit',
            'cod_amount' => '100.00',
        ]);

        expect(app(SalesRevenueRecognitionService::class)->recognizeDeliveredShipment($shipment))->toBeNull();
        $this->assertDatabaseCount('sales_order_revenue_recognitions', 0);
        $this->assertDatabaseCount('journal_entries', 0);
    }
}
