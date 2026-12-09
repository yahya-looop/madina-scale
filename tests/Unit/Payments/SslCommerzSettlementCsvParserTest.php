
<?php

use App\Services\Payments\SslCommerzSettlementCsvParser;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

uses(Tests\TestCase::class);

beforeEach(function (): void {
    $this->parser = new SslCommerzSettlementCsvParser();
});

it('parses payment and refund rows with exact net calculations', function (): void {
    $csv = implode("\n", [
        'type,reference,gross_amount,fee_amount,refund_amount,net_amount',
        'payment,MS20261209ABC,1000.00,25.00,0.00,975.00',
        'refund,MSRF20261209XYZ,0.00,0.00,100.00,-100.00',
    ]);

    $file = UploadedFile::fake()->createWithContent(
        'ssl-settlement.csv',
        $csv
    );

    $rows = $this->parser->parse($file);

    expect($rows)->toHaveCount(2)
        ->and($rows[0]['type'])->toBe('payment')
        ->and($rows[0]['net_amount'])->toBe('975.00')
        ->and($rows[1]['type'])->toBe('refund')
        ->and($rows[1]['net_amount'])->toBe('-100.00');
});

it('includes a refund processing fee in the negative settlement net', function (): void {
    $csv = implode("\n", [
        'type,reference,gross_amount,fee_amount,refund_amount,net_amount',
        'refund,MSRF-FEE,0.00,5.00,100.00,-105.00',
    ]);

    $file = UploadedFile::fake()->createWithContent(
        'ssl-settlement.csv',
        $csv
    );

    $rows = $this->parser->parse($file);

    expect($rows[0]['fee_amount'])->toBe('5.00')
        ->and($rows[0]['net_amount'])->toBe('-105.00');
});

it('rejects a statement with unexpected headers', function (): void {
    $file = UploadedFile::fake()->createWithContent(
        'ssl-settlement.csv',
        "transaction_id,amount\nMS123,100.00"
    );

    expect(fn () => $this->parser->parse($file))
        ->toThrow(ValidationException::class);
});

it('rejects duplicate statement references', function (): void {
    $csv = implode("\n", [
        'type,reference,gross_amount,fee_amount,refund_amount,net_amount',
        'payment,MS-DUP,100.00,2.00,0.00,98.00',
        'payment,MS-DUP,100.00,2.00,0.00,98.00',
    ]);

    $file = UploadedFile::fake()->createWithContent(
        'ssl-settlement.csv',
        $csv
    );

    expect(fn () => $this->parser->parse($file))
        ->toThrow(ValidationException::class);
});

it('rejects a row whose net amount does not match its gross, fee and refund values', function (): void {
    $csv = implode("\n", [
        'type,reference,gross_amount,fee_amount,refund_amount,net_amount',
        'payment,MS-NET,100.00,2.00,0.00,99.00',
    ]);

    $file = UploadedFile::fake()->createWithContent(
        'ssl-settlement.csv',
        $csv
    );

    expect(fn () => $this->parser->parse($file))
        ->toThrow(ValidationException::class);
});

it('rejects malformed and negative gross or fee values', function (): void {
    $csv = implode("\n", [
        'type,reference,gross_amount,fee_amount,refund_amount,net_amount',
        'payment,MS-BAD,-100.00,2.00,0.00,-102.00',
    ]);

    $file = UploadedFile::fake()->createWithContent(
        'ssl-settlement.csv',
        $csv
    );

    expect(fn () => $this->parser->parse($file))
        ->toThrow(ValidationException::class);
});
