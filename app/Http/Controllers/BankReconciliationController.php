<?php

namespace App\Http\Controllers;

use App\Models\BankReconciliation;
use App\Models\BankReconciliationLine;
use App\Models\FinancialAccount;
use App\Models\JournalEntryLine;
use App\Services\LocationInventoryAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BankReconciliationController extends Controller
{
    public function __construct(private readonly LocationInventoryAccessService $locations) {}

    public function index(Request $request): JsonResponse
    {
        $query = BankReconciliation::query()->with(['account:id,code,name', 'location:id,name', 'lines'])->withCount(['lines', 'lines as matched_lines_count' => fn ($q) => $q->where('status', 'matched')])->latest();
        if (! $request->user()->can('system.locations.manage')) {
            $query->whereIn('location_id', $this->locations->viewableLocations($request->user())->pluck('id'));
        }
        return response()->json(['data' => $query->limit(100)->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'financial_account_id' => ['required', 'integer', 'exists:financial_accounts,id'],
            'location_id' => ['required', 'integer', 'exists:locations,id'],
            'statement_from' => ['required', 'date'], 'statement_to' => ['required', 'date', 'after_or_equal:statement_from'],
            'opening_balance' => ['required', 'numeric'], 'closing_balance' => ['required', 'numeric'],
        ]);
        $this->locations->assertManage($request->user(), (int) $data['location_id']);
        $account = FinancialAccount::query()->whereKey($data['financial_account_id'])->where('is_active', true)->where('is_cash_bank', true)->firstOrFail();
        $overlap = BankReconciliation::query()->where('financial_account_id', $account->id)->where('location_id', $data['location_id'])->whereIn('status', ['draft', 'reconciled'])
            ->whereDate('statement_from', '<=', $data['statement_to'])->whereDate('statement_to', '>=', $data['statement_from'])->exists();
        if ($overlap) throw ValidationException::withMessages(['statement_from' => 'A reconciliation already exists for an overlapping date range on this account and location.']);
        $reconciliation = BankReconciliation::query()->create($data + ['reference' => 'BR-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)), 'created_by' => $request->user()->id]);
        return response()->json(['data' => $reconciliation->load('account:id,code,name', 'location:id,name')], 201);
    }

    public function addLine(Request $request, BankReconciliation $reconciliation): JsonResponse
    {
        $this->authorizeManageLocation($request, $reconciliation);
        if ($reconciliation->status !== 'draft') throw ValidationException::withMessages(['reconciliation' => 'Only draft reconciliations can be edited.']);
        $data = $request->validate(['transaction_date' => ['required', 'date', 'after_or_equal:'.$reconciliation->statement_from->toDateString(), 'before_or_equal:'.$reconciliation->statement_to->toDateString()], 'description' => ['required', 'string', 'max:255'], 'reference' => ['nullable', 'string', 'max:120'], 'amount' => ['required', 'numeric', 'not_in:0']]);
        $line = $reconciliation->lines()->create($data);
        return response()->json(['data' => $line], 201);
    }

    public function candidates(Request $request, BankReconciliation $reconciliation, BankReconciliationLine $line): JsonResponse
    {
        $this->locations->assertView($request->user(), (int) $reconciliation->location_id);
        abort_unless($line->bank_reconciliation_id === $reconciliation->id, 404);
        $query = JournalEntryLine::query()->join('journal_entries as j', 'j.id', '=', 'journal_entry_lines.journal_entry_id')
            ->where('j.status', 'posted')->where('journal_entry_lines.account_id', $reconciliation->financial_account_id)
            ->where('journal_entry_lines.location_id', $reconciliation->location_id)
            ->whereDate('j.entry_date', $line->transaction_date)
            ->whereRaw('(journal_entry_lines.debit - journal_entry_lines.credit) = ?', [$line->amount])
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('bank_reconciliation_lines as brl')->whereColumn('brl.journal_entry_line_id', 'journal_entry_lines.id'))
            ->select('journal_entry_lines.id', 'journal_entry_lines.description', 'journal_entry_lines.debit', 'journal_entry_lines.credit', 'j.entry_number', 'j.description as journal_description')
            ->limit(50);
        return response()->json(['data' => $query->get()]);
    }

    public function match(Request $request, BankReconciliation $reconciliation, BankReconciliationLine $line): JsonResponse
    {
        $this->authorizeManageLocation($request, $reconciliation);
        if ($reconciliation->status !== 'draft' || $line->bank_reconciliation_id !== $reconciliation->id || $line->status !== 'unmatched') {
            throw ValidationException::withMessages(['line' => 'This statement line is not available for matching.']);
        }
        $data = $request->validate(['journal_entry_line_id' => ['required', 'integer', 'exists:journal_entry_lines,id']]);
        return DB::transaction(function () use ($reconciliation, $line, $data): JsonResponse {
            $candidate = JournalEntryLine::query()->with('journalEntry')->lockForUpdate()->findOrFail($data['journal_entry_line_id']);
            $signed = bcsub((string) $candidate->debit, (string) $candidate->credit, 2);
            if (! $candidate->journalEntry || $candidate->journalEntry->status !== 'posted'
                || (int) $candidate->account_id !== (int) $reconciliation->financial_account_id
                || (int) $candidate->location_id !== (int) $reconciliation->location_id
                || $candidate->journalEntry->entry_date->toDateString() !== $line->transaction_date->toDateString()
                || bccomp($signed, (string) $line->amount, 2) !== 0) {
                throw ValidationException::withMessages(['journal_entry_line_id' => 'The ledger entry must match account, location, date and signed amount exactly.']);
            }
            $line->update(['journal_entry_line_id' => $candidate->id, 'status' => 'matched']);
            return response()->json(['data' => $line->fresh('journalLine.journalEntry')]);
        }, 3);
    }

    public function complete(Request $request, BankReconciliation $reconciliation): JsonResponse
    {
        $this->authorizeManageLocation($request, $reconciliation);
        return DB::transaction(function () use ($request, $reconciliation): JsonResponse {
            $locked = BankReconciliation::query()->lockForUpdate()->findOrFail($reconciliation->id);
            if ($locked->status !== 'draft') throw ValidationException::withMessages(['reconciliation' => 'Only a draft reconciliation can be completed.']);
            $lines = $locked->lines()->lockForUpdate()->get();
            if ($lines->isEmpty() || $lines->contains(fn ($line) => $line->status !== 'matched' || ! $line->journal_entry_line_id)) {
                throw ValidationException::withMessages(['lines' => 'Every bank statement line must be matched before completion.']);
            }
            $movement = $lines->reduce(fn (string $carry, $line): string => bcadd($carry, (string) $line->amount, 2), '0.00');
            $calculated = bcadd((string) $locked->opening_balance, $movement, 2);
            if (bccomp($calculated, (string) $locked->closing_balance, 2) !== 0) {
                throw ValidationException::withMessages(['closing_balance' => 'Opening balance plus statement transactions does not equal the closing balance.']);
            }
            $locked->update(['status' => 'reconciled', 'reconciled_by' => $request->user()->id, 'reconciled_at' => now()]);
            return response()->json(['data' => $locked->fresh(['account:id,code,name', 'location:id,name', 'lines'])]);
        }, 3);
    }

    private function authorizeManageLocation(Request $request, BankReconciliation $reconciliation): void
    {
        $this->locations->assertManage($request->user(), (int) $reconciliation->location_id);
    }
}
