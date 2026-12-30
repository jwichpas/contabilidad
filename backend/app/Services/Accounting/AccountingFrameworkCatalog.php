<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use Illuminate\Validation\ValidationException;

/**
 * Motor normativo F7.0 de selección y reglas de marco contable financiero peruano
 * (NIIF Completas, NIIF para las PYMES 2015/2025, NPIF Perú) independiente del régimen tributario.
 */
final class AccountingFrameworkCatalog
{
    public const FRAMEWORKS = [
        'NIIF_COMPLETAS' => [
            'name' => 'NIIF Completas',
            'authority' => 'IASB / Consejo Normativo de Contabilidad (CNC)',
            'editions' => [
                '2024' => ['label' => 'NIIF Completas (NIC 1 vigente)', 'effective_from' => '2024-01-01', 'supports_niif_18' => false],
                '2027_NIIF18' => ['label' => 'NIIF Completas con NIIF 18 (Res. CNC 003-2024-EF/30)', 'effective_from' => '2027-01-01', 'supports_niif_18' => true],
            ],
            'capabilities' => [
                'statement_presentation' => 'NIC_1_OR_NIIF_18',
                'financial_instruments' => 'NIIF_9',
                'borrowing_costs' => 'NIC_23_CAPITALIZABLE',
                'ppe_standard' => 'NIC_16',
                'leases_standard' => 'NIIF_16',
                'deferred_tax_standard' => 'NIC_12',
            ],
        ],
        'NIIF_PYMES' => [
            'name' => 'NIIF para las PYMES',
            'authority' => 'IASB / Consejo Normativo de Contabilidad (CNC)',
            'editions' => [
                '2015' => ['label' => 'Segunda edición 2015 (vigente)', 'effective_from' => '2017-01-01', 'supports_niif_18' => false],
                '2025' => ['label' => 'Tercera edición 2025 (vigencia IASB 2027, adopción anticipada sujeta a CNC)', 'effective_from' => '2027-01-01', 'supports_niif_18' => false],
            ],
            'capabilities' => [
                'statement_presentation' => 'SECCION_3_A_8',
                'financial_instruments' => 'SECCION_11',
                'borrowing_costs' => 'SECCION_25_GASTO',
                'ppe_standard' => 'SECCION_17',
                'leases_standard' => 'SECCION_20',
                'deferred_tax_standard' => 'SECCION_29',
            ],
        ],
        'NPIF_PERU' => [
            'name' => 'NPIF para Microempresas (Perú)',
            'authority' => 'Consejo Normativo de Contabilidad · Res. CNC 001-2024-EF/30',
            'editions' => [
                '2025' => ['label' => 'NPIF Perú (vigente desde 01/01/2025)', 'effective_from' => '2025-01-01', 'supports_niif_18' => false],
            ],
            'capabilities' => [
                'statement_presentation' => 'NPIF_SIMPLIFICADO',
                'financial_instruments' => 'NPIF_SIMPLIFICADO',
                'borrowing_costs' => 'NPIF_GASTO',
                'ppe_standard' => 'NPIF_COSTO',
                'leases_standard' => 'NPIF_SIMPLIFICADO',
                'deferred_tax_standard' => 'NO_APLICA_DIFERIDO',
            ],
        ],
    ];

    /**
     * Evalúa una recomendación orientativa con base legal CNC (el contador siempre decide y sustenta).
     *
     * @return array<string, mixed>
     */
    public function recommend(
        int $fiscalYear,
        string $annualRevenueUit,
        bool $hasPublicAccountability,
        bool $isEligibleSubsidiary = false,
    ): array {
        if ($hasPublicAccountability) {
            return [
                'recommended_framework' => 'NIIF_COMPLETAS',
                'recommended_edition' => $fiscalYear >= 2027 ? '2027_NIIF18' : '2024',
                'basis' => 'Entidad con obligación pública de rendir cuentas: corresponde NIIF Completas (no elegible para NIIF PYMES ni NPIF).',
                'niif_19_eligible' => false,
            ];
        }

        if ($fiscalYear >= 2025 && bccomp($annualRevenueUit, '150.00', 2) <= 0) {
            return [
                'recommended_framework' => 'NPIF_PERU',
                'recommended_edition' => '2025',
                'basis' => 'Ingresos anuales hasta 150 UIT desde 2025: elegible para NPIF Perú (Res. CNC 001-2024-EF/30), con opción voluntaria de NIIF para las PYMES o NIIF Completas.',
                'niif_19_eligible' => $isEligibleSubsidiary,
            ];
        }

        if (bccomp($annualRevenueUit, '2300.00', 2) <= 0) {
            return [
                'recommended_framework' => 'NIIF_PYMES',
                'recommended_edition' => $fiscalYear >= 2027 ? '2025' : '2015',
                'basis' => 'Entidad sin obligación pública de rendir cuentas dentro del tramo de referencia PYMES (hasta 2,300 UIT): elegible para NIIF para las PYMES o adopción voluntaria de NIIF Completas.',
                'niif_19_eligible' => $isEligibleSubsidiary,
            ];
        }

        return [
            'recommended_framework' => 'NIIF_COMPLETAS',
            'recommended_edition' => $fiscalYear >= 2027 ? '2027_NIIF18' : '2024',
            'basis' => 'Ingresos anuales superiores a 2,300 UIT: corresponde NIIF Completas conforme a resoluciones vigentes del CNC.',
            'niif_19_eligible' => $isEligibleSubsidiary,
        ];
    }

    /**
     * Valida la coherencia normativa de una selección antes de persistirla.
     *
     * @return array<string, mixed>
     */
    public function validateSelection(
        int $fiscalYear,
        string $frameworkCode,
        string $editionCode,
        bool $earlyAdoption,
        bool $niif18Enabled,
        bool $niif19Enabled,
        bool $hasPublicAccountability,
        bool $isEligibleSubsidiary,
    ): array {
        $framework = self::FRAMEWORKS[$frameworkCode] ?? null;
        if ($framework === null) {
            throw ValidationException::withMessages(['framework_code' => 'Marco contable no reconocido.']);
        }
        $edition = $framework['editions'][$editionCode] ?? null;
        if ($edition === null) {
            throw ValidationException::withMessages(['edition_code' => 'Edición no válida para el marco seleccionado.']);
        }
        if ($hasPublicAccountability && $frameworkCode !== 'NIIF_COMPLETAS') {
            throw ValidationException::withMessages(['framework_code' => 'Una entidad con obligación pública de rendir cuentas debe aplicar NIIF Completas.']);
        }
        $effectiveYear = (int) substr($edition['effective_from'], 0, 4);
        if ($fiscalYear < $effectiveYear && ! $earlyAdoption) {
            throw ValidationException::withMessages([
                'early_adoption' => "La edición {$editionCode} entra en vigencia en {$effectiveYear}; marque adopción anticipada con sustento normativo.",
            ]);
        }
        if ($niif18Enabled && ($frameworkCode !== 'NIIF_COMPLETAS' || ! $edition['supports_niif_18'])) {
            throw ValidationException::withMessages([
                'niif_18_enabled' => 'NIIF 18 solo aplica bajo NIIF Completas (edición 2027_NIIF18) y nunca sobre NIIF PYMES ni NPIF.',
            ]);
        }
        if ($niif19Enabled && ($frameworkCode !== 'NIIF_COMPLETAS' || ! $isEligibleSubsidiary || $hasPublicAccountability)) {
            throw ValidationException::withMessages([
                'niif_19_enabled' => 'NIIF 19 solo aplica a subsidiarias elegibles sin obligación pública de rendir cuentas que reporten bajo NIIF Completas.',
            ]);
        }

        return [
            'framework_name' => $framework['name'],
            'edition_label' => $edition['label'],
            'authority' => $framework['authority'],
            'capabilities' => $framework['capabilities'] + [
                'niif_18_presentation' => $niif18Enabled,
                'niif_19_reduced_disclosures' => $niif19Enabled,
            ],
        ];
    }
}
