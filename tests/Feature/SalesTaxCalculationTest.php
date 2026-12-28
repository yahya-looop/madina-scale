<?php

use App\Models\SalesTaxRate;
use App\Services\SalesTaxCalculator;

it('calculates exclusive sales tax after discount and adds it to the payable total', function (): void {
    $rate = new SalesTaxRate([
        'rate_percent' => '10.0000',
        'tax_behavior' => 'exclusive',
    ]);

    $result = app(SalesTaxCalculator::class)->calculateAmount('1000.00', '100.00', $rate);

    expect($result['taxable_amount'])->toBe('900.00')
        ->and($result['tax_amount'])->toBe('90.00')
        ->and($result['total'])->toBe('990.00')
        ->and($result['behavior'])->toBe('exclusive');
});

it('extracts inclusive tax without increasing the displayed total', function (): void {
    $rate = new SalesTaxRate([
        'rate_percent' => '10.0000',
        'tax_behavior' => 'inclusive',
    ]);

    $result = app(SalesTaxCalculator::class)->calculateAmount('1000.00', '0.00', $rate);

    expect($result['taxable_amount'])->toBe('1000.00')
        ->and($result['tax_amount'])->toBe('90.91')
        ->and($result['total'])->toBe('1000.00')
        ->and($result['behavior'])->toBe('inclusive');
});
