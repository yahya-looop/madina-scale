<?php

namespace App\Services\Couriers;

use App\Models\CourierCodSettlement;
use App\Models\CourierCodSettlementLine;
use App\Models\SalesOrderShipment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class CourierCodSettlementImportService
{
    /**
     * Required CSV columns: tracking_code,gross_cod,delivery_charge,cod_fee,return_charge,adjustment,net_payable
     * @return array{settlement: CourierCodSettlement, imported_rows: int, matched_rows: int, unmatched_rows: int}
     */
    public function importSteadfast(UploadedFile $file, array $batch, int $actorId): array
    {
        $handle = fopen($file->getRealPath(), 'rb');
        if ($handle === false) {
            throw new RuntimeException('Unable to read the uploaded courier statement.');
        }

        try {
            $headers = fgetcsv($handle, 0, ',', '"', '');
            if (! is_array($headers)) {
                throw ValidationException::withMessages(['statement' => 'The CSV file is empty.']);
            }
            $headers = array_map(static fn ($value): string => strtolower(trim(ltrim((string) $value, "\xEF\xBB\xBF"))), $headers);
            $required = ['tracking_code', 'gross_cod', 'delivery_charge', 'cod_fee', 'return_charge', 'adjustment', 'net_payable'];
            if (array_diff($required, $headers) !== []) {
                throw ValidationException::withMessages(['statement' => 'CSV headers must include: '.implode(', ', $required).'.']);
            }
            $indexes = array_flip($headers);
            $rows = [];
            $seen = [];
            $lineNumber = 1;
            while (($columns = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                $lineNumber++;
                if ($columns === [null] || $columns === []) {
                    continue;
                }
                $row = [];
                foreach ($required as $key) {
                    $row[$key] = trim((string) ($columns[$indexes[$key]] ?? ''));
                }
                $row['invoice_reference'] = isset($indexes['invoice_reference']) ? trim((string) ($columns[$indexes['invoice_reference']] ?? '')) : null;
                if ($row['tracking_code'] === '') {
                    throw ValidationException::withMessages(['statement' => "Tracking code is missing on CSV row {$lineNumber}."]);
                }
                foreach (['gross_cod', 'delivery_charge', 'cod_fee', 'return_charge', 'adjustment', 'net_payable'] as $amount) {
                    if ($row[$amount] === '' || ! is_numeric($row[$amount]) || ! is_finite((float) $row[$amount])) {
                        throw ValidationException::withMessages(['statement' => "Invalid {$amount} on CSV row {$lineNumber}."]);
                    }
                    if (in_array($amount, ['gross_cod', 'delivery_charge', 'cod_fee', 'return_charge'], true) && (float) $row[$amount] < 0) {
                        throw ValidationException::withMessages(['statement' => "{$amount} cannot be negative on CSV row {$lineNumber}."]);
                    }
                    $row[$amount] = number_format((float) $row[$amount], 2, '.', '');
                }
                $expected = (float) $row['gross_cod'] - (float) $row['delivery_charge'] - (float) $row['cod_fee'] - (float) $row['return_charge'] + (float) $row['adjustment'];
                if (abs($expected - (float) $row['net_payable']) > 0.01) {
                    throw ValidationException::withMessages(['statement' => "Net payable does not reconcile with gross and deductions on CSV row {$lineNumber}."]);
                }
                $key = strtoupper($row['tracking_code']);
                if (isset($seen[$key])) {
                    throw ValidationException::withMessages(['statement' => "Duplicate tracking code {$row['tracking_code']} appears in the CSV."]);
                }
                $seen[$key] = true;
                $rows[] = $row;
                if (count($rows) > 10000) {
                    throw ValidationException::withMessages(['statement' => 'A single courier statement may contain at most 10,000 rows.']);
                }
            }
        } finally {
            fclose($handle);
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['statement' => 'The CSV contains no settlement rows.']);
        }

        return DB::transaction(function () use ($rows, $batch, $actorId): array {
            if (CourierCodSettlement::query()->where('provider', 'steadfast')->where('statement_reference', $batch['statement_reference'])->exists()) {
                throw ValidationException::withMessages(['statement_reference' => 'This courier statement reference has already been imported.']);
            }
            $settlement = CourierCodSettlement::query()->create([
                'provider' => 'steadfast',
                'statement_reference' => $batch['statement_reference'],
                'payout_reference' => $batch['payout_reference'] ?? null,
                'payout_date' => $batch['payout_date'] ?? null,
                'currency' => 'BDT', 'status' => 'imported', 'imported_by' => $actorId,
                'notes' => $batch['notes'] ?? null,
            ]);
            $totals = ['gross_cod' => 0.0, 'delivery_charges' => 0.0, 'cod_fees' => 0.0, 'return_charges' => 0.0, 'adjustments' => 0.0, 'net_payable' => 0.0];
            $matched = 0;
            foreach ($rows as $row) {
                $shipment = SalesOrderShipment::query()->where('provider', 'steadfast')->where('tracking_code', $row['tracking_code'])->first();
                $alreadyInStatement = $shipment && CourierCodSettlementLine::query()
                    ->where('sales_order_shipment_id', $shipment->id)->exists();
                $expectedCod = $shipment ? (float) $shipment->cod_amount : null;
                $codVariance = $expectedCod === null ? null : round((float) $row['gross_cod'] - $expectedCod, 2);
                $amountMatches = $codVariance !== null && abs($codVariance) <= 0.01;
                $matchStatus = ! $shipment ? 'unmatched' : ($alreadyInStatement ? 'duplicate' : ($amountMatches ? 'matched' : 'amount_mismatch'));
                $hash = hash('sha256', json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
                CourierCodSettlementLine::query()->create([
                    'courier_cod_settlement_id' => $settlement->id,
                    'sales_order_shipment_id' => $shipment && ! $alreadyInStatement ? $shipment->id : null,
                    'tracking_code' => $row['tracking_code'],
                    'invoice_reference' => $row['invoice_reference'],
                    'gross_cod' => $row['gross_cod'], 'delivery_charge' => $row['delivery_charge'],
                    'cod_fee' => $row['cod_fee'], 'return_charge' => $row['return_charge'],
                    'adjustment' => $row['adjustment'], 'net_payable' => $row['net_payable'],
                    'match_status' => $matchStatus, 'row_hash' => $hash,
                    'metadata' => [
                        'provider_statement_row' => true,
                        'expected_cod' => $expectedCod === null ? null : number_format($expectedCod, 2, '.', ''),
                        'cod_variance' => $codVariance === null ? null : number_format($codVariance, 2, '.', ''),
                        'cod_amount_matches_order_snapshot' => $amountMatches,
                    ],
                ]);
                if ($matchStatus === 'matched') {
                    $matched++;
                }
                $totals['gross_cod'] += (float) $row['gross_cod'];
                $totals['delivery_charges'] += (float) $row['delivery_charge'];
                $totals['cod_fees'] += (float) $row['cod_fee'];
                $totals['return_charges'] += (float) $row['return_charge'];
                $totals['adjustments'] += (float) $row['adjustment'];
                $totals['net_payable'] += (float) $row['net_payable'];
            }
            $settlement->update(array_map(static fn ($v) => number_format($v, 2, '.', ''), $totals));

            return [
                'settlement' => $settlement->fresh(), 'imported_rows' => count($rows),
                'matched_rows' => $matched, 'unmatched_rows' => count($rows) - $matched,
            ];
        });
    }
}
