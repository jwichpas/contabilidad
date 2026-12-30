<?php

declare(strict_types=1);

namespace App\Services\Payroll;

/**
 * Cálculo asistido de retención mensual de Renta de Quinta Categoría
 * conforme al Art. 53 de la LIR y Art. 40 de su Reglamento (RLIR).
 */
final class FifthCategoryTaxCalculator
{
    /** @var list<array{0: string|null, 1: string}> */
    private const BRACKETS = [
        ['5', '0.08'],
        ['15', '0.14'],
        ['15', '0.17'],
        ['10', '0.20'],
        [null, '0.30'],
    ];

    /**
     * @param array<int, string> $withheldByMonth Retenciones aprobadas de meses previos del ejercicio (1..11 => monto).
     * @return array{
     *     month: int,
     *     uit: string,
     *     projected_annual_gross: string,
     *     deduction_7_uit: string,
     *     net_taxable: string,
     *     annual_tax: string,
     *     credited_withholding: string,
     *     divisor: int,
     *     extraordinary_tax: string,
     *     suggested_monthly: string
     * }
     */
    public function calculate(
        int $month,
        string $uit,
        string $monthlyRemuneration,
        string $priorTaxable = '0.00',
        array $withheldByMonth = [],
        string $extraordinaryCurrent = '0.00',
        bool $includeGratifications = true,
    ): array {
        $remainingMonths = 13 - $month;
        $projectedOrdinary = bcmul($monthlyRemuneration, (string) $remainingMonths, 2);
        $gratificationCount = $includeGratifications
            ? (($month <= 7 ? 1 : 0) + ($month <= 12 ? 1 : 0))
            : 0;
        $projectedGratifications = bcmul($monthlyRemuneration, (string) $gratificationCount, 2);

        $annualGross = bcadd(bcadd($priorTaxable, $projectedOrdinary, 2), $projectedGratifications, 2);
        $deduction = bcmul($uit, '7', 2);
        $netTaxable = bccomp($annualGross, $deduction, 2) > 0
            ? bcsub($annualGross, $deduction, 2)
            : '0.00';

        $annualTax = $this->progressiveTax($netTaxable, $uit);
        [$divisor, $creditThroughMonth] = match (true) {
            $month <= 3 => [12, 0],
            $month === 4 => [9, 3],
            $month <= 7 => [8, 4],
            $month === 8 => [5, 7],
            $month <= 11 => [4, 8],
            default => [1, 11],
        };

        $credited = '0.00';
        for ($m = 1; $m <= $creditThroughMonth; $m++) {
            $credited = bcadd($credited, (string) ($withheldByMonth[$m] ?? '0.00'), 2);
        }

        $remainingTax = bccomp($annualTax, $credited, 2) > 0
            ? bcsub($annualTax, $credited, 2)
            : '0.00';
        $ordinaryMonthly = $divisor === 1
            ? $remainingTax
            : $this->round(bcdiv($remainingTax, (string) $divisor, 6));

        $extraordinaryTax = '0.00';
        if (bccomp($extraordinaryCurrent, '0.00', 2) > 0) {
            $grossWithExtra = bcadd($annualGross, $extraordinaryCurrent, 2);
            $netWithExtra = bccomp($grossWithExtra, $deduction, 2) > 0
                ? bcsub($grossWithExtra, $deduction, 2)
                : '0.00';
            $taxWithExtra = $this->progressiveTax($netWithExtra, $uit);
            $extraordinaryTax = bccomp($taxWithExtra, $annualTax, 2) > 0
                ? bcsub($taxWithExtra, $annualTax, 2)
                : '0.00';
        }

        return [
            'month' => $month,
            'uit' => bcadd($uit, '0', 2),
            'projected_annual_gross' => $annualGross,
            'deduction_7_uit' => $deduction,
            'net_taxable' => $netTaxable,
            'annual_tax' => $annualTax,
            'credited_withholding' => $credited,
            'divisor' => $divisor,
            'extraordinary_tax' => $extraordinaryTax,
            'suggested_monthly' => bcadd($ordinaryMonthly, $extraordinaryTax, 2),
        ];
    }

    public function progressiveTax(string $netTaxable, string $uit): string
    {
        if (bccomp($netTaxable, '0.00', 2) <= 0) {
            return '0.00';
        }

        $remaining = $netTaxable;
        $tax = '0.000000';

        foreach (self::BRACKETS as [$widthUits, $rate]) {
            if (bccomp($remaining, '0.00', 2) <= 0) {
                break;
            }
            if ($widthUits === null) {
                $slice = $remaining;
            } else {
                $cap = bcmul($uit, $widthUits, 2);
                $slice = bccomp($remaining, $cap, 2) > 0 ? $cap : $remaining;
            }
            $tax = bcadd($tax, bcmul($slice, $rate, 6), 6);
            $remaining = bcsub($remaining, $slice, 2);
        }

        return $this->round($tax);
    }

    private function round(string $value): string
    {
        return bcadd($value, '0.005', 2);
    }
}
