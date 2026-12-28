<?php

namespace App\Services;

use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SalesOrderTaxLine;
use App\Models\SalesTaxRate;
use Illuminate\Support\Collection;

class SalesTaxCalculator
{
    /**
     * Calculate taxes against discounted line values and persist immutable rate snapshots.
     *
     * @param Collection<int, SalesOrderItem> $items
     * @return array{tax_total:string,tax_exclusive_total:string,tax_inclusive_total:string,lines:array<int,array<string,mixed>>}
     */
    public function calculateOrder(SalesOrder $order, Collection $items, string $orderDiscount, string $date): array
    {
        $rates = SalesTaxRate::query()
            ->with('category:id,name')
            ->where('is_active', true)
            ->whereDate('effective_from', '<=', $date)
            ->where(fn ($query) => $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date))
            ->orderByDesc('product_category_id')
            ->orderByDesc('id')
            ->get();

        $byCategory = $rates->filter(fn (SalesTaxRate $rate) => $rate->product_category_id !== null)
            ->keyBy('product_category_id');
        $default = $rates->first(fn (SalesTaxRate $rate) => $rate->is_default && $rate->product_category_id === null);

        $lineValues = [];
        $netSubtotal = '0.00';
        foreach ($items as $item) {
            $gross = bcmul((string) $item->quantity, (string) $item->unit_price, 2);
            $lineDiscount = number_format((float) (($item->pricing_snapshot ?? [])['line_discount'] ?? 0), 2, '.', '');
            $net = bcsub($gross, $lineDiscount, 2);
            $netSubtotal = bcadd($netSubtotal, $net, 2);
            $lineValues[] = ['item' => $item, 'net' => $net, 'discount' => $lineDiscount];
        }

        $orderDiscount = min((float) $orderDiscount, (float) $netSubtotal);
        $remainingDiscount = number_format($orderDiscount, 2, '.', '');
        $remainingNetSubtotal = $netSubtotal;
        $taxTotal = '0.00';
        $exclusiveTotal = '0.00';
        $inclusiveTotal = '0.00';
        $lines = [];
        $lastIndex = count($lineValues) - 1;

        foreach ($lineValues as $index => $line) {
            /** @var SalesOrderItem $item */
            $item = $line['item'];
            $allocatedAmount = $index === $lastIndex
                ? min((float) $line['net'], (float) $remainingDiscount)
                : min(
                    (float) $line['net'],
                    (float) $remainingDiscount,
                    $remainingNetSubtotal === '0.00'
                        ? 0
                        : round((float) $remainingDiscount * (float) $line['net'] / (float) $remainingNetSubtotal, 2),
                );
            $allocated = number_format($allocatedAmount, 2, '.', '');
            $remainingDiscount = bcsub($remainingDiscount, $allocated, 2);
            $remainingNetSubtotal = bcsub($remainingNetSubtotal, (string) $line['net'], 2);
            $taxable = bcsub($line['net'], $allocated, 2);

            $categoryId = $item->variant?->product?->category_id;
            /** @var SalesTaxRate|null $rate */
            $rate = ($categoryId ? $byCategory->get($categoryId) : null) ?? $default;
            if (! $rate || bccomp($taxable, '0.00', 2) <= 0) {
                continue;
            }

            $percent = (string) $rate->rate_percent;
            $tax = number_format(
                $rate->tax_behavior === 'inclusive'
                    ? round((float) $taxable * (float) $percent / (100 + (float) $percent), 2)
                    : round((float) $taxable * (float) $percent / 100, 2),
                2,
                '.',
                '',
            );
            $taxTotal = bcadd($taxTotal, $tax, 2);
            if ($rate->tax_behavior === 'inclusive') {
                $inclusiveTotal = bcadd($inclusiveTotal, $tax, 2);
            } else {
                $exclusiveTotal = bcadd($exclusiveTotal, $tax, 2);
            }

            $snapshot = $item->pricing_snapshot ?? [];
            $snapshot['tax'] = [
                'rate_id' => $rate->id,
                'rate_code' => $rate->code,
                'rate_name' => $rate->name,
                'rate_percent' => (string) $rate->rate_percent,
                'tax_behavior' => $rate->tax_behavior,
                'taxable_amount' => $taxable,
                'tax_amount' => $tax,
                'category_id' => $categoryId,
                'category_name' => $rate->category?->name,
                'calculated_at' => now()->toIso8601String(),
            ];
            $item->pricing_snapshot = $snapshot;
            $item->save();

            SalesOrderTaxLine::query()->create([
                'sales_order_id' => $order->id,
                'sales_order_item_id' => $item->id,
                'sales_tax_rate_id' => $rate->id,
                'rate_code' => $rate->code,
                'rate_name' => $rate->name,
                'rate_percent' => $rate->rate_percent,
                'tax_behavior' => $rate->tax_behavior,
                'taxable_amount' => $taxable,
                'tax_amount' => $tax,
                'product_name' => $item->product_name,
                'category_name' => $rate->category?->name,
            ]);

            $lines[] = [
                'rate_id' => $rate->id,
                'rate_code' => $rate->code,
                'rate_name' => $rate->name,
                'rate_percent' => (string) $rate->rate_percent,
                'tax_behavior' => $rate->tax_behavior,
                'taxable_amount' => $taxable,
                'tax_amount' => $tax,
                'product_name' => $item->product_name,
            ];
        }

        return [
            'tax_total' => $taxTotal,
            'tax_exclusive_total' => $exclusiveTotal,
            'tax_inclusive_total' => $inclusiveTotal,
            'lines' => $lines,
        ];
    }

    /**
     * Preview tax for a storefront cart without persisting order or tax-line records.
     *
     * @param array<int, array{category_id:int|null, amount:string, product_name?:string}> $lines
     * @return array{tax_total:string,tax_exclusive_total:string,tax_inclusive_total:string,grand_total:string,lines:array<int,array<string,mixed>>}
     */
    public function previewCart(array $lines, string $date): array
    {
        $rates = SalesTaxRate::query()
            ->with('category:id,name')
            ->where('is_active', true)
            ->whereDate('effective_from', '<=', $date)
            ->where(fn ($query) => $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date))
            ->orderByDesc('product_category_id')
            ->orderByDesc('id')
            ->get();
        $byCategory = $rates->filter(fn (SalesTaxRate $rate) => $rate->product_category_id !== null)->keyBy('product_category_id');
        $default = $rates->first(fn (SalesTaxRate $rate) => $rate->is_default && $rate->product_category_id === null);

        $subtotal = '0.00';
        $taxTotal = '0.00';
        $exclusiveTotal = '0.00';
        $inclusiveTotal = '0.00';
        $taxLines = [];
        foreach ($lines as $line) {
            $amount = number_format((float) $line['amount'], 2, '.', '');
            $subtotal = bcadd($subtotal, $amount, 2);
            /** @var SalesTaxRate|null $rate */
            $rate = (! empty($line['category_id']) ? $byCategory->get($line['category_id']) : null) ?? $default;
            if (! $rate || bccomp($amount, '0.00', 2) <= 0) {
                continue;
            }
            $tax = number_format(
                $rate->tax_behavior === 'inclusive'
                    ? round((float) $amount * (float) $rate->rate_percent / (100 + (float) $rate->rate_percent), 2)
                    : round((float) $amount * (float) $rate->rate_percent / 100, 2),
                2,
                '.',
                '',
            );
            $taxTotal = bcadd($taxTotal, $tax, 2);
            if ($rate->tax_behavior === 'inclusive') {
                $inclusiveTotal = bcadd($inclusiveTotal, $tax, 2);
            } else {
                $exclusiveTotal = bcadd($exclusiveTotal, $tax, 2);
            }
            $taxLines[] = [
                'rate_code' => $rate->code,
                'rate_name' => $rate->name,
                'rate_percent' => (string) $rate->rate_percent,
                'tax_behavior' => $rate->tax_behavior,
                'taxable_amount' => $amount,
                'tax_amount' => $tax,
                'product_name' => $line['product_name'] ?? null,
            ];
        }

        return [
            'tax_total' => $taxTotal,
            'tax_exclusive_total' => $exclusiveTotal,
            'tax_inclusive_total' => $inclusiveTotal,
            'grand_total' => bcadd($subtotal, $exclusiveTotal, 2),
            'lines' => $taxLines,
        ];
    }

    /** @return array{taxable_amount:string,tax_amount:string,total:string,behavior:string,rate_percent:string} */
    public function calculateAmount(string $amount, string $discount, SalesTaxRate $rate): array
    {
        $taxable = number_format(max(0, (float) $amount - (float) $discount), 2, '.', '');
        $tax = $rate->tax_behavior === 'inclusive'
            ? number_format(round((float) $taxable * (float) $rate->rate_percent / (100 + (float) $rate->rate_percent), 2), 2, '.', '')
            : number_format(round((float) $taxable * (float) $rate->rate_percent / 100, 2), 2, '.', '');
        $total = $rate->tax_behavior === 'exclusive'
            ? bcadd($taxable, $tax, 2)
            : $taxable;

        return [
            'taxable_amount' => $taxable,
            'tax_amount' => $tax,
            'total' => $total,
            'behavior' => $rate->tax_behavior,
            'rate_percent' => (string) $rate->rate_percent,
        ];
    }
}
