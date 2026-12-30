<?php

declare(strict_types=1);

use App\Services\Payroll\FifthCategoryTaxCalculator;

it('returns zero withholding when projected annual income does not exceed 7 UIT', function (): void {
    $calc = new FifthCategoryTaxCalculator;
    // 2500 * 14 = 35,000 <= 7 * 5500 (38,500)
    $result = $calc->calculate(1, '5500.00', '2500.00');

    expect($result['projected_annual_gross'])->toBe('35000.00')
        ->and($result['deduction_7_uit'])->toBe('38500.00')
        ->and($result['net_taxable'])->toBe('0.00')
        ->and($result['annual_tax'])->toBe('0.00')
        ->and($result['suggested_monthly'])->toBe('0.00');
});

it('applies progressive brackets and Art. 40 RLIR divisors across the year', function (): void {
    $calc = new FifthCategoryTaxCalculator;
    // UIT = 5500; 7 UIT = 38500; 5 UIT = 27500
    // Salary 5000 * 14 = 70000 -> net = 31500 -> 27500*8% (2200) + 4000*14% (560) = 2760.00
    $jan = $calc->calculate(1, '5500.00', '5000.00');
    expect($jan['annual_tax'])->toBe('2760.00')
        ->and($jan['divisor'])->toBe(12)
        ->and($jan['suggested_monthly'])->toBe('230.00');

    // April: prior Jan-Mar = 15000, withheld Jan-Mar = 230*3 = 690 -> (2760 - 690) / 9 = 230.00
    $apr = $calc->calculate(4, '5500.00', '5000.00', '15000.00', [1 => '230.00', 2 => '230.00', 3 => '230.00']);
    expect($apr['credited_withholding'])->toBe('690.00')
        ->and($apr['divisor'])->toBe(9)
        ->and($apr['suggested_monthly'])->toBe('230.00');

    // December regularization: prior Jan-Nov (11*5000 + Jul grat 5000 = 60000), withheld 11*230 = 2530 -> 2760 - 2530 = 230.00
    $withheld = array_fill(1, 11, '230.00');
    $dec = $calc->calculate(12, '5500.00', '5000.00', '60000.00', $withheld);
    expect($dec['divisor'])->toBe(1)
        ->and($dec['credited_withholding'])->toBe('2530.00')
        ->and($dec['suggested_monthly'])->toBe('230.00');
});

it('computes all five progressive brackets and extraordinary current-month income', function (): void {
    $calc = new FifthCategoryTaxCalculator;
    // Net taxable = 50 UIT * 5000 = 250,000
    // 5 UIT (25000)*8% = 2000; 15 UIT (75000)*14% = 10500; 15 UIT (75000)*17% = 12750; 10 UIT (50000)*20% = 10000; 5 UIT (25000)*30% = 7500 -> Total 42750.00
    expect($calc->progressiveTax('250000.00', '5000.00'))->toBe('42750.00');

    // Extraordinary bonus 2000 in January when already in 14% bracket: +280.00 added directly to January withholding
    $janExtra = $calc->calculate(1, '5500.00', '5000.00', '0.00', [], '2000.00');
    expect($janExtra['extraordinary_tax'])->toBe('280.00')
        ->and($janExtra['suggested_monthly'])->toBe('510.00');
});
