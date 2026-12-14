<?php

namespace App\Http\Controllers;

use App\Models\FinancialPeriod;
use App\Models\Location;
use App\Services\FinancialYearEndService;
use App\Services\FinancialPeriodService;
use App\Services\LocationInventoryAccessService;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FinancialStatementController extends Controller
{
    public function __construct(private readonly LocationInventoryAccessService $locations, private readonly FinancialPeriodService $periods, private readonly FinancialYearEndService $yearEnd) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['from' => ['required', 'date'], 'to' => ['required', 'date', 'after_or_equal:from'], 'location_id' => ['nullable', 'integer', 'exists:locations,id']]);
        abort_if((int) (strtotime($data['to']) - strtotime($data['from'])) / 86400 > 366, 422, 'Financial report range cannot exceed 367 days.');
        $locationId = isset($data['location_id']) ? (int) $data['location_id'] : null;
        if ($locationId) $this->locations->assertView($request->user(), $locationId);

        $base = DB::table('journal_entry_lines as l')->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')->join('financial_accounts as a', 'a.id', '=', 'l.account_id')->where('j.status', 'posted')->whereDate('j.entry_date', '<=', $data['to']);
        $this->scope($base, $request, $locationId);
        $rows = (clone $base)->select('a.id', 'a.code', 'a.name', 'a.type', 'a.normal_balance', 'a.is_cash_bank')
            ->selectRaw('COALESCE(SUM(CASE WHEN j.entry_date < ? THEN l.debit ELSE 0 END),0) as opening_debit', [$data['from']])
            ->selectRaw('COALESCE(SUM(CASE WHEN j.entry_date < ? THEN l.credit ELSE 0 END),0) as opening_credit', [$data['from']])
            ->selectRaw('COALESCE(SUM(CASE WHEN j.entry_date BETWEEN ? AND ? THEN l.debit ELSE 0 END),0) as debit', [$data['from'], $data['to']])
            ->selectRaw('COALESCE(SUM(CASE WHEN j.entry_date BETWEEN ? AND ? THEN l.credit ELSE 0 END),0) as credit', [$data['from'], $data['to']])
            ->groupBy('a.id', 'a.code', 'a.name', 'a.type', 'a.normal_balance', 'a.is_cash_bank')->orderBy('a.code')->get();

        $trial = $rows->map(function ($r) {
            $closingDebit = (float) $r->opening_debit - (float) $r->opening_credit + (float) $r->debit - (float) $r->credit;
            $net = $r->normal_balance === 'debit' ? $closingDebit : -$closingDebit;
            return ['code' => $r->code, 'account' => $r->name, 'type' => $r->type, 'is_cash_bank' => (bool) $r->is_cash_bank, 'opening_debit' => (float) $r->opening_debit, 'opening_credit' => (float) $r->opening_credit, 'debit' => (float) $r->debit, 'credit' => (float) $r->credit, 'closing_debit' => max(0, $closingDebit), 'closing_credit' => max(0, -$closingDebit), 'closing_balance' => $net, 'period_balance' => $r->normal_balance === 'debit' ? (float) $r->debit - (float) $r->credit : (float) $r->credit - (float) $r->debit];
        });
        $sumDebit = (float) $trial->sum('closing_debit'); $sumCredit = (float) $trial->sum('closing_credit');
        $pnl = $trial->whereIn('type', ['income', 'expense'])->values();
        $income = $pnl->where('type', 'income')->sum('period_balance');
        $expense = $pnl->where('type', 'expense')->sum('period_balance');
        $balance = $trial->whereIn('type', ['asset', 'liability', 'equity'])->values();

        // Until a formal year-end closing journal transfers P&L balances to
        // retained earnings, include cumulative unclosed earnings in equity
        // on the as-of Balance Sheet. This makes the statement reconcile
        // without mutating the general ledger or double-counting the selected
        // period's P&L in the Trial Balance.
        $unclosedEarnings = (float) $trial->where('type', 'income')->sum('closing_balance')
            - (float) $trial->where('type', 'expense')->sum('closing_balance');
        if (abs($unclosedEarnings) >= 0.005) {
            $balance->push([
                'code' => 'CURRENT_EARNINGS',
                'account' => 'Accumulated earnings (not yet closed)',
                'type' => 'equity',
                'is_cash_bank' => false,
                'opening_debit' => 0.0,
                'opening_credit' => 0.0,
                'debit' => 0.0,
                'credit' => 0.0,
                'closing_debit' => max(0, -$unclosedEarnings),
                'closing_credit' => max(0, $unclosedEarnings),
                'closing_balance' => $unclosedEarnings,
                'period_balance' => $unclosedEarnings,
            ]);
        }
        $cash = $trial->filter(fn ($r) => $r['is_cash_bank'])->values();
        $cashFlowLines = DB::table('journal_entry_lines as l')
            ->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
            ->join('financial_accounts as a', 'a.id', '=', 'l.account_id')
            ->where('j.status', 'posted')->whereBetween('j.entry_date', [$data['from'], $data['to']]);
        $this->scope($cashFlowLines, $request, $locationId);
        $cashFlowRows = $cashFlowLines->select('j.id as journal_id', 'l.debit', 'l.credit', 'a.is_cash_bank', 'a.cash_flow_activity')->orderBy('j.id')->get()->groupBy('journal_id');
        $cashFlow = ['operating' => 0.0, 'investing' => 0.0, 'financing' => 0.0, 'unclassified' => 0.0, 'net_change' => 0.0, 'journal_count' => 0];
        foreach ($cashFlowRows as $journalLines) {
            $cashDelta = (float) $journalLines->filter(fn ($line) => (bool) $line->is_cash_bank)->sum(fn ($line) => (float) $line->debit - (float) $line->credit);
            if (abs($cashDelta) < 0.005) continue;
            $cashFlow['net_change'] += $cashDelta;
            $cashFlow['journal_count']++;
            $weights = ['operating' => 0.0, 'investing' => 0.0, 'financing' => 0.0];
            foreach ($journalLines->filter(fn ($line) => ! (bool) $line->is_cash_bank) as $line) {
                $activity = $line->cash_flow_activity;
                if (isset($weights[$activity])) $weights[$activity] += abs((float) $line->debit - (float) $line->credit);
            }
            $weightTotal = array_sum($weights);
            if ($weightTotal <= 0) { $cashFlow['unclassified'] += $cashDelta; continue; }
            $allocated = 0.0; $active = array_keys(array_filter($weights, fn ($weight) => $weight > 0));
            foreach ($active as $index => $activity) {
                $amount = $index === count($active) - 1 ? $cashDelta - $allocated : round($cashDelta * $weights[$activity] / $weightTotal, 2);
                $cashFlow[$activity] += $amount; $allocated += $amount;
            }
        }
        $cashFlow['opening_balance'] = round($cash->sum(fn ($r) => $r['opening_debit'] - $r['opening_credit']), 2);
        $cashFlow['closing_balance'] = round($cash->sum(fn ($r) => $r['closing_balance']), 2);
        foreach (['operating', 'investing', 'financing', 'unclassified', 'net_change'] as $key) $cashFlow[$key] = round($cashFlow[$key], 2);
        $cashFlow['reconciles_to_cash_balance'] = abs(($cashFlow['closing_balance'] - $cashFlow['opening_balance']) - $cashFlow['net_change']) < 0.005;
        $customerBalances = DB::table('journal_entry_lines as l')->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')->join('financial_accounts as a', 'a.id', '=', 'l.account_id')->join('customers as c', 'c.id', '=', 'l.customer_id')->where('j.status', 'posted')->whereDate('j.entry_date', '<=', $data['to'])->whereIn('a.code', ['1100', '2100'])->whereNotNull('l.customer_id');
        $this->scope($customerBalances, $request, $locationId);
        $customers = $customerBalances->select('c.id', 'c.customer_code', 'c.name', 'a.code as account_code', 'a.name as account_name')->selectRaw('SUM(l.debit - l.credit) as debit_balance')->groupBy('c.id', 'c.customer_code', 'c.name', 'a.code', 'a.name')->havingRaw('ABS(SUM(l.debit - l.credit)) > 0.009')->orderBy('c.name')->get()->map(fn ($r) => ['customer_id' => $r->id, 'customer_code' => $r->customer_code, 'customer' => $r->name, 'account_code' => $r->account_code, 'account' => $r->account_name, 'balance' => (float) $r->debit_balance]);
        $supplierInvoices = DB::table('supplier_invoices as i')
            ->join('suppliers as s', 's.id', '=', 'i.supplier_id')
            ->whereIn('i.status', ['posted', 'partially_paid', 'paid'])
            ->whereDate('i.invoice_date', '<=', $data['to'])
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('journal_entries as ij')->whereColumn('ij.id', 'i.journal_entry_id')->where('ij.status', 'posted'));
        if ($locationId) {
            $supplierInvoices->whereExists(fn ($q) => $q->selectRaw('1')->from('purchase_orders as po')->whereColumn('po.id', 'i.purchase_order_id')->where('po.location_id', $locationId));
        } elseif (! $request->user()->can('system.locations.manage')) {
            $supplierInvoices->whereExists(fn ($q) => $q->selectRaw('1')->from('purchase_orders as po')->whereColumn('po.id', 'i.purchase_order_id')->whereIn('po.location_id', $this->locations->viewableLocations($request->user())->pluck('id')));
        }
        $payables = $supplierInvoices
            ->select('s.id', 's.name', 'i.invoice_number', 'i.invoice_date', 'i.due_date')
            ->selectRaw('(i.grand_total
                - COALESCE((SELECT SUM(p.amount) FROM supplier_payments p JOIN journal_entries pj ON pj.id = p.journal_entry_id WHERE p.supplier_invoice_id = i.id AND pj.status = ? AND p.payment_date <= ?), 0)
                - COALESCE((SELECT SUM(r.total_amount) FROM supplier_returns r JOIN journal_entries rj ON rj.id = r.journal_entry_id WHERE r.supplier_invoice_id = i.id AND r.status = ? AND rj.status = ? AND r.return_date <= ?), 0)
            ) as outstanding', ['posted', $data['to'], 'posted', 'posted', $data['to']])
            ->whereRaw('(i.grand_total
                - COALESCE((SELECT SUM(p.amount) FROM supplier_payments p JOIN journal_entries pj ON pj.id = p.journal_entry_id WHERE p.supplier_invoice_id = i.id AND pj.status = ? AND p.payment_date <= ?), 0)
                - COALESCE((SELECT SUM(r.total_amount) FROM supplier_returns r JOIN journal_entries rj ON rj.id = r.journal_entry_id WHERE r.supplier_invoice_id = i.id AND r.status = ? AND rj.status = ? AND r.return_date <= ?), 0)
            ) > 0.009', ['posted', $data['to'], 'posted', 'posted', $data['to']])
            ->orderBy('i.due_date')->get()
            ->map(fn ($r) => ['supplier_id' => $r->id, 'supplier' => $r->name, 'invoice_number' => $r->invoice_number, 'invoice_date' => $r->invoice_date, 'due_date' => $r->due_date, 'outstanding' => (float) $r->outstanding, 'aging_days' => $r->due_date ? max(0, \Carbon\Carbon::parse($r->due_date)->diffInDays(\Carbon\Carbon::parse($data['to']), false)) : null]);

        return response()->json(['meta' => ['from' => $data['from'], 'to' => $data['to'], 'location_id' => $locationId, 'currency' => 'BDT'], 'trial_balance' => ['rows' => $trial, 'total_debit' => $sumDebit, 'total_credit' => $sumCredit, 'balanced' => abs($sumDebit - $sumCredit) < 0.005], 'profit_and_loss' => ['income' => $income, 'expense' => $expense, 'net_profit' => $income - $expense, 'accounts' => $pnl], 'balance_sheet' => ['accounts' => $balance, 'total_assets' => $balance->where('type', 'asset')->sum('closing_balance'), 'total_liabilities' => $balance->where('type', 'liability')->sum('closing_balance'), 'total_equity' => $balance->where('type', 'equity')->sum('closing_balance'), 'unclosed_earnings' => $unclosedEarnings, 'balanced' => abs($balance->where('type', 'asset')->sum('closing_balance') - $balance->where('type', 'liability')->sum('closing_balance') - $balance->where('type', 'equity')->sum('closing_balance')) < 0.005], 'cash_movement' => ['accounts' => $cash, 'net_movement' => $cash->sum(fn ($r) => $r['debit'] - $r['credit'])], 'cash_flow_statement' => $cashFlow, 'customer_subledger' => ['balances' => $customers, 'accounts_receivable' => $customers->where('account_code', '1100')->sum('balance'), 'customer_advances' => abs($customers->where('account_code', '2100')->sum('balance'))], 'supplier_payables' => ['invoices' => $payables, 'outstanding' => $payables->sum('outstanding')]]);
    }

    public function periods(): JsonResponse
    {
        return response()->json(['data' => FinancialPeriod::query()->with(['closer:id,name', 'reopener:id,name'])->orderByDesc('starts_on')->limit(100)->get()]);
    }

    public function createPeriod(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'period_type' => ['required', \Illuminate\Validation\Rule::in(['regular', 'fiscal_year'])], 'starts_on' => ['required', 'date'], 'ends_on' => ['required', 'date', 'after_or_equal:starts_on']]);
        $overlap = FinancialPeriod::query()->whereDate('starts_on', '<=', $data['ends_on'])->whereDate('ends_on', '>=', $data['starts_on'])->exists();
        if ($overlap) return response()->json(['message' => 'The selected dates overlap an existing financial period.'], 422);
        return response()->json(['data' => FinancialPeriod::query()->create($data)], 201);
    }

    public function yearEndClose(Request $request, FinancialPeriod $period): JsonResponse
    {
        $data = $request->validate(['location_id' => ['required', 'integer', 'exists:locations,id']]);
        $this->locations->assertManage($request->user(), (int) $data['location_id']);
        $location = Location::query()->whereKey($data['location_id'])->where('is_active', true)->firstOrFail();
        $closing = $this->yearEnd->close($period, $location, $request->user());
        return response()->json(['data' => $closing->load(['journal.lines.account', 'location:id,name'])], 201);
    }

    public function yearEndClosings(Request $request, FinancialPeriod $period): JsonResponse
    {
        $query = \App\Models\FinancialYearClosing::query()->where('financial_period_id', $period->id);
        if (! $request->user()->can('system.locations.manage')) {
            $query->whereIn('location_id', $this->locations->viewableLocations($request->user())->pluck('id'));
        }
        return response()->json(['data' => $query->with(['location:id,name', 'journal:id,entry_number,entry_date,status'])->orderBy('location_id')->get()]);
    }

    public function close(Request $request, FinancialPeriod $period): JsonResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:2000']]);
        return response()->json(['data' => $this->periods->close($period, $request->user(), $data['note'] ?? null)]);
    }

    public function reopen(Request $request, FinancialPeriod $period): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:2000']]);
        return response()->json(['data' => $this->periods->reopen($period, $request->user(), $data['reason'])]);
    }

    private function scope(Builder $query, Request $request, ?int $locationId): void
    {
        if ($locationId) { $query->where('l.location_id', $locationId); return; }
        if ($request->user()->can('system.locations.manage')) return;
        $this->locations->scopeViewable($query, $request->user(), 'l.location_id');
    }
}
