<?php

declare(strict_types=1);

use App\Services\Accounting\AccountingFrameworkCatalog;
use Illuminate\Validation\ValidationException;

uses(Tests\TestCase::class);

it('recommends NPIF, NIIF PYMES, and NIIF Completas based on UIT threshold and public accountability', function (): void {
    $catalog = new AccountingFrameworkCatalog;

    expect($catalog->recommend(2026, '120.00', false)['recommended_framework'])->toBe('NPIF_PERU')
        ->and($catalog->recommend(2026, '800.00', false)['recommended_framework'])->toBe('NIIF_PYMES')
        ->and($catalog->recommend(2026, '3000.00', false)['recommended_framework'])->toBe('NIIF_COMPLETAS')
        ->and($catalog->recommend(2026, '80.00', true)['recommended_framework'])->toBe('NIIF_COMPLETAS')
        ->and($catalog->recommend(2027, '3000.00', false)['recommended_edition'])->toBe('2027_NIIF18');
});

it('enforces NIIF 18, NIIF 19, and early-adoption guardrails', function (): void {
    $catalog = new AccountingFrameworkCatalog;

    // Cannot impose NIIF 18 on NIIF PYMES
    expect(fn () => $catalog->validateSelection(2027, 'NIIF_PYMES', '2025', false, true, false, false, false))
        ->toThrow(ValidationException::class);

    // Cannot enable NIIF 19 unless eligible subsidiary without public accountability under NIIF Completas
    expect(fn () => $catalog->validateSelection(2027, 'NIIF_COMPLETAS', '2027_NIIF18', false, true, true, false, false))
        ->toThrow(ValidationException::class);

    // Early adoption of 2027 edition in 2026 requires explicit flag
    expect(fn () => $catalog->validateSelection(2026, 'NIIF_COMPLETAS', '2027_NIIF18', false, true, false, false, false))
        ->toThrow(ValidationException::class);

    $valid = $catalog->validateSelection(2026, 'NIIF_COMPLETAS', '2027_NIIF18', true, true, true, false, true);
    expect($valid['capabilities']['borrowing_costs'])->toBe('NIC_23_CAPITALIZABLE')
        ->and($valid['capabilities']['niif_18_presentation'])->toBeTrue()
        ->and($valid['capabilities']['niif_19_reduced_disclosures'])->toBeTrue();
});
