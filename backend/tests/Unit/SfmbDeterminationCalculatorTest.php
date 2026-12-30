<?php

declare(strict_types=1);

use App\Services\Accounting\SfmbDeterminationCalculator;
use Illuminate\Validation\ValidationException;

uses(Tests\TestCase::class);

it('treats excess credit of a local-only company as carry-forward IGV credit, never SFMB', function (): void {
    $calc = new SfmbDeterminationCalculator;
    $result = $calc->calculate([
        'igv_rate' => '18.00',
        'igv_bruto_local' => '1800.00',
        'credit_eligible_current' => '5400.00',
        'export_goods_fob' => '0.00',
        'export_services_amount' => '0.00',
    ]);

    expect($result['regime_mode'])->toBe('LOCAL_ONLY')
        ->and($result['applied_to_local_igv'])->toBe('1800.00')
        ->and($result['igv_credito_arrastrable'])->toBe('3600.00')
        ->and($result['sfmb_determinado'])->toBe('0.00')
        ->and($result['sfmb_dentro_limite'])->toBe('0.00');
});

it('reproduces mixed exporter and pure exporter limit/carryover rules and prevents double application', function (): void {
    $calc = new SfmbDeterminationCalculator;

    // Mixed exporter with low limit: SFE 5400, local IGV 1800, exports 10000 -> SFMB 3600, limit 1800, carryover 3600 (or 1800 after applying 1800)
    $mixed = $calc->calculate([
        'igv_rate' => '18.00',
        'igv_bruto_local' => '1800.00',
        'credit_eligible_current' => '5400.00',
        'export_goods_fob' => '10000.00',
        'export_services_amount' => '0.00',
    ], [
        ['type' => 'COMPENSACION_IR', 'status' => 'APROBADO', 'amount' => '1000.00', 'form_code' => 'FV 1648', 'reference' => 'Comp IR'],
        ['type' => 'DEVOLUCION', 'status' => 'ENVIADO', 'amount' => '800.00', 'form_code' => 'FV 1649', 'reference' => 'Sol Dev'],
    ]);

    expect($mixed['regime_mode'])->toBe('MIXED_EXPORTER')
        ->and($mixed['sfmb_determinado'])->toBe('3600.00')
        ->and($mixed['limit_base'])->toBe('1800.00')
        ->and($mixed['sfmb_dentro_limite'])->toBe('1800.00')
        ->and($mixed['sfmb_reserved_or_applied'])->toBe('1800.00')
        ->and($mixed['sfmb_compensado'])->toBe('1000.00')
        ->and($mixed['sfmb_solicitado'])->toBe('800.00')
        ->and($mixed['sfmb_cobrado'])->toBe('0.00')
        ->and($mixed['sfmb_available_to_apply'])->toBe('0.00')
        ->and($mixed['sfe_arrastrado'])->toBe('1800.00');

    // Pure exporter with unverified service export registry flags PENDING_SERVICE_REGISTRY_REVIEW
    $service = $calc->calculate([
        'igv_rate' => '18.00',
        'igv_bruto_local' => '0.00',
        'credit_eligible_current' => '5400.00',
        'export_goods_fob' => '0.00',
        'export_services_amount' => '10000.00',
        'service_registry_verified' => false,
    ]);
    expect($service['regime_mode'])->toBe('PURE_EXPORTER')
        ->and($service['review_status'])->toBe('PENDING_SERVICE_REGISTRY_REVIEW')
        ->and($service['sfmb_determinado'])->toBe('5400.00')
        ->and($service['sfmb_dentro_limite'])->toBe('1800.00');

    // Reject applications exceeding limit
    expect(fn () => $calc->calculate([
        'igv_rate' => '18.00',
        'igv_bruto_local' => '1800.00',
        'credit_eligible_current' => '5400.00',
        'export_goods_fob' => '10000.00',
    ], [
        ['type' => 'DEVOLUCION', 'status' => 'ENVIADO', 'amount' => '1800.01', 'form_code' => 'FV 1649', 'reference' => 'Exceso'],
    ]))->toThrow(ValidationException::class);
});
