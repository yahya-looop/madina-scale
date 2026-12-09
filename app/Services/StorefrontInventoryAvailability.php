<?php

namespace App\Services;

use App\Models\ProductVariant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Read-only public availability projection.
 *
 * Inventory remains authoritative in the inventory ledger. This service only
 * reports whether sellable stock exists across active locations; it never
 * mutates stock or creates reservations.
 */
class StorefrontInventoryAvailability
{
    /**
     * @param Collection<int, ProductVariant> $variants
     * @return array<int, array{tracked: bool, in_stock: ?bool, stock_status: string}>
     */
    public function forVariants(Collection $variants): array
    {
        $variantIds = $variants->pluck('id')->map(fn ($id): int => (int) $id)->filter()->unique()->values();
        $productIds = $variants->pluck('product_id')->map(fn ($id): int => (int) $id)->filter()->unique()->values();

        $variantStocks = $variantIds->isEmpty()
            ? collect()
            : DB::table('inventory_stocks')
                ->join('locations', 'locations.id', '=', 'inventory_stocks.location_id')
                ->where('locations.is_active', true)
                ->whereIn('inventory_stocks.product_variant_id', $variantIds)
                ->whereNotNull('inventory_stocks.product_variant_id')
                ->groupBy('inventory_stocks.product_variant_id')
                ->selectRaw('inventory_stocks.product_variant_id, SUM(inventory_stocks.quantity - inventory_stocks.reserved_quantity) AS available_quantity, COUNT(*) AS stock_rows')
                ->get()
                ->keyBy('product_variant_id');

        $productStocks = $productIds->isEmpty()
            ? collect()
            : DB::table('inventory_stocks')
                ->join('locations', 'locations.id', '=', 'inventory_stocks.location_id')
                ->where('locations.is_active', true)
                ->whereIn('inventory_stocks.product_id', $productIds)
                ->whereNotNull('inventory_stocks.product_id')
                ->groupBy('inventory_stocks.product_id')
                ->selectRaw('inventory_stocks.product_id, SUM(inventory_stocks.quantity - inventory_stocks.reserved_quantity) AS available_quantity, COUNT(*) AS stock_rows')
                ->get()
                ->keyBy('product_id');

        $availability = [];
        foreach ($variants as $variant) {
            $stock = $variantStocks->get($variant->id);
            if ($stock === null) {
                $stock = $productStocks->get($variant->product_id);
            }

            if ($stock === null) {
                $availability[$variant->id] = [
                    'tracked' => false,
                    'in_stock' => null,
                    'stock_status' => 'untracked',
                ];

                continue;
            }

            $available = bccomp((string) $stock->available_quantity, '0', 4) > 0;
            $availability[$variant->id] = [
                'tracked' => true,
                'in_stock' => $available,
                'stock_status' => $available ? 'in_stock' : 'out_of_stock',
            ];
        }

        return $availability;
    }

    /**
     * Reject cart quantities that exceed currently available stock.
     *
     * Untracked variants remain purchasable for installations that have not
     * activated inventory control for that product yet.
     */
    public function assertPurchasable(ProductVariant $variant, int $quantity): void
    {
        $availability = $this->forVariants(collect([$variant]))[$variant->id] ?? null;
        if (! ($availability['tracked'] ?? false)) {
            return;
        }

        if (! ($availability['in_stock'] ?? false)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'quantity' => 'This product is currently out of stock.',
            ]);
        }

        $availableQuantity = $this->availableQuantityForVariant($variant);
        if (bccomp($availableQuantity, (string) $quantity, 4) < 0) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'quantity' => 'The requested quantity is not available. Please reduce the quantity and try again.',
            ]);
        }
    }

    private function availableQuantityForVariant(ProductVariant $variant): string
    {
        $variantStock = DB::table('inventory_stocks')
            ->join('locations', 'locations.id', '=', 'inventory_stocks.location_id')
            ->where('locations.is_active', true)
            ->where('inventory_stocks.product_variant_id', $variant->id)
            ->selectRaw('COALESCE(SUM(inventory_stocks.quantity - inventory_stocks.reserved_quantity), 0) AS available_quantity')
            ->value('available_quantity');

        $hasVariantStock = DB::table('inventory_stocks')
            ->join('locations', 'locations.id', '=', 'inventory_stocks.location_id')
            ->where('locations.is_active', true)
            ->where('inventory_stocks.product_variant_id', $variant->id)
            ->exists();

        if ($hasVariantStock) {
            return (string) ($variantStock ?? '0');
        }

        return (string) (DB::table('inventory_stocks')
            ->join('locations', 'locations.id', '=', 'inventory_stocks.location_id')
            ->where('locations.is_active', true)
            ->where('inventory_stocks.product_id', $variant->product_id)
            ->selectRaw('COALESCE(SUM(inventory_stocks.quantity - inventory_stocks.reserved_quantity), 0) AS available_quantity')
            ->value('available_quantity') ?? '0');
    }
}
