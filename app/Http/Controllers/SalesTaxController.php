<?php

namespace App\Http\Controllers;

use App\Models\FinancialAccount;
use App\Models\ProductCategory;
use App\Models\SalesOrder;
use App\Models\SalesOrderTaxLine;
use App\Models\SalesTaxRate;
use App\Services\LocationInventoryAccessService;
use App\Services\SalesTaxCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SalesTaxController extends Controller
{
    public function __construct(private readonly LocationInventoryAccessService $locationAccess) {}

    public function overview(Request $request): JsonResponse
    {
        $today = now()->toDateString();
        $monthStart = now()->startOfMonth()->toDateString();
        $activeRates = SalesTaxRate::query()->where('is_active', true)
            ->whereDate('effective_from', '<=', $today)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $today))
            ->count();
        $defaultRate = SalesTaxRate::query()->with('category:id,name')
            ->where('is_default', true)->whereNull('product_category_id')->where('is_active', true)
            ->whereDate('effective_from', '<=', $today)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $today))
            ->first();

        $orders = SalesOrder::query()->where('tax_total', '>', 0)
            ->whereDate('created_at', '>=', $monthStart)
            ->whereDate('created_at', '<=', $today);
        $this->locationAccess->scopeViewable($orders, $request->user(), 'location_id');

        $taxCollected = (string) (clone $orders)->sum('tax_total');
        $taxedOrders = (clone $orders)->count();
        $taxLineBase = SalesOrderTaxLine::query()->whereHas('order', function ($query) use ($monthStart, $today, $request): void {
            $query->whereDate('created_at', '>=', $monthStart)->whereDate('created_at', '<=', $today);
            $this->locationAccess->scopeViewable($query, $request->user(), 'location_id');
        });
        $legacyOrders = SalesOrder::query()->where('tax_total', '>', 0)
            ->whereDoesntHave('taxLines')
            ->whereDate('created_at', '>=', $monthStart)
            ->whereDate('created_at', '<=', $today);
        $this->locationAccess->scopeViewable($legacyOrders, $request->user(), 'location_id');
        $taxableSales = bcadd((string) $taxLineBase->sum('taxable_amount'),
            (string) (clone $legacyOrders)->selectRaw('COALESCE(SUM(subtotal - discount_total), 0) as total')->value('total'),
            2,
        );

        $recentQuery = SalesOrder::query()->with(['location:id,name', 'customer:id,name'])
            ->where('tax_total', '>', 0);
        $this->locationAccess->scopeViewable($recentQuery, $request->user(), 'location_id');
        $recent = $recentQuery->latest()->limit(6)->get([
            'id', 'order_number', 'customer_id', 'location_id', 'subtotal',
            'discount_total', 'tax_total', 'grand_total', 'created_at',
        ]);

        return response()->json(['data' => [
            'active_rates' => $activeRates,
            'default_rate' => $defaultRate,
            'tax_collected_month' => $taxCollected,
            'taxable_sales_month' => $taxableSales,
            'taxed_orders_month' => $taxedOrders,
            'recent_orders' => $recent,
            'payable_account' => FinancialAccount::query()->where('code', '2200')->first(['id', 'code', 'name']),
        ]]);
    }

    public function rates(): JsonResponse
    {
        return response()->json(['data' => [
            'rates' => SalesTaxRate::query()->with(['category:id,name', 'financialAccount:id,code,name'])
                ->orderByDesc('is_default')->orderBy('name')->get(),
            'categories' => ProductCategory::query()->where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'payable_account' => FinancialAccount::query()->where('code', '2200')->first(['id', 'code', 'name']),
        ]]);
    }

    public function storeRate(Request $request): JsonResponse
    {
        $account = FinancialAccount::query()->where('code', '2200')->firstOrFail();

        $rate = DB::transaction(function () use ($request, $account): SalesTaxRate {
            FinancialAccount::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();
            $data = $this->validatedRate($request);
            if (! empty($data['is_default'])) {
                SalesTaxRate::query()->whereNull('product_category_id')->update(['is_default' => false, 'updated_by' => $request->user()->id]);
            }
            return SalesTaxRate::query()->create($data + [
                'financial_account_id' => $account->id,
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);
        });

        return response()->json(['message' => 'Sales tax rate created.', 'data' => $rate->load('category:id,name')], 201);
    }

    public function updateRate(Request $request, SalesTaxRate $salesTaxRate): JsonResponse
    {
        DB::transaction(function () use ($request, $salesTaxRate): void {
            $account = FinancialAccount::query()->where('code', '2200')->lockForUpdate()->firstOrFail();
            $data = $this->validatedRate($request, $salesTaxRate);
            if (! empty($data['is_default'])) {
                SalesTaxRate::query()->where('id', '!=', $salesTaxRate->id)->whereNull('product_category_id')->update(['is_default' => false, 'updated_by' => $request->user()->id]);
            }
            $salesTaxRate->update($data + [
                'financial_account_id' => $account->id,
                'updated_by' => $request->user()->id,
            ]);
        });

        return response()->json(['message' => 'Sales tax rate updated.', 'data' => $salesTaxRate->fresh(['category:id,name'])]);
    }

    public function archiveRate(Request $request, SalesTaxRate $salesTaxRate): JsonResponse
    {
        $salesTaxRate->update(['is_active' => false, 'is_default' => false, 'updated_by' => $request->user()->id]);

        return response()->json(['message' => 'Sales tax rate archived.']);
    }


    public function destroyRate(Request $request, SalesTaxRate $salesTaxRate): JsonResponse
    {
        DB::transaction(function () use ($salesTaxRate): void {
            // The tax line FK uses nullOnDelete; immutable snapshot columns remain intact.
            $salesTaxRate->delete();
        });

        return response()->json(['message' => 'Sales tax rate deleted. Historical order tax snapshots were preserved.']);
    }

    public function calculate(Request $request, SalesTaxCalculator $calculator): JsonResponse
    {
        $data = $request->validate([
            'rate_id' => ['required', 'integer', 'exists:sales_tax_rates,id'],
            'amount' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'discount' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
        ]);
        if ((float) ($data['discount'] ?? 0) > (float) $data['amount']) {
            return response()->json(['message' => 'Discount cannot exceed the amount.'], 422);
        }

        $rate = SalesTaxRate::query()->where('is_active', true)
            ->whereDate('effective_from', '<=', now()->toDateString())
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', now()->toDateString()))
            ->findOrFail($data['rate_id']);
        $result = $calculator->calculateAmount(
            number_format((float) $data['amount'], 2, '.', ''),
            number_format((float) ($data['discount'] ?? 0), 2, '.', ''),
            $rate,
        );

        return response()->json(['data' => $result + ['rate' => $rate->only(['id', 'code', 'name', 'rate_percent', 'tax_behavior'])]]);
    }

    public function reports(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = SalesOrder::query()->with(['location:id,name', 'customer:id,name'])
            ->where('tax_total', '>', 0)
            ->when($request->filled('from'), fn ($q) => $q->whereDate('created_at', '>=', $data['from']))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('created_at', '<=', $data['to']));
        if ($request->filled('location_id')) {
            $this->locationAccess->assertView($request->user(), (int) $data['location_id']);
            $query->where('location_id', (int) $data['location_id']);
        } else {
            $this->locationAccess->scopeViewable($query, $request->user(), 'location_id');
        }

        $summaryQuery = clone $query;
        $taxLineSummary = SalesOrderTaxLine::query()->whereHas('order', function ($q) use ($data, $request): void {
            $q->when($request->filled('from'), fn ($x) => $x->whereDate('created_at', '>=', $data['from']))
                ->when($request->filled('to'), fn ($x) => $x->whereDate('created_at', '<=', $data['to']));
            if ($request->filled('location_id')) {
                $q->where('location_id', (int) $data['location_id']);
            } else {
                $this->locationAccess->scopeViewable($q, $request->user(), 'location_id');
            }
        });
        $legacySummaryQuery = (clone $summaryQuery)->whereDoesntHave('taxLines');
        $legacyTaxableSales = (string) (clone $legacySummaryQuery)
            ->selectRaw('COALESCE(SUM(subtotal - discount_total), 0) as total')->value('total');
        $summary = [
            'orders' => (clone $summaryQuery)->count(),
            'taxable_sales' => bcadd((string) $taxLineSummary->sum('taxable_amount'), $legacyTaxableSales, 2),
            'tax_collected' => (string) (clone $summaryQuery)->sum('tax_total'),
        ];

        $orders = $query->latest()->paginate((int) ($data['per_page'] ?? 15))->withQueryString();
        $breakdownQuery = SalesOrderTaxLine::query()
            ->select('rate_code', 'rate_name', 'rate_percent', 'tax_behavior')
            ->selectRaw('COUNT(DISTINCT sales_order_id) as order_count')
            ->selectRaw('COALESCE(SUM(taxable_amount), 0) as taxable_amount')
            ->selectRaw('COALESCE(SUM(tax_amount), 0) as tax_amount')
            ->whereHas('order', function ($q) use ($data, $request): void {
                $q->when($request->filled('from'), fn ($x) => $x->whereDate('created_at', '>=', $data['from']))
                    ->when($request->filled('to'), fn ($x) => $x->whereDate('created_at', '<=', $data['to']));
                if ($request->filled('location_id')) {
                    $q->where('location_id', (int) $data['location_id']);
                } else {
                    $this->locationAccess->scopeViewable($q, $request->user(), 'location_id');
                }
            })
            ->groupBy('rate_code', 'rate_name', 'rate_percent', 'tax_behavior')
            ->orderBy('rate_name')->get();

        $legacyCount = (clone $legacySummaryQuery)->count();
        if ($legacyCount > 0) {
            $breakdownQuery->push([
                'rate_code' => 'LEGACY_QUOTE',
                'rate_name' => 'Accepted quotation / legacy tax',
                'rate_percent' => '—',
                'tax_behavior' => 'quoted',
                'order_count' => $legacyCount,
                'taxable_amount' => $legacyTaxableSales,
                'tax_amount' => (string) (clone $legacySummaryQuery)->sum('tax_total'),
            ]);
        }

        return response()->json([
            'data' => $orders->items(),
            'meta' => ['current_page' => $orders->currentPage(), 'last_page' => $orders->lastPage(), 'per_page' => $orders->perPage(), 'total' => $orders->total()],
            'summary' => $summary,
            'breakdown' => $breakdownQuery,
        ]);
    }

    /** @return array<string, mixed> */
    private function validatedRate(Request $request, ?SalesTaxRate $rate = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('sales_tax_rates', 'code')->ignore($rate?->id)],
            'name' => ['required', 'string', 'max:140'],
            'rate_percent' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,4'],
            'tax_behavior' => ['required', Rule::in(['exclusive', 'inclusive'])],
            'product_category_id' => ['nullable', 'integer', 'exists:product_categories,id'],
            'is_default' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);
        $data['is_default'] = (bool) ($data['is_default'] ?? false);
        $data['is_active'] = (bool) ($data['is_active'] ?? true);
        if (! empty($data['product_category_id']) && $data['is_default']) {
            throw ValidationException::withMessages(['is_default' => 'A category-specific tax rate cannot be the global default.']);
        }

        if ($data['is_active'] && ! empty($data['product_category_id'])) {
            $endDate = $data['effective_to'] ?: '9999-12-31';
            $overlap = SalesTaxRate::query()
                ->where('is_active', true)
                ->when($rate, fn ($q) => $q->where('id', '!=', $rate->id))
                ->where('product_category_id', $data['product_category_id'] ?? null)
                ->whereDate('effective_from', '<=', $endDate)
                ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $data['effective_from']))
                ->exists();

            if ($overlap) {
                throw ValidationException::withMessages([
                    'effective_from' => 'An active tax rule already covers part of this effective period for the selected category or default scope.',
                ]);
            }
        }

        return $data;
    }
}
