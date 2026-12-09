<?php

namespace App\Http\Controllers\Api\V1\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductVariant;
use App\Services\PricingEngine;
use App\Services\StorefrontInventoryAvailability;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Public, read-only catalogue contract for the Nuxt storefront. */
class CatalogController extends Controller
{
    public function __construct(
        private readonly StorefrontInventoryAvailability $inventoryAvailability,
    ) {}

    public function categories(Request $request): JsonResponse
    {
        $categories = ProductCategory::query()
            ->whereNull('parent_id')->where('status', 'active')->where('visibility', 'visible')
            ->with(['children' => fn ($query) => $query->where('status', 'active')->where('visibility', 'visible')->orderBy('sort_order')->orderBy('name')])
            ->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'slug', 'image_path'])
            ->map(fn (ProductCategory $category) => [
                'id' => $category->id, 'name' => $category->name, 'slug' => $category->slug,
                'image_url' => $category->image_path ? Storage::disk('public')->url($category->image_path) : null,
                'children' => $category->children->map(fn (ProductCategory $child) => [
                    'id' => $child->id, 'name' => $child->name, 'slug' => $child->slug,
                    'image_url' => $child->image_path ? Storage::disk('public')->url($child->image_path) : null,
                    'children' => [],
                ])->values(),
            ])->values();

        return response()->json(['data' => $categories]);
    }

    public function products(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:160'],
            'brand' => ['nullable', 'string', 'max:160'],
            'min_price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'max_price' => ['nullable', 'numeric', 'min:0', 'max:999999999', 'gte:min_price'],
            'in_stock' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'string', 'in:relevance,newest,price_asc,price_desc,name_asc,name_desc'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:48'],
        ]);

        $query = $this->publicProductsQuery()
            ->when(filled($validated['q'] ?? null), function (Builder $query) use ($validated): void {
                $term = trim((string) $validated['q']);
                $query->where(function (Builder $search) use ($term): void {
                    $search->where('products.name', 'ilike', '%'.$term.'%')
                        ->orWhere('products.short_description', 'ilike', '%'.$term.'%')
                        ->orWhere('products.description', 'ilike', '%'.$term.'%')
                        ->orWhere('products.sku', 'ilike', '%'.$term.'%')
                        ->orWhere('products.model_number', 'ilike', '%'.$term.'%')
                        ->orWhere('products.barcode', 'ilike', '%'.$term.'%')
                        ->orWhereHas('brand', fn (Builder $brand) => $brand->where('name', 'ilike', '%'.$term.'%'))
                        ->orWhereHas('activeVariants', fn (Builder $variant) => $variant->where('sku', 'ilike', '%'.$term.'%')->orWhere('barcode', 'ilike', '%'.$term.'%'));
                });
            })
            ->when(filled($validated['category'] ?? null), fn (Builder $query) => $query->whereHas('category', fn (Builder $category) => $category->where('slug', $validated['category'])))
            ->when(filled($validated['brand'] ?? null), fn (Builder $query) => $query->whereHas('brand', fn (Builder $brand) => $brand->where('slug', $validated['brand'])))
            ->when(array_key_exists('min_price', $validated), function (Builder $query) use ($validated): void {
                $query->whereHas('activeVariants', fn (Builder $variant) => $variant->whereRaw($this->effectivePriceSql().' >= ?', $this->effectivePriceBindings((string) $validated['min_price'])));
            })
            ->when(array_key_exists('max_price', $validated), function (Builder $query) use ($validated): void {
                $query->whereHas('activeVariants', fn (Builder $variant) => $variant->whereRaw($this->effectivePriceSql().' <= ?', $this->effectivePriceBindings((string) $validated['max_price'])));
            })
            ->when(in_array($validated['in_stock'] ?? false, [true, 1, '1', 'true', 'on', 'yes'], true), fn (Builder $query) => $query->where($this->stockExistsForProduct()));

        $sort = $validated['sort'] ?? 'relevance';
        if (in_array($sort, ['price_asc', 'price_desc'], true)) {
            $price = ProductVariant::query()
                ->selectRaw('MIN('.$this->effectivePriceSql().')', $this->effectivePriceBindings())
                ->whereColumn('product_variants.product_id', 'products.id')
                ->where('product_variants.status', 'active');
            $query->orderBy($price, $sort === 'price_asc' ? 'asc' : 'desc');
        } elseif ($sort === 'newest') {
            $query->orderByDesc('products.created_at');
        } elseif ($sort === 'name_asc') {
            $query->orderBy('products.name');
        } elseif ($sort === 'name_desc') {
            $query->orderByDesc('products.name');
        } else {
            $query->orderBy('products.sort_order')->orderBy('products.name');
        }

        $products = $query->paginate((int) ($validated['per_page'] ?? 12))->withQueryString();
        $availability = $this->inventoryAvailability->forVariants(
            $products->getCollection()->flatMap(fn (Product $product) => $product->activeVariants)->values(),
        );
        $products->through(fn (Product $product) => $this->present($product, $availability));

        return response()->json($products);
    }

    public function product(Request $request, string $slug): JsonResponse
    {
        $product = $this->publicProductsQuery()
            ->with(['media' => fn ($query) => $query->where('collection', 'images')->orderBy('sort_order')->orderBy('id')])
            ->where('slug', $slug)
            ->firstOrFail();

        $availability = $this->inventoryAvailability->forVariants($product->activeVariants);
        $data = $this->present($product, $availability);
        $data['description'] = $product->description;
        $data['images'] = $product->media->filter(fn ($media) => $media->isImage())->map(fn ($media) => [
            'url' => preg_match('/^https?:\\/\\//i', $media->path) === 1 ? $media->path : Storage::disk($media->disk ?: 'public')->url($media->path),
            'alt' => $media->alt_text ?: $product->name,
        ])->values();
        $data['variants'] = $product->activeVariants->map(function ($variant) use ($availability, $product): array {
            $price = app(PricingEngine::class)->flashSalePriceForVariant($variant->id);
            return [
                'id' => $variant->id,
                'name' => $variant->name ?: 'Standard',
                'sku' => $variant->sku ?: $product->sku,
                'price' => $price ?? $variant->effectiveSellingPrice(),
                'regular_price' => $variant->effectiveSellingPrice(),
                'has_flash_sale' => $price !== null,
                'has_wholesale_pricing' => $variant->wholesale_price !== null,
                'is_default' => $variant->is_default,
                'in_stock' => $availability[$variant->id]['in_stock'] ?? null,
                'stock_status' => $availability[$variant->id]['stock_status'] ?? 'untracked',
                'attributes' => $variant->attributeValues->map(fn ($mapping) => [
                    'name' => $mapping->attribute?->name,
                    'value' => $mapping->attributeValue?->name ?: $mapping->attributeValue?->value,
                    'color_code' => $mapping->attributeValue?->color_code,
                ])->filter(fn ($attribute) => filled($attribute['name']) && filled($attribute['value']))->values(),
            ];
        })->values();

        return response()->json(['data' => $data]);
    }

    private function publicProductsQuery(): Builder
    {
        return Product::query()->where('products.status', 'active')->where('products.visibility', 'visible')
            ->whereHas('category', fn (Builder $query) => $query->where('status', 'active')->where('visibility', 'visible'))
            ->whereHas('unit', fn (Builder $query) => $query->where('status', 'active'))
            ->whereHas('activeVariants')
            ->with([
                'category:id,name,slug',
                'brand:id,name,slug',
                'unit:id,name,short_name,slug',
                'primaryMedia',
                'activeVariants' => fn ($query) => $query
                    ->select(['id', 'product_id', 'name', 'sku', 'barcode', 'selling_price', 'wholesale_price', 'promotional_price', 'promotion_starts_at', 'promotion_ends_at', 'is_default', 'sort_order'])
                    ->with([
                        'attributeValues' => fn ($attributes) => $attributes
                            ->whereHas('attribute', fn ($query) => $query->where('status', 'active'))
                            ->whereHas('attributeValue', fn ($query) => $query->where('status', 'active'))
                            ->with([
                                'attribute:id,name,type',
                                'attributeValue:id,name,value,color_code',
                            ]),
                    ])
                    ->orderByDesc('is_default')
                    ->orderBy('sort_order'),
            ]);
    }

    private function present(Product $product, array $availability = []): array
    {
        $availableVariant = $product->activeVariants->first(
            fn (ProductVariant $item) => ($availability[$item->id]['in_stock'] ?? null) === true,
        );
        $variant = $availableVariant
            ?? $product->activeVariants->firstWhere('is_default', true)
            ?? $product->activeVariants->first();
        $media = $product->primaryMedia;
        $image = $media ? (preg_match('/^https?:\\/\\//i', $media->path) === 1 ? $media->path : Storage::disk($media->disk ?: 'public')->url($media->path)) : null;
        $variantAvailability = $product->activeVariants->map(fn (ProductVariant $item) => $availability[$item->id] ?? ['in_stock' => null, 'stock_status' => 'untracked']);
        $inStock = $variantAvailability->contains(fn (array $item) => $item['in_stock'] === true);
        $fullyTracked = $variantAvailability->isNotEmpty()
            && $variantAvailability->every(fn (array $item) => $item['stock_status'] !== 'untracked');

        return [
            'id' => $product->id, 'name' => $product->name, 'slug' => $product->slug,
            'short_description' => $product->short_description,
            'category' => $product->category?->name,
            'category_slug' => $product->category?->slug,
            'brand' => $product->brand?->name,
            'brand_slug' => $product->brand?->slug,
            'unit' => $product->unit?->short_name,
            'sku' => $product->sku,
            'model_number' => $product->model_number,
            'barcode' => $product->barcode,
            'product_type' => $product->product_type,
            'image_url' => $image,
            'price' => $variant ? (app(PricingEngine::class)->flashSalePriceForVariant($variant->id) ?? $variant->effectiveSellingPrice()) : null,
            'regular_price' => $variant?->effectiveSellingPrice(),
            'has_flash_sale' => $variant ? app(PricingEngine::class)->flashSalePriceForVariant($variant->id) !== null : false,
            'has_wholesale_pricing' => $product->activeVariants->contains(fn ($item) => $item->wholesale_price !== null),
            'variant_count' => $product->activeVariants->count(),
            'default_variant_id' => $variant?->id,
            'in_stock' => $inStock ? true : ($fullyTracked ? false : null),
            'stock_status' => $inStock ? 'in_stock' : ($fullyTracked ? 'out_of_stock' : 'untracked'),
        ];
    }

    private function stockExistsForProduct(): \Closure
    {
        return function (Builder $query): void {
            $query->where(function (Builder $stockQuery): void {
                $stockQuery->whereHas('activeVariants', function (Builder $variantQuery): void {
                    $variantQuery->whereExists(function ($stock): void {
                        $stock->select(DB::raw('1'))
                            ->from('inventory_stocks')
                            ->join('locations', 'locations.id', '=', 'inventory_stocks.location_id')
                            ->whereColumn('inventory_stocks.product_variant_id', 'product_variants.id')
                            ->where('locations.is_active', true)
                            ->whereRaw('inventory_stocks.quantity > inventory_stocks.reserved_quantity');
                    });
                })->orWhereExists(function ($stock): void {
                    $stock->select(DB::raw('1'))
                        ->from('inventory_stocks')
                        ->join('locations', 'locations.id', '=', 'inventory_stocks.location_id')
                        ->whereColumn('inventory_stocks.product_id', 'products.id')
                        ->where('locations.is_active', true)
                        ->whereRaw('inventory_stocks.quantity > inventory_stocks.reserved_quantity');
                });
            });
        };
    }

    private function effectivePriceSql(): string
    {
        return '(CASE WHEN promotional_price IS NOT NULL AND promotional_price < selling_price AND (promotion_starts_at IS NULL OR promotion_starts_at <= ?) AND (promotion_ends_at IS NULL OR promotion_ends_at >= ?) THEN promotional_price ELSE selling_price END)';
    }

    /** @return array<int, string> */
    private function effectivePriceBindings(?string $trailing = null): array
    {
        $bindings = [now()->toDateTimeString(), now()->toDateTimeString()];
        if ($trailing !== null) {
            $bindings[] = $trailing;
        }

        return $bindings;
    }
}
