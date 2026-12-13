<?php

namespace App\Http\Controllers;

use App\Models\CourierCodSettlement;
use App\Models\FinancialAccount;
use App\Services\LocationInventoryAccessService;
use App\Services\Couriers\CourierCodSettlementImportService;
use App\Services\Couriers\CourierCodSettlementPostingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CourierCodSettlementController extends Controller
{
    public function __construct(private readonly LocationInventoryAccessService $locations) {}

    public function page(Request $request): Response
    {
        abort_unless($request->user()->can('system.shipping.view'), 403);
        return Inertia::render('Shipping/CodSettlements', [
            'userName' => $request->user()->name,
            'userEmail' => $request->user()->email,
            'canManage' => $request->user()->can('system.shipping.delivery.manage'),
            'canPostFinance' => $request->user()->can('system.finance.journals.post'),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('system.shipping.view'), 403);
        $locationIds = $this->locations->viewableLocations($request->user())->pluck('id')->all();
        $query = CourierCodSettlement::query()->withCount('lines')->with(['importer:id,name','reconciler:id,name','bankAccount:id,code,name','journalEntries' => fn ($q) => $q->whereIn('location_id', $locationIds)->with(['journalEntry:id,entry_number,status','location:id,name'])])
            ->where(function ($scope) use ($locationIds): void {
                $scope->whereHas('lines.shipment.order', fn ($q) => $q->whereIn('location_id', $locationIds))
                    ->orWhereDoesntHave('lines', fn ($lines) => $lines->whereNotNull('sales_order_shipment_id'));
            })
            ->latest('id');
        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }
        $paginator = $query->paginate(25);
        $paginator->getCollection()->transform(function (CourierCodSettlement $settlement) use ($locationIds): CourierCodSettlement {
            $visibleLines = $settlement->lines()->where(function ($scope) use ($locationIds): void {
                $scope->whereNull('sales_order_shipment_id')->orWhereHas('shipment.order', fn ($q) => $q->whereIn('location_id', $locationIds));
            })->get();
            $visibleMatched = $visibleLines->filter(fn ($line) => $line->sales_order_shipment_id !== null);
            $settlement->setAttribute('lines_count', $visibleLines->count());
            foreach (['gross_cod' => 'gross_cod', 'delivery_charges' => 'delivery_charge', 'cod_fees' => 'cod_fee', 'return_charges' => 'return_charge', 'adjustments' => 'adjustment', 'net_payable' => 'net_payable'] as $field => $column) {
                $settlement->setAttribute($field, number_format((float) $visibleMatched->sum($column), 2, '.', ''));
            }
            $allRowsVisible = $visibleMatched->count() === (int) $settlement->getOriginal('lines_count');
            $settlement->setAttribute('journal_entry', $allRowsVisible ? $settlement->journalEntries->first()?->journalEntry : null);
            if (! $allRowsVisible) {
                $settlement->setAttribute('received_amount', null);
                $settlement->setAttribute('received_at', null);
                $settlement->setAttribute('metadata', null);
                $settlement->setAttribute('journal_entry_id', null);
                $settlement->setAttribute('bank_account_id', null);
                $settlement->setAttribute('posted_at', null);
                $settlement->setRelation('bankAccount', null);
            }
            return $settlement;
        });
        return response()->json(['data' => $paginator]);
    }

    public function show(Request $request, CourierCodSettlement $settlement): JsonResponse
    {
        abort_unless($request->user()->can('system.shipping.view'), 403);
        $locationIds = $this->locations->viewableLocations($request->user())->pluck('id')->all();
        $allLineCount = $settlement->lines()->count();
        $visibleMatchedCount = $settlement->lines()->whereHas('shipment.order', fn ($q) => $q->whereIn('location_id', $locationIds))->count();
        $settlement->load(['bankAccount:id,code,name', 'journalEntries' => fn ($q) => $q->whereIn('location_id', $locationIds)->with(['journalEntry:id,entry_number,status','location:id,name']), 'lines' => fn ($q) => $q->with(['shipment.order:id,order_number,location_id,customer_name'])->where(function ($query) use ($locationIds): void {
            $query->whereNull('sales_order_shipment_id')->orWhereHas('shipment.order', fn ($order) => $order->whereIn('location_id', $locationIds));
        })]);
        abort_unless($settlement->lines->isNotEmpty(), 404);
        if ($visibleMatchedCount !== $allLineCount) {
            $visibleMatched = $settlement->lines->filter(fn ($line) => $line->shipment?->order !== null);
            foreach (['gross_cod' => 'gross_cod', 'delivery_charges' => 'delivery_charge', 'cod_fees' => 'cod_fee', 'return_charges' => 'return_charge', 'adjustments' => 'adjustment', 'net_payable' => 'net_payable'] as $field => $column) {
                $settlement->setAttribute($field, number_format((float) $visibleMatched->sum($column), 2, '.', ''));
            }
            $settlement->setAttribute('received_amount', null);
            $settlement->setAttribute('received_at', null);
            $settlement->setAttribute('metadata', null);
            $settlement->setAttribute('journal_entry_id', null);
            $settlement->setAttribute('bank_account_id', null);
            $settlement->setAttribute('posted_at', null);
            $settlement->setRelation('bankAccount', null);
            $settlement->setAttribute('journal_entry', null);
        } else {
            $settlement->setAttribute('journal_entry', $settlement->journalEntries->first()?->journalEntry);
        }
        return response()->json(['data' => $settlement]);
    }

    public function financeOptions(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('system.finance.journals.post'), 403);
        return response()->json([
            'data' => FinancialAccount::query()->where('is_active', true)->where('is_cash_bank', true)
                ->orderBy('code')->get(['id', 'code', 'name']),
        ]);
    }

    public function import(Request $request, CourierCodSettlementImportService $importer): JsonResponse
    {
        abort_unless($request->user()->can('system.shipping.delivery.manage'), 403);
        $data = $request->validate([
            'statement' => ['required','file','mimes:csv,txt','max:10240'],
            'statement_reference' => ['required','string','max:160'],
            'payout_reference' => ['nullable','string','max:160'],
            'payout_date' => ['nullable','date'], 'notes' => ['nullable','string','max:2000'],
        ]);
        $result = $importer->importSteadfast($data['statement'], $data, (int) $request->user()->id);
        return response()->json(['message' => 'Steadfast COD statement imported. Review unmatched rows before reconciliation.', 'data' => $result], 201);
    }

    public function matchLine(Request $request, CourierCodSettlement $settlement, \App\Models\CourierCodSettlementLine $line): JsonResponse
    {
        abort_unless($request->user()->can('system.shipping.delivery.manage'), 403);
        abort_unless((int) $line->courier_cod_settlement_id === (int) $settlement->id, 404);
        $data = $request->validate([
            'shipment_id' => ['required','integer','exists:sales_order_shipments,id'],
            'confirmed_tracking_code' => ['required','string','max:160'],
            'reason' => ['required','string','min:10','max:1000'],
        ]);
        $matched = DB::transaction(function () use ($request, $settlement, $line, $data): \App\Models\CourierCodSettlementLine {
            $lockedSettlement = CourierCodSettlement::query()->lockForUpdate()->findOrFail($settlement->id);
            abort_if(in_array($lockedSettlement->status, ['reconciled','short_paid','overpaid'], true), 422, 'A reconciled payout cannot be changed.');
            $lockedLine = \App\Models\CourierCodSettlementLine::query()->lockForUpdate()->findOrFail($line->id);
            abort_if($lockedLine->match_status === 'matched', 422, 'This statement line is already matched.');
            $shipment = \App\Models\SalesOrderShipment::query()->with('order')->lockForUpdate()->findOrFail($data['shipment_id']);
            abort_unless($shipment->provider === $lockedSettlement->provider, 422, 'The selected shipment belongs to another courier.');
            abort_unless(hash_equals((string) $shipment->tracking_code, trim($data['confirmed_tracking_code'])), 422, 'Confirmed tracking code does not match the selected shipment.');
            $this->locations->assertManage($request->user(), (int) $shipment->order->location_id);
            $alreadyUsed = \App\Models\CourierCodSettlementLine::query()->where('sales_order_shipment_id', $shipment->id)->where('id', '<>', $lockedLine->id)->exists();
            abort_if($alreadyUsed, 422, 'This shipment already appears in another courier settlement and cannot be reconciled twice.');
            $metadata = is_array($lockedLine->metadata) ? $lockedLine->metadata : [];
            $expectedCod = (float) $shipment->cod_amount;
            $actualCod = (float) $lockedLine->gross_cod;
            $metadata['expected_cod'] = number_format($expectedCod, 2, '.', '');
            $metadata['cod_variance'] = number_format($actualCod - $expectedCod, 2, '.', '');
            $metadata['cod_amount_matches_order_snapshot'] = abs($actualCod - $expectedCod) <= 0.01;
            $metadata['manual_match'] = ['reason' => trim($data['reason']), 'actor_id' => $request->user()->id, 'matched_at' => now()->toIso8601String(), 'confirmed_tracking_code' => trim($data['confirmed_tracking_code']), 'accepted_cod_variance' => abs($actualCod - $expectedCod) > 0.01];
            $lockedLine->update(['sales_order_shipment_id' => $shipment->id, 'match_status' => 'matched', 'metadata' => $metadata]);
            return $lockedLine->fresh(['shipment.order']);
        });
        return response()->json(['message' => 'Statement line matched to the shipment with an audit reason.', 'data' => $matched]);
    }

    public function reconcile(Request $request, CourierCodSettlement $settlement, CourierCodSettlementPostingService $posting): JsonResponse
    {
        abort_unless($request->user()->can('system.shipping.delivery.manage'), 403);
        // Reconciliation automatically posts an exact payout to the general ledger.
        // Require finance posting authority at the API boundary as well as in the UI.
        abort_unless($request->user()->can('system.finance.journals.post'), 403);
        $data = $request->validate([
            'received_amount' => ['required','numeric','min:0','max:999999999999.99'],
            'received_at' => ['required','date'], 'payout_reference' => ['nullable','string','max:160'],
            'bank_account_id' => ['required','integer','exists:financial_accounts,id'],
            'notes' => ['required','string','min:5','max:2000'],
        ]);
        $result = DB::transaction(function () use ($request, $settlement, $data, $posting): CourierCodSettlement {
            $locked = CourierCodSettlement::query()->lockForUpdate()->findOrFail($settlement->id);
            if ($locked->status === 'reconciled' && $locked->journal_entry_id) {
                throw ValidationException::withMessages(['settlement' => 'This courier payout has already been posted and is locked.']);
            }
            $lines = $locked->lines()->with('shipment.order')->lockForUpdate()->get();
            if ($lines->isEmpty() || $lines->contains(fn ($line) => $line->match_status !== 'matched' || ! $line->shipment?->order)) {
                throw ValidationException::withMessages(['settlement' => 'Match every statement row to a shipment before reconciling this payout.']);
            }
            foreach ($lines as $line) {
                $this->locations->assertManage($request->user(), (int) $line->shipment->order->location_id);
            }
            $expected = bcadd((string) $locked->net_payable, '0', 2);
            $received = bcadd((string) $data['received_amount'], '0', 2);
            $comparison = bccomp($received, $expected, 2);
            $status = $comparison === 0 ? 'reconciled' : ($comparison < 0 ? 'short_paid' : 'overpaid');
            $metadata = is_array($locked->metadata) ? $locked->metadata : [];
            if (isset($metadata['reconciliation']) && is_array($metadata['reconciliation'])) {
                $history = $metadata['reconciliation_history'] ?? [];
                $metadata['reconciliation_history'] = is_array($history) ? $history : [];
                $metadata['reconciliation_history'][] = $metadata['reconciliation'];
            }
            $metadata['reconciliation'] = [
                'expected' => number_format($expected, 2, '.', ''),
                'received' => number_format($received, 2, '.', ''),
                'variance' => bcsub($received, $expected, 2),
                'reconciled_at' => now()->toIso8601String(),
                'actor_id' => $request->user()->id,
                'notes' => trim($data['notes']),
            ];
            $locked->update([
                'received_amount' => $received,
                'bank_account_id' => (int) $data['bank_account_id'],
                'received_at' => $data['received_at'], 'payout_reference' => $data['payout_reference'] ?? $locked->payout_reference,
                'status' => $status, 'reconciled_by' => $request->user()->id,
                'notes' => trim(($locked->notes ?? '').' '.($data['notes'] ?? '')),
                'metadata' => $metadata,
            ]);
            DB::table('courier_provider_audits')->insert([
                'courier_provider_id' => DB::table('courier_providers')->where('code', $locked->provider)->value('id'),
                'actor_id' => $request->user()->id, 'action' => 'cod_settlement_reconciled',
                'changes' => json_encode(['settlement_id' => $locked->id, 'status' => $status, 'expected' => $expected, 'received' => $received], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
            if ($status === 'reconciled') {
                return $posting->post($locked, (int) $data['bank_account_id'], $request->user());
            }
            return $locked->fresh(['bankAccount']);
        });
        $message = $result->journal_entry_id
            ? 'Courier payout reconciled and posted to the general ledger.'
            : 'Courier payout variance recorded. No journal was posted; reconcile again when the full payout is received.';
        return response()->json(['message' => $message, 'data' => $result]);
    }
}
