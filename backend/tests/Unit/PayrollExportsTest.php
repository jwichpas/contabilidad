<?php

declare(strict_types=1);

use App\Services\Payroll\PayrollExports;

it('exports PDT PLAME .rem with decomposed basic, vacation, family allowance, overtime, AFP, 5th category and EsSalud', function (): void {
    $exporter = new PayrollExports;
    $content = $exporter->plameRem([
        [
            'worker' => ['dni' => '01234567', 'pension' => 'ONP'],
            'attendance' => [
                'overtime_25' => 60,
                'overtime_35' => 60,
                'taxable_extra' => '150.00',
                'nontaxable_extra' => '80.00',
            ],
            'amounts' => [
                'basic' => '3000.00',
                'vacation_pay' => '200.00',
                'family_allowance' => '123.00',
                'overtime' => '52.00',
                'pension' => '432.25',
                'income_tax' => '95.40',
                'other_deductions' => '25.00',
                'essalud' => '299.25',
            ],
        ],
        [
            'worker' => ['dni' => '01234568', 'pension' => 'AFP'],
            'attendance' => [
                'overtime_25' => 0,
                'overtime_35' => 0,
                'taxable_extra' => '0.00',
                'nontaxable_extra' => '0.00',
            ],
            'amounts' => [
                'basic' => '2000.00',
                'vacation_pay' => '0.00',
                'overtime' => '0.00',
                'pension' => '258.40',
                'afp_contribution' => '200.00',
                'afp_insurance' => '27.40',
                'afp_commission' => '31.00',
                'income_tax' => '0.00',
                'other_deductions' => '0.00',
                'essalud' => '180.00',
            ],
        ],
    ]);

    expect($content)
        ->toContain("01|01234567|0121|2800.00|2800.00|\r\n")
        ->toContain("01|01234567|0118|200.00|200.00|\r\n")
        ->toContain("01|01234567|0201|123.00|123.00|\r\n")
        ->toContain("01|01234567|0105|25.00|25.00|\r\n")
        ->toContain("01|01234567|0106|27.00|27.00|\r\n")
        ->toContain("01|01234567|0306|150.00|150.00|\r\n")
        ->toContain("01|01234567|0909|80.00|80.00|\r\n")
        ->toContain("01|01234567|0607|0.00|432.25|\r\n")
        ->toContain("01|01234567|0605|0.00|95.40|\r\n")
        ->toContain("01|01234567|0706|0.00|25.00|\r\n")
        ->toContain("01|01234567|0804|0.00|299.25|\r\n")
        ->toContain("01|01234568|0121|2000.00|2000.00|\r\n")
        ->toContain("01|01234568|0608|0.00|200.00|\r\n")
        ->toContain("01|01234568|0606|0.00|27.40|\r\n")
        ->toContain("01|01234568|0601|0.00|31.00|\r\n")
        ->toContain("01|01234568|0804|0.00|180.00|\r\n");
});
