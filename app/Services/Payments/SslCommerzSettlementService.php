<?php

namespace App\Services\Payments;

use App\Models\FinancialAccount;
use App\Models\SslCommerzSettlement;
use App\Models\SslCommerzSettlementLine;
use App\Models\StorefrontPaymentAttempt;
use App\Models\StorefrontPaymentRefund;
use App\Models\User;
use App\Services\FinancialLedgerService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SslCommerzSettlementService
{
    public function __construct(
        private readonly SslCommerzSettlementCsvParser $parser,
        private readonly FinancialLedgerService $ledger,
    ) {}

    /**
     * Import a statement as a draft. No ledger balance changes occur here.
     *
     * @param array<string, mixed> $data
     */
    public function import(array $data, UploadedFile $file, User $actor): SslCommerzSettlement
    {
        $rows = $this->parser->parse($file);
        $bank = FinancialAccount::query()->whereKey($data['bank_account_id'])->where('is_active', true)->where('is_cash_bank', true)->first();
        if (! $bank) {
            throw ValidationException::withMessages(['bank_account_id' => 'Select an active bank or cash account.']);
        }

        $feeAccount = null;
        if (! empty($data['fee_account_id'])) {
            $feeAccount = FinancialAccount::query()->whereKey($data['fee_account_id'])
                ->where('is_active', true)->where('type', 'expense')->where('is_cash_bank', false)->first();
            if (! $feeAccount) {
                throw ValidationException::withMessages(['fee_account_id' => 'Select an active expense account for gateway fees.']);
            }
        }

        $clearing = FinancialAccount::query()->where('code', '1030')->where('is_active', true)->where('is_cash_bank', true)->first();
        if (! $clearing) {
            throw ValidationException::withMessages(['settlement' => 'SSLCommerz Clearing account 1030 is missing or inactive.']);
        }

        $grossTotal = '0.00';
        $feeTotal = '0.00';
        $refundTotal = '0.00';
        $netTotal = '0.00';
        $resolved = [];

        foreach ($rows as $row) {
            if ($row['type'] === 'payment') {
                $attempt = StorefrontPaymentAttempt::query()
                    ->with('order:id,location_id,order_number')
                    ->where('transaction_id', $row['reference'])
                    ->first();

                if (! $attempt || $attempt->provider !== 'sslcommerz' || ! in_array($attempt->status, ['verified', 'manual_review', 'partially_refunded', 'refunded'], true) || ! $attempt->financial_transaction_id) {
                    throw ValidationException::withMessages(['file' => 'Payment reference '.$row['reference'].' is not a verified MADINA Scale SSLCommerz payment.']);
                }
                if ((int) $attempt->order?->location_id !== (int) $data['location_id']) {
                    throw ValidationException::withMessages(['file' => 'All statement rows must belong to the selected operational location. Reference: '.$row['reference'].'.']);
                }
                if (bccomp((string) $attempt->amount, $row['gross_amount'], 2) !== 0) {
                    throw ValidationException::withMessages(['file' => 'Gross amount does not match the verified payment attempt '.$row['reference'].'.']);
                }
                if (SslCommerzSettlementLine::query()->where('payment_attempt_id', $attempt->id)->exists()) {
                    throw ValidationException::withMessages(['file' => 'Payment '.$row['reference'].' has already been included in a settlement.']);
                }

                $resolved[] = ['row' => $row, 'payment_attempt_id' => $attempt->id, 'payment_refund_id' => null];
            } else {
                $refund = StorefrontPaymentRefund::query()
                    ->with('attempt.order:id,location_id')
                    ->where(function ($query) use ($row): void {
                        $query->where('refund_reference', $row['reference'])
                            ->orWhere('provider_reference', $row['reference']);
                    })
                    ->first();

                if (! $refund || $refund->attempt?->provider !== 'sslcommerz' || $refund->status !== 'refunded' || ! $refund->processed_at) {
                    throw ValidationException::withMessages(['file' => 'Refund reference '.$row['reference'].' is not a verified SSLCommerz refund.']);
                }
                if ((int) $refund->attempt?->order?->location_id !== (int) $data['location_id']) {
                    throw ValidationException::withMessages(['file' => 'All statement rows must belong to the selected operational location. Reference: '.$row['reference'].'.']);
                }
                if (bccomp((string) $refund->amount, $row['refund_amount'], 2) !== 0) {
                    throw ValidationException::withMessages(['file' => 'Refund amount does not match the verified refund '.$row['reference'].'.']);
                }
                if (SslCommerzSettlementLine::query()->where('payment_refund_id', $refund->id)->exists()) {
                    throw ValidationException::withMessages(['file' => 'Refund '.$row['reference'].' has already been included in a settlement.']);
                }

                $resolved[] = ['row' => $row, 'payment_attempt_id' => null, 'payment_refund_id' => $refund->id];
            }

            $grossTotal = bcadd($grossTotal, $row['gross_amount'], 2);
            $feeTotal = bcadd($feeTotal, $row['fee_amount'], 2);
            $refundTotal = bcadd($refundTotal, $row['refund_amount'], 2);
            $netTotal = bcadd($netTotal, $row['net_amount'], 2);
        }

        if (bccomp($grossTotal, $refundTotal, 2) <= 0 || bccomp($netTotal, '0.00', 2) <= 0) {
            throw ValidationException::withMessages(['file' => 'This statement must contain a positive net bank settlement. Include refunds in the relevant payout batch.']);
        }
        if (bccomp($feeTotal, '0.00', 2) > 0 && ! $feeAccount) {
            throw ValidationException::withMessages(['fee_account_id' => 'Select an expense account because the statement includes gateway fees.']);
        }

        return DB::transaction(function () use ($data, $file, $actor, $resolved, $grossTotal, $feeTotal, $refundTotal, $netTotal, $bank, $feeAccount): SslCommerzSettlement {
            $settlement = SslCommerzSettlement::query()->create([
                'settlement_reference' => trim((string) $data['settlement_reference']),
                'settlement_date' => $data['settlement_date'],
                'currency' => 'BDT',
                'gross_amount' => $grossTotal,
                'fee_amount' => $feeTotal,
                'refund_amount' => $refundTotal,
                'net_amount' => $netTotal,
                'actual_bank_amount' => bcadd((string) $data['actual_bank_amount'], '0', 2),
                'bank_account_id' => $bank->id,
                'fee_account_id' => $feeAccount?->id,
                'location_id' => (int) $data['location_id'],
                'bank_reference' => filled($data['bank_reference'] ?? null) ? trim((string) $data['bank_reference']) : null,
                'source_file_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                'status' => 'draft',
                'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
                'imported_by' => $actor->id,
            ]);

            foreach ($resolved as $entry) {
                SslCommerzSettlementLine::query()->create([
                    'settlement_id' => $settlement->id,
                    'line_type' => $entry['row']['type'],
                    'reference' => $entry['row']['reference'],
                    'payment_attempt_id' => $entry['payment_attempt_id'],
                    'payment_refund_id' => $entry['payment_refund_id'],
                    'gross_amount' => $entry['row']['gross_amount'],
                    'fee_amount' => $entry['row']['fee_amount'],
                    'refund_amount' => $entry['row']['refund_amount'],
                    'net_amount' => $entry['row']['net_amount'],
                ]);
            }

            return $settlement->load(['lines', 'bankAccount', 'feeAccount']);
        }, 3);
    }


    public function void(SslCommerzSettlement $settlement, User $actor, string $reason): SslCommerzSettlement
    {
        return DB::transaction(function () use ($settlement, $actor, $reason): SslCommerzSettlement {
            $locked = SslCommerzSettlement::query()->lockForUpdate()->findOrFail($settlement->id);
            if ($locked->status !== 'draft' || $locked->journal_entry_id) {
                throw ValidationException::withMessages(['settlement' => 'Only a draft settlement without a posted journal can be discarded.']);
            }

            // Preserve the imported audit rows while releasing unique gateway references.
            $lines = $locked->lines()->lockForUpdate()->get();
            foreach ($lines as $line) {
                $line->forceFill([
                    'original_reference' => $line->reference,
                    'reference' => 'VOIDED-'.$locked->id.'-'.$line->id,
                    'payment_attempt_id' => null,
                    'payment_refund_id' => null,
                ])->save();
            }
            $locked->forceFill([
                'status' => 'voided',
                'voided_by' => $actor->id,
                'voided_at' => now(),
                'void_reason' => trim($reason),
            ])->save();

            return $locked->fresh(['bankAccount', 'feeAccount', 'location']);
        }, 3);
    }

    public function reconcile(SslCommerzSettlement $settlement, User $actor): SslCommerzSettlement
    {
        return DB::transaction(function () use ($settlement, $actor): SslCommerzSettlement {
            $locked = SslCommerzSettlement::query()->lockForUpdate()->findOrFail($settlement->id);
            if ($locked->status !== 'draft' || $locked->journal_entry_id) {
                throw ValidationException::withMessages(['settlement' => 'Only an unreconciled draft settlement can be posted.']);
            }

            $lines = $locked->lines()->lockForUpdate()->get();
            if ($lines->isEmpty()) {
                throw ValidationException::withMessages(['settlement' => 'A settlement without statement lines cannot be reconciled.']);
            }

            $gross = '0.00';
            $fees = '0.00';
            $refunds = '0.00';
            $net = '0.00';
            foreach ($lines as $line) {
                $gross = bcadd($gross, (string) $line->gross_amount, 2);
                $fees = bcadd($fees, (string) $line->fee_amount, 2);
                $refunds = bcadd($refunds, (string) $line->refund_amount, 2);
                $net = bcadd($net, (string) $line->net_amount, 2);
            }

            if (
                bccomp($gross, (string) $locked->gross_amount, 2) !== 0
                || bccomp($fees, (string) $locked->fee_amount, 2) !== 0
                || bccomp($refunds, (string) $locked->refund_amount, 2) !== 0
                || bccomp($net, (string) $locked->net_amount, 2) !== 0
                || bccomp($net, (string) $locked->actual_bank_amount, 2) !== 0
            ) {
                throw ValidationException::withMessages(['settlement' => 'Statement totals do not match the recorded bank credit. Resolve the discrepancy before reconciliation.']);
            }

            $clearingCredit = bcsub($gross, $refunds, 2);
            if (bccomp($clearingCredit, '0.00', 2) <= 0 || bccomp($net, '0.00', 2) <= 0) {
                throw ValidationException::withMessages(['settlement' => 'Settlement totals must produce a positive clearing credit and bank deposit.']);
            }

            $bank = FinancialAccount::query()->whereKey($locked->bank_account_id)
                ->where('is_active', true)->where('is_cash_bank', true)->first();
            $clearing = FinancialAccount::query()->where('code', '1030')
                ->where('is_active', true)->where('is_cash_bank', true)->first();
            $feeAccount = $locked->fee_account_id
                ? FinancialAccount::query()->whereKey($locked->fee_account_id)->where('is_active', true)->where('type', 'expense')->where('is_cash_bank', false)->first()
                : null;

            if (! $bank || ! $clearing || (bccomp($fees, '0.00', 2) > 0 && ! $feeAccount)) {
                throw ValidationException::withMessages(['settlement' => 'The selected bank, gateway-fee expense or SSLCommerz clearing account is no longer active or valid.']);
            }

            $journalLines = [
                [
                    'account_id' => $bank->id,
                    'debit' => $net,
                    'credit' => '0.00',
                    'description' => 'Net SSLCommerz settlement to bank',
                ],
            ];
            if (bccomp($fees, '0.00', 2) > 0) {
                $journalLines[] = [
                    'account_id' => $feeAccount->id,
                    'debit' => $fees,
                    'credit' => '0.00',
                    'description' => 'SSLCommerz gateway fees',
                ];
            }
            $journalLines[] = [
                'account_id' => $clearing->id,
                'debit' => '0.00',
                'credit' => $clearingCredit,
                'description' => 'Clear verified SSLCommerz collections net of refunds',
            ];

            $journal = $this->ledger->createDraft([
                'entry_date' => $locked->settlement_date->toDateString(),
                'description' => 'SSLCommerz settlement '.$locked->settlement_reference,
                'source' => 'sslcommerz_settlement',
                'reference' => $locked->settlement_reference,
                'location_id' => (int) $locked->location_id,
                'lines' => $journalLines,
            ], $actor);

            $posted = $this->ledger->post($journal, $actor);
            $locked->forceFill([
                'status' => 'reconciled',
                'journal_entry_id' => $posted->id,
                'reconciled_by' => $actor->id,
                'reconciled_at' => now(),
            ])->save();

            return $locked->fresh(['lines', 'bankAccount', 'feeAccount', 'journalEntry', 'location']);
        }, 3);
    }
}
