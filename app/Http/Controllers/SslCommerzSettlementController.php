<?php

namespace App\Http\Controllers;

use App\Models\FinancialAccount;
use App\Models\SslCommerzSettlement;
use App\Services\LocationInventoryAccessService;
use App\Services\Payments\SslCommerzSettlementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SslCommerzSettlementController extends Controller
{
    public function __construct(
        private readonly LocationInventoryAccessService $locationAccess,
        private readonly SslCommerzSettlementService $settlements,
    ) {}

    public function options(Request $request): JsonResponse
    {
        $user = $request->user();
        $locations = $this->locationAccess->viewableLocations($user)
            ->filter(fn (array $location): bool => $location['access_level'] === 'manage')
            ->values();

        return response()->json([
            'data' => [
                'locations' => $locations,
                'bank_accounts' => FinancialAccount::query()
                    ->where('is_active', true)->where('is_cash_bank', true)
                    ->orderBy('code')->get(['id', 'code', 'name']),
                'fee_accounts' => FinancialAccount::query()
                    ->where('is_active', true)->where('type', 'expense')->where('is_cash_bank', false)
                    ->orderBy('code')->get(['id', 'code', 'name']),
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $settlements = SslCommerzSettlement::query()
            ->with([
                'bankAccount:id,code,name',
                'feeAccount:id,code,name',
                'location:id,name',
                'journalEntry:id,entry_number,status',
                'lines:id,settlement_id,line_type,reference',
            ])
            ->when($request->filled('location_id'), function ($query) use ($request): void {
                $locationId = $request->integer('location_id');
                $this->locationAccess->assertView($request->user(), $locationId);
                $query->where('location_id', $locationId);
            }, fn ($query) => $this->locationAccess->scopeViewable($query, $request->user()))
            ->latest('id')
            ->paginate(min(max($request->integer('per_page', 15), 1), 50))
            ->withQueryString();

        return response()->json([
            'data' => $settlements->getCollection()->map(fn (SslCommerzSettlement $settlement): array => $this->serialize($settlement)),
            'meta' => [
                'current_page' => $settlements->currentPage(),
                'last_page' => $settlements->lastPage(),
                'per_page' => $settlements->perPage(),
                'total' => $settlements->total(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'settlement_reference' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._\/-]+$/', Rule::unique('ssl_commerz_settlements', 'settlement_reference')],
            'settlement_date' => ['required', 'date'],
            'location_id' => ['required', 'integer', 'exists:locations,id'],
            'bank_account_id' => ['required', 'integer', 'exists:financial_accounts,id'],
            'fee_account_id' => ['nullable', 'integer', 'exists:financial_accounts,id'],
            'actual_bank_amount' => ['required', 'numeric', 'regex:/^\\d{1,12}(?:\\.\\d{1,2})?$/', 'min:0.01', 'max:999999999999.99'],
            'bank_reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ]);

        $this->locationAccess->assertManage($request->user(), (int) $data['location_id']);
        $settlement = $this->settlements->import($data, $request->file('file'), $request->user());

        return response()->json([
            'data' => $this->serialize($settlement),
            'message' => 'Settlement statement imported as a draft. No ledger entry has been posted yet.',
        ], 201);
    }

    public function void(Request $request, SslCommerzSettlement $settlement): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);
        $this->locationAccess->assertManage($request->user(), (int) $settlement->location_id);
        $settlement = $this->settlements->void($settlement, $request->user(), $data['reason']);

        return response()->json([
            'data' => $this->serialize($settlement),
            'message' => 'Draft settlement discarded. Its payment/refund references are available for a corrected import.',
        ]);
    }

    public function reconcile(Request $request, SslCommerzSettlement $settlement): JsonResponse
    {
        $this->locationAccess->assertManage($request->user(), (int) $settlement->location_id);
        $settlement = $this->settlements->reconcile($settlement, $request->user());

        return response()->json([
            'data' => $this->serialize($settlement),
            'message' => 'Settlement reconciled and the balanced journal posted to the general ledger.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(SslCommerzSettlement $settlement): array
    {
        return [
            'id' => $settlement->id,
            'settlement_reference' => $settlement->settlement_reference,
            'settlement_date' => $settlement->settlement_date?->toDateString(),
            'currency' => $settlement->currency,
            'gross_amount' => (string) $settlement->gross_amount,
            'fee_amount' => (string) $settlement->fee_amount,
            'refund_amount' => (string) $settlement->refund_amount,
            'net_amount' => (string) $settlement->net_amount,
            'actual_bank_amount' => (string) $settlement->actual_bank_amount,
            'bank_reference' => $settlement->bank_reference,
            'source_file_name' => $settlement->source_file_name,
            'status' => $settlement->status,
            'line_count' => $settlement->lines->count(),
            'bank_account' => $settlement->bankAccount ? [
                'id' => $settlement->bankAccount->id,
                'code' => $settlement->bankAccount->code,
                'name' => $settlement->bankAccount->name,
            ] : null,
            'fee_account' => $settlement->feeAccount ? [
                'id' => $settlement->feeAccount->id,
                'code' => $settlement->feeAccount->code,
                'name' => $settlement->feeAccount->name,
            ] : null,
            'location' => $settlement->location?->name,
            'journal_entry' => $settlement->journalEntry ? [
                'id' => $settlement->journalEntry->id,
                'entry_number' => $settlement->journalEntry->entry_number,
                'status' => $settlement->journalEntry->status,
            ] : null,
            'lines' => $settlement->relationLoaded('lines') ? $settlement->lines->map(fn ($line): array => [
                'type' => $line->line_type,
                'reference' => $line->original_reference ?: $line->reference,
                'gross_amount' => (string) $line->gross_amount,
                'fee_amount' => (string) $line->fee_amount,
                'refund_amount' => (string) $line->refund_amount,
                'net_amount' => (string) $line->net_amount,
            ])->values() : [],
            'reconciled_at' => $settlement->reconciled_at?->toIso8601String(),
            'voided_at' => $settlement->voided_at?->toIso8601String(),
            'void_reason' => $settlement->void_reason,
        ];
    }
}
