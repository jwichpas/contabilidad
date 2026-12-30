<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use Illuminate\Validation\ValidationException;

/**
 * Motor fiscal preliminar de determinación de IGV local, SFE y SFMB (Art. 33–35 TUO IGV, DS 126-94-EF).
 * Separa estrictamente crédito fiscal local arrastrable, SFE, SFMB determinado, límite de exportaciones,
 * reservas por solicitudes y compensaciones/cobros reales sin generar asientos automáticos de caja.
 */
final class SfmbDeterminationCalculator
{
    public const VERSION = 'SFMB-PE-2026.1';

    /**
     * @param array<string, mixed> $inputs
     * @param list<array<string, mixed>> $applications
     * @return array<string, mixed>
     */
    public function calculate(array $inputs, array $applications = []): array
    {
        $rate = bcadd((string) ($inputs['igv_rate'] ?? '18.00'), '0', 2);
        $igvLocal = bcadd((string) $inputs['igv_bruto_local'], '0', 2);
        $creditCurrent = bcadd((string) $inputs['credit_eligible_current'], '0', 2);
        $priorCarry = bcadd((string) ($inputs['prior_sfe_carryover'] ?? '0'), '0', 2);
        $priorUnusedLimit = bcadd((string) ($inputs['prior_unused_limit'] ?? '0'), '0', 2);
        $exportGoods = bcadd((string) ($inputs['export_goods_fob'] ?? '0'), '0', 2);
        $exportServices = bcadd((string) ($inputs['export_services_amount'] ?? '0'), '0', 2);
        $serviceVerified = (bool) ($inputs['service_registry_verified'] ?? true);

        $totalCredit = bcadd($creditCurrent, $priorCarry, 2);
        $totalExports = bcadd($exportGoods, $exportServices, 2);
        $appliedToLocal = $this->min($totalCredit, $igvLocal);
        $igvToPay = $this->positive(bcsub($igvLocal, $totalCredit, 2));
        $excessCredit = $this->positive(bcsub($totalCredit, $igvLocal, 2));

        $activeApplications = array_values(array_filter(
            $applications,
            static fn (array $app): bool => ($app['status'] ?? '') !== 'ANULADO',
        ));
        $reservedOrApplied = array_reduce(
            $activeApplications,
            static fn (string $sum, array $app): string => bcadd($sum, bcadd((string) $app['amount'], '0', 2), 2),
            '0.00',
        );

        // Regla jurídica: sin exportaciones computables ni límite previo arrastrado, el exceso es crédito fiscal local arrastrable (nunca SFMB).
        $hasExportBasis = bccomp($totalExports, '0.00', 2) > 0 || bccomp($priorUnusedLimit, '0.00', 2) > 0;
        if (! $hasExportBasis) {
            if (bccomp($reservedOrApplied, '0.00', 2) > 0) {
                throw ValidationException::withMessages([
                    'applications' => 'No corresponde solicitar devolución ni compensación SFMB sin exportaciones computables ni límite disponible.',
                ]);
            }

            return [
                'rule_version' => self::VERSION,
                'regime_mode' => 'LOCAL_ONLY',
                'review_status' => 'READY',
                'total_credit_available' => $totalCredit,
                'applied_to_local_igv' => $appliedToLocal,
                'igv_to_pay' => $igvToPay,
                'igv_credito_arrastrable' => $excessCredit,
                'total_computable_exports' => '0.00',
                'sfmb_determinado' => '0.00',
                'limit_base' => '0.00',
                'limit_adjusted' => '0.00',
                'sfmb_dentro_limite' => '0.00',
                'sfmb_reserved_or_applied' => '0.00',
                'sfmb_solicitado' => '0.00',
                'sfmb_aprobado' => '0.00',
                'sfmb_compensado' => '0.00',
                'sfmb_cobrado' => '0.00',
                'sfmb_available_to_apply' => '0.00',
                'sfe_arrastrado' => '0.00',
                'unused_limit_carryover' => '0.00',
            ];
        }

        $reviewStatus = bccomp($exportServices, '0.00', 2) > 0 && ! $serviceVerified
            ? 'PENDING_SERVICE_REGISTRY_REVIEW'
            : 'READY';
        $regimeMode = bccomp($igvLocal, '0.00', 2) > 0 ? 'MIXED_EXPORTER' : 'PURE_EXPORTER';

        $limitBase = $this->round(bcdiv(bcmul($totalExports, $rate, 6), '100', 6));
        $limitAdjusted = bcadd($limitBase, $priorUnusedLimit, 2);
        $sfmbWithinLimit = $this->min($excessCredit, $limitAdjusted);

        if (bccomp($reservedOrApplied, $sfmbWithinLimit, 2) > 0) {
            throw ValidationException::withMessages([
                'applications' => 'Las solicitudes y compensaciones (S/ '.$reservedOrApplied.') superan el SFMB dentro del límite (S/ '.$sfmbWithinLimit.').',
            ]);
        }

        $solicitado = '0.00';
        $aprobado = '0.00';
        $compensado = '0.00';
        $cobrado = '0.00';
        foreach ($activeApplications as $app) {
            $amt = bcadd((string) $app['amount'], '0', 2);
            $status = (string) $app['status'];
            $type = (string) $app['type'];
            if (in_array($status, ['BORRADOR', 'ENVIADO', 'OBSERVADO'], true)) {
                $solicitado = bcadd($solicitado, $amt, 2);
            }
            if ($status === 'APROBADO') {
                $aprobado = bcadd($aprobado, $amt, 2);
            }
            if (str_starts_with($type, 'COMPENSACION_') && in_array($status, ['APROBADO', 'COBRADO'], true)) {
                $compensado = bcadd($compensado, $amt, 2);
            }
            if ($type === 'DEVOLUCION' && $status === 'COBRADO') {
                $cobrado = bcadd($cobrado, $amt, 2);
            }
        }

        return [
            'rule_version' => self::VERSION,
            'regime_mode' => $regimeMode,
            'review_status' => $reviewStatus,
            'total_credit_available' => $totalCredit,
            'applied_to_local_igv' => $appliedToLocal,
            'igv_to_pay' => $igvToPay,
            'igv_credito_arrastrable' => '0.00',
            'total_computable_exports' => $totalExports,
            'sfmb_determinado' => $excessCredit,
            'limit_base' => $limitBase,
            'limit_adjusted' => $limitAdjusted,
            'sfmb_dentro_limite' => $sfmbWithinLimit,
            'sfmb_reserved_or_applied' => $reservedOrApplied,
            'sfmb_solicitado' => $solicitado,
            'sfmb_aprobado' => $aprobado,
            'sfmb_compensado' => $compensado,
            'sfmb_cobrado' => $cobrado,
            'sfmb_available_to_apply' => bcsub($sfmbWithinLimit, $reservedOrApplied, 2),
            'sfe_arrastrado' => bcsub($excessCredit, $reservedOrApplied, 2),
            'unused_limit_carryover' => $this->positive(bcsub($limitAdjusted, $reservedOrApplied, 2)),
        ];
    }

    private function min(string $a, string $b): string
    {
        return bccomp($a, $b, 2) <= 0 ? $a : $b;
    }

    private function positive(string $value): string
    {
        return bccomp($value, '0.00', 2) > 0 ? $value : '0.00';
    }

    private function round(string $value): string
    {
        return bcadd($value, '0.005', 2);
    }
}
