<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use Illuminate\Validation\ValidationException;

final class PayrollExports
{
    public function plame(array $lines): string
    {
        $out = [];
        foreach ($lines as $row) {
            $regular = (int) $row['attendance']['ordinary_minutes'];
            $extra = (int) $row['attendance']['overtime_25'] + (int) $row['attendance']['overtime_35'];
            if ($regular > 21659 || $extra > 21659) {
                throw ValidationException::withMessages(['export' => 'Las horas superan el máximo de la estructura .jor.']);
            }
            $worker = $row['worker'];
            $out[] = implode('|', ['01', $worker['dni'], intdiv($regular, 60), $regular % 60, intdiv($extra, 60), $extra % 60]).'|';
        }

        return implode("\r\n", $out)."\r\n";
    }

    /**
     * Estructura 15 del PDT PLAME (.rem):
     * TipoDoc|NumDoc|CodigoConcepto|MontoDevengado|MontoPagado|
     */
    public function plameRem(array $lines): string
    {
        $out = [];
        foreach ($lines as $row) {
            $worker = $row['worker'];
            $amounts = $row['amounts'];
            $attendance = $row['attendance'];
            $dni = $worker['dni'];

            $basic = bcadd((string) ($amounts['basic'] ?? '0'), '0', 2);
            $family = bcadd((string) ($amounts['family_allowance'] ?? '0'), '0', 2);
            $vacation = bcadd((string) ($amounts['vacation_pay'] ?? '0'), '0', 2);
            $ordinaryPool = bcsub(bcadd($basic, $family, 2), $vacation, 2);
            if (bccomp($ordinaryPool, '0.00', 2) < 0) {
                $ordinaryPool = '0.00';
            }
            $familyLine = bccomp($ordinaryPool, $family, 2) >= 0 ? $family : $ordinaryPool;
            $basicLine = bcsub($ordinaryPool, $familyLine, 2);

            $this->appendRemLine($out, $dni, PlameConceptCatalog::BASIC_SALARY, $basicLine, $basicLine);
            $this->appendRemLine($out, $dni, PlameConceptCatalog::VACATION_PAY, $vacation, $vacation);
            $this->appendRemLine($out, $dni, PlameConceptCatalog::FAMILY_ALLOWANCE, $familyLine, $familyLine);

            [$overtime25, $overtime35] = $this->splitOvertime(
                bcadd((string) ($amounts['overtime'] ?? '0'), '0', 2),
                (int) ($attendance['overtime_25'] ?? 0),
                (int) ($attendance['overtime_35'] ?? 0),
            );
            $this->appendRemLine($out, $dni, PlameConceptCatalog::OVERTIME_25, $overtime25, $overtime25);
            $this->appendRemLine($out, $dni, PlameConceptCatalog::OVERTIME_35, $overtime35, $overtime35);

            $taxableExtra = bcadd((string) ($attendance['taxable_extra'] ?? '0'), '0', 2);
            $nontaxableExtra = bcadd((string) ($attendance['nontaxable_extra'] ?? '0'), '0', 2);
            $this->appendRemLine($out, $dni, PlameConceptCatalog::TAXABLE_EXTRA, $taxableExtra, $taxableExtra);
            $this->appendRemLine($out, $dni, PlameConceptCatalog::NONTAXABLE_EXTRA, $nontaxableExtra, $nontaxableExtra);

            if ($worker['pension'] === 'ONP') {
                $this->appendRemLine($out, $dni, PlameConceptCatalog::ONP_CONTRIBUTION, '0.00', bcadd((string) ($amounts['pension'] ?? '0'), '0', 2));
            } elseif (isset($amounts['afp_contribution'])) {
                $this->appendRemLine($out, $dni, PlameConceptCatalog::SPP_CONTRIBUTION, '0.00', bcadd((string) $amounts['afp_contribution'], '0', 2));
                $this->appendRemLine($out, $dni, PlameConceptCatalog::SPP_INSURANCE, '0.00', bcadd((string) ($amounts['afp_insurance'] ?? '0'), '0', 2));
                $this->appendRemLine($out, $dni, PlameConceptCatalog::SPP_COMMISSION, '0.00', bcadd((string) ($amounts['afp_commission'] ?? '0'), '0', 2));
            } else {
                $this->appendRemLine($out, $dni, PlameConceptCatalog::SPP_CONTRIBUTION, '0.00', bcadd((string) ($amounts['pension'] ?? '0'), '0', 2));
            }

            $this->appendRemLine($out, $dni, PlameConceptCatalog::FIFTH_CATEGORY_TAX, '0.00', bcadd((string) ($amounts['income_tax'] ?? '0'), '0', 2));
            $this->appendRemLine($out, $dni, PlameConceptCatalog::OTHER_DEDUCTIONS, '0.00', bcadd((string) ($amounts['other_deductions'] ?? '0'), '0', 2));
            $this->appendRemLine($out, $dni, PlameConceptCatalog::ESSALUD_EMPLOYER, '0.00', bcadd((string) ($amounts['essalud'] ?? '0'), '0', 2));
        }

        if ($out === []) {
            throw ValidationException::withMessages(['export' => 'No hay importes exportables para la estructura .rem en el periodo.']);
        }

        return implode("\r\n", $out)."\r\n";
    }

    public function afp(array $lines, string $month): string
    {
        $out = [];
        foreach ($lines as $row) {
            $worker = $row['worker'];
            if ($worker['pension'] !== 'AFP') {
                continue;
            }
            $amount = $row['amounts']['pensionable'];
            if (bccomp($amount, '0', 2) <= 0 || bccomp($amount, '9999999.99', 2) > 0) {
                throw ValidationException::withMessages(['export' => 'AFPnet requiere revisar la remuneración asegurable o la excepción de aporte de '.$worker['code'].'.']);
            }
            $out[] = str_pad((string) (count($out) + 1), 5, '0', STR_PAD_LEFT)
                . $this->fixed($worker['cuspp'], 12).'0'.$this->fixed($worker['dni'], 20)
                . $this->fixed($worker['surname'], 20).$this->fixed($worker['second_surname'] ?? '', 20)
                . $this->fixed($worker['given_names'], 20).'S'
                . (str_starts_with($worker['hired_on'], $month) ? 'S' : 'N')
                . (str_starts_with($worker['ended_on'] ?? '', $month) ? 'S' : 'N').' '
                . str_pad(str_replace('.', '', $amount), 9, '0', STR_PAD_LEFT).str_repeat('0', 27)
                . 'N'.$this->fixed($worker['afp'], 2);
        }
        if ($out === []) {
            throw ValidationException::withMessages(['export' => 'No hay trabajadores afiliados al SPP en el periodo.']);
        }

        return implode("\r\n", $out)."\r\n";
    }

    private function appendRemLine(array &$out, string $dni, string $code, string $accrued, string $paid): void
    {
        if (bccomp($accrued, '0.00', 2) <= 0 && bccomp($paid, '0.00', 2) <= 0) {
            return;
        }
        if (bccomp($accrued, '99999999.99', 2) > 0 || bccomp($paid, '99999999.99', 2) > 0) {
            throw ValidationException::withMessages(['export' => 'Un importe supera el límite permitido en la estructura .rem.']);
        }
        $out[] = implode('|', ['01', $dni, $code, $accrued, $paid]).'|';
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function splitOvertime(string $overtime, int $minutes25, int $minutes35): array
    {
        if (bccomp($overtime, '0.00', 2) <= 0) {
            return ['0.00', '0.00'];
        }
        if ($minutes35 <= 0) {
            return [$overtime, '0.00'];
        }
        if ($minutes25 <= 0) {
            return ['0.00', $overtime];
        }
        $weight25 = bcmul((string) $minutes25, '1.25', 4);
        $weight35 = bcmul((string) $minutes35, '1.35', 4);
        $totalWeight = bcadd($weight25, $weight35, 4);
        $part25 = bcadd(bcdiv(bcmul($overtime, $weight25, 8), $totalWeight, 6), '0.005', 2);

        return [$part25, bcsub($overtime, $part25, 2)];
    }

    private function fixed(string $value, int $width): string
    {
        $encoded = mb_convert_encoding(mb_strtoupper($value, 'UTF-8'), 'Windows-1252', 'UTF-8');
        if (strlen($encoded) > $width || str_contains($encoded, '?') || preg_match('/[\x00-\x1f\x7f]/', $encoded)) {
            throw ValidationException::withMessages(['export' => 'Revise la longitud o caracteres de los datos de identidad en AFPnet.']);
        }

        return str_pad($encoded, $width);
    }
}
