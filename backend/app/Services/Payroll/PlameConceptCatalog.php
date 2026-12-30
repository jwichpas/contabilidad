<?php

declare(strict_types=1);

namespace App\Services\Payroll;

/**
 * Códigos de la Tabla 22 SUNAT (Ingresos, Tributos y Descuentos) utilizados
 * en la estructura 15 (.rem) del PDT PLAME.
 */
final class PlameConceptCatalog
{
    public const BASIC_SALARY = '0121';
    public const VACATION_PAY = '0118';
    public const OVERTIME_25 = '0105';
    public const OVERTIME_35 = '0106';
    public const FAMILY_ALLOWANCE = '0201';
    public const TAXABLE_EXTRA = '0306';
    public const NONTAXABLE_EXTRA = '0909';

    public const SPP_COMMISSION = '0601';
    public const FIFTH_CATEGORY_TAX = '0605';
    public const SPP_INSURANCE = '0606';
    public const ONP_CONTRIBUTION = '0607';
    public const SPP_CONTRIBUTION = '0608';
    public const OTHER_DEDUCTIONS = '0706';
    public const ESSALUD_EMPLOYER = '0804';
}
