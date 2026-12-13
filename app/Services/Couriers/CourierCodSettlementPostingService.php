<?php

namespace App\Services\Couriers;

use App\Models\CourierCodSettlement;
use App\Models\CourierCodSettlementJournal;
use App\Models\FinancialAccount;
use App\Models\SalesOrderRevenueRecognition;
use App\Models\User;
use App\Services\FinancialLedgerService;
use App\Services\SalesRevenueRecognitionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CourierCodSettlementPostingService
{
    public function __construct(
        private readonly FinancialLedgerService $ledger,
        private readonly SalesRevenueRecognitionService $revenueRecognition,
    ) {}

    public function post(CourierCodSettlement $settlement, int $bankAccountId, User $actor): CourierCodSettlement
    {
        return DB::transaction(function () use ($settlement, $bankAccountId, $actor): CourierCodSettlement {
            $locked = CourierCodSettlement::query()->lockForUpdate()->findOrFail($settlement->id);
            if ($locked->journal_entry_id || CourierCodSettlementJournal::query()->where('courier_cod_settlement_id', $locked->id)->exists()) {
                return $locked->fresh(['journalEntry', 'bankAccount', 'journalEntries.journalEntry', 'journalEntries.location']);
            }
            if ($locked->status !== 'reconciled') {
                throw ValidationException::withMessages(['settlement' => 'Only an exactly reconciled courier payout can be posted to the general ledger.']);
            }
            if (bccomp((string) $locked->received_amount, (string) $locked->net_payable, 2) !== 0) {
                throw ValidationException::withMessages(['settlement' => 'The actual bank receipt must exactly match the courier net payable before posting.']);
            }

            $bank = FinancialAccount::query()->whereKey($bankAccountId)
                ->where('is_active', true)->where('is_cash_bank', true)->lockForUpdate()->first();
            if (! $bank) {
                throw ValidationException::withMessages(['bank_account_id' => 'Select an active cash or bank account for the courier payout.']);
            }

            $lines = $locked->lines()->with('shipment.order')->lockForUpdate()->get();
            if ($lines->isEmpty() || $lines->contains(fn ($line) => $line->match_status !== 'matched' || ! $line->shipment?->order)) {
                throw ValidationException::withMessages(['settlement' => 'Every courier statement row must be matched before accounting posting.']);
            }
            foreach ($lines as $line) {
                if (bccomp((string) $line->gross_cod, '0.00', 2) > 0) {
                    if ($line->shipment->status !== 'delivered') {
                        throw ValidationException::withMessages(['settlement' => 'A positive COD collection can be posted only for a shipment confirmed as delivered.']);
                    }
                    $recognition = SalesOrderRevenueRecognition::query()
                        ->where('sales_order_id', $line->shipment->sales_order_id)->first();
                    if (! $recognition) {
                        $recognition = $this->revenueRecognition->recognizeDeliveredShipment($line->shipment, $actor);
                    }
                    if (! $recognition) {
                        throw ValidationException::withMessages(['settlement' => 'Complete the delivered order fulfilment and revenue recognition before posting its courier COD payout.']);
                    }
                }
            }

            $gross = '0.00';
            $delivery = '0.00';
            $codFees = '0.00';
            $returns = '0.00';
            $adjustments = '0.00';
            $net = '0.00';
            foreach ($lines as $line) {
                $gross = bcadd($gross, (string) $line->gross_cod, 2);
                $delivery = bcadd($delivery, (string) $line->delivery_charge, 2);
                $codFees = bcadd($codFees, (string) $line->cod_fee, 2);
                $returns = bcadd($returns, (string) $line->return_charge, 2);
                $adjustments = bcadd($adjustments, (string) $line->adjustment, 2);
                $net = bcadd($net, (string) $line->net_payable, 2);
            }
            foreach ([
                'gross_cod' => [$gross, (string) $locked->gross_cod],
                'delivery_charges' => [$delivery, (string) $locked->delivery_charges],
                'cod_fees' => [$codFees, (string) $locked->cod_fees],
                'return_charges' => [$returns, (string) $locked->return_charges],
                'adjustments' => [$adjustments, (string) $locked->adjustments],
                'net_payable' => [$net, (string) $locked->net_payable],
            ] as $calculatedAndStored) {
                if (bccomp($calculatedAndStored[0], $calculatedAndStored[1], 2) !== 0) {
                    throw ValidationException::withMessages(['settlement' => 'Statement totals changed after reconciliation. Reconcile the statement again before posting.']);
                }
            }
            if (bccomp($net, (string) $locked->received_amount, 2) !== 0) {
                throw ValidationException::withMessages(['settlement' => 'The statement net payable does not match the received bank amount.']);
            }

            $codClearing = FinancialAccount::query()->where('code', '1040')->where('is_active', true)->firstOrFail();
            $deliveryExpense = FinancialAccount::query()->where('code', '6000')->where('is_active', true)->firstOrFail();
            $feeExpense = FinancialAccount::query()->where('code', '6100')->where('is_active', true)->firstOrFail();
            $otherIncome = FinancialAccount::query()->where('code', '4100')->where('is_active', true)->firstOrFail();

            // Courier statements can include several operational locations. Post one
            // balanced journal per location so branch ledgers are never mixed.
            $journalIds = [];
            foreach ($lines->groupBy(fn ($line): int => (int) $line->shipment->order->location_id) as $locationId => $locationLines) {
                $totals = ['gross' => '0.00', 'delivery' => '0.00', 'fees' => '0.00', 'returns' => '0.00', 'adjustments' => '0.00', 'net' => '0.00'];
                foreach ($locationLines as $line) {
                    $totals['gross'] = bcadd($totals['gross'], (string) $line->gross_cod, 2);
                    $totals['delivery'] = bcadd($totals['delivery'], (string) $line->delivery_charge, 2);
                    $totals['fees'] = bcadd($totals['fees'], (string) $line->cod_fee, 2);
                    $totals['returns'] = bcadd($totals['returns'], (string) $line->return_charge, 2);
                    $totals['adjustments'] = bcadd($totals['adjustments'], (string) $line->adjustment, 2);
                    $totals['net'] = bcadd($totals['net'], (string) $line->net_payable, 2);
                }

                $journalLines = [];
                if (bccomp($totals['net'], '0.00', 2) > 0) {
                    $journalLines[] = ['account_id' => $bank->id, 'debit' => $totals['net'], 'credit' => '0.00'];
                }
                if (bccomp($totals['delivery'], '0.00', 2) > 0) {
                    $journalLines[] = ['account_id' => $deliveryExpense->id, 'debit' => $totals['delivery'], 'credit' => '0.00'];
                }
                if (bccomp($totals['fees'], '0.00', 2) > 0) {
                    $journalLines[] = ['account_id' => $feeExpense->id, 'debit' => $totals['fees'], 'credit' => '0.00'];
                }
                if (bccomp($totals['returns'], '0.00', 2) > 0) {
                    $journalLines[] = ['account_id' => $deliveryExpense->id, 'debit' => $totals['returns'], 'credit' => '0.00'];
                }
                if (bccomp($totals['adjustments'], '0.00', 2) > 0) {
                    $journalLines[] = ['account_id' => $otherIncome->id, 'debit' => '0.00', 'credit' => $totals['adjustments']];
                } elseif (bccomp($totals['adjustments'], '0.00', 2) < 0) {
                    $journalLines[] = ['account_id' => $deliveryExpense->id, 'debit' => ltrim($totals['adjustments'], '-'), 'credit' => '0.00'];
                }
                if (bccomp($totals['gross'], '0.00', 2) > 0) {
                    $journalLines[] = ['account_id' => $codClearing->id, 'debit' => '0.00', 'credit' => $totals['gross']];
                }
                if (count($journalLines) < 2) {
                    throw ValidationException::withMessages(['settlement' => 'A location segment has no valid accounting amounts to post.']);
                }

                $reference = mb_substr($locked->statement_reference.'-'.$locationId, 0, 120);
                $journal = $this->ledger->createDraft([
                    'entry_date' => ($locked->payout_date ?? $locked->received_at ?? now())->toDateString(),
                    'description' => 'Steadfast COD payout '.$locked->statement_reference.' · location '.$locationId,
                    'source' => 'courier_cod_settlement',
                    'reference' => $reference,
                    'location_id' => (int) $locationId,
                    'lines' => $journalLines,
                ], $actor);
                $journal = $this->ledger->post($journal, $actor);
                CourierCodSettlementJournal::query()->create([
                    'courier_cod_settlement_id' => $locked->id,
                    'location_id' => (int) $locationId,
                    'journal_entry_id' => $journal->id,
                ]);
                $journalIds[] = $journal->id;
            }

            $locked->update([
                'bank_account_id' => $bank->id,
                'journal_entry_id' => $journalIds[0] ?? null,
                'posted_by' => $actor->id,
                'posted_at' => now(),
            ]);

            return $locked->fresh(['journalEntry', 'bankAccount', 'poster', 'journalEntries.journalEntry', 'journalEntries.location']);
        }, 3);
    }
}
