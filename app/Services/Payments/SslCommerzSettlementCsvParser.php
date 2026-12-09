<?php

namespace App\Services\Payments;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class SslCommerzSettlementCsvParser
{
    private const HEADERS = [
        'type',
        'reference',
        'gross_amount',
        'fee_amount',
        'refund_amount',
        'net_amount',
    ];

    /**
     * @return list<array{type: string, reference: string, gross_amount: string, fee_amount: string, refund_amount: string, net_amount: string}>
     */
    public function parse(UploadedFile $file): array
    {
        $handle = fopen($file->getRealPath(), 'rb');
        if ($handle === false) {
            throw ValidationException::withMessages(['file' => 'The settlement CSV could not be opened.']);
        }

        try {
            $header = fgetcsv($handle, null, ',', '"', '');
            if (! is_array($header)) {
                throw ValidationException::withMessages(['file' => 'The settlement CSV is empty.']);
            }

            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
            $header = array_map(fn ($value): string => strtolower(trim((string) $value)), $header);
            if ($header !== self::HEADERS) {
                throw ValidationException::withMessages([
                    'file' => 'CSV headers must be exactly: '.implode(',', self::HEADERS).'.',
                ]);
            }

            $rows = [];
            $references = [];
            $lineNumber = 1;
            while (($values = fgetcsv($handle, null, ',', '"', '')) !== false) {
                $lineNumber++;
                if ($values === [null] || $values === []) {
                    continue;
                }
                if (count($rows) >= 5000) {
                    throw ValidationException::withMessages(['file' => 'A settlement import cannot contain more than 5,000 rows.']);
                }
                if (count($values) !== count(self::HEADERS)) {
                    throw ValidationException::withMessages(['file' => "CSV line {$lineNumber} has an incorrect number of columns."]);
                }

                $row = array_combine(self::HEADERS, array_map(fn ($value): string => trim((string) $value), $values));
                $type = strtolower($row['type']);
                $reference = $row['reference'];

                if (! in_array($type, ['payment', 'refund'], true)) {
                    throw ValidationException::withMessages(['file' => "CSV line {$lineNumber}: type must be payment or refund."]);
                }
                if ($reference === '' || strlen($reference) > 120 || ! preg_match('/^[A-Za-z0-9._\/-]+$/', $reference)) {
                    throw ValidationException::withMessages(['file' => "CSV line {$lineNumber}: reference is missing or invalid."]);
                }
                if (isset($references[$reference])) {
                    throw ValidationException::withMessages(['file' => "CSV line {$lineNumber}: duplicate reference {$reference}."]);
                }
                $references[$reference] = true;

                $gross = $this->decimal($row['gross_amount'], $lineNumber, 'gross_amount');
                $fee = $this->decimal($row['fee_amount'], $lineNumber, 'fee_amount');
                $refund = $this->decimal($row['refund_amount'], $lineNumber, 'refund_amount');
                $net = $this->decimal($row['net_amount'], $lineNumber, 'net_amount', true);

                if ($type === 'payment') {
                    if (bccomp($gross, '0.00', 2) <= 0 || bccomp($fee, $gross, 2) > 0 || bccomp($refund, '0.00', 2) !== 0) {
                        throw ValidationException::withMessages(['file' => "CSV line {$lineNumber}: payment rows require positive gross, fee not above gross, and zero refund."]);
                    }
                    $expectedNet = bcsub($gross, $fee, 2);
                } else {
                    if (bccomp($gross, '0.00', 2) !== 0 || bccomp($refund, '0.00', 2) <= 0) {
                        throw ValidationException::withMessages(['file' => "CSV line {$lineNumber}: refund rows require zero gross and a positive refund."]);
                    }
                    $expectedNet = bcmul(bcadd($refund, $fee, 2), '-1', 2);
                }

                if (bccomp($net, $expectedNet, 2) !== 0) {
                    throw ValidationException::withMessages(['file' => "CSV line {$lineNumber}: net_amount does not equal gross minus fee minus refund."]);
                }

                $rows[] = [
                    'type' => $type,
                    'reference' => $reference,
                    'gross_amount' => $gross,
                    'fee_amount' => $fee,
                    'refund_amount' => $refund,
                    'net_amount' => $net,
                ];
            }

            if ($rows === []) {
                throw ValidationException::withMessages(['file' => 'The settlement CSV contains no transaction rows.']);
            }

            return $rows;
        } finally {
            fclose($handle);
        }
    }

    private function decimal(string $value, int $line, string $field, bool $signed = false): string
    {
        $pattern = $signed
            ? '/^-?\d{1,12}(?:\.\d{1,2})?$/'
            : '/^\d{1,12}(?:\.\d{1,2})?$/';

        if (! preg_match($pattern, $value)) {
            throw ValidationException::withMessages(['file' => "CSV line {$line}: {$field} must be a valid amount with up to two decimal places."]);
        }

        return bcadd($value, '0', 2);
    }
}
