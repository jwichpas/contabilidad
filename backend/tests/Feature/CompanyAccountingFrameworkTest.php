<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\User;
use App\Support\Tenant\TenantContext;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    $this->company = Company::query()->create([
        'tax_id' => '20'.random_int(100000000, 999999999),
        'business_name' => 'Marco NIIF Prueba SAC', 'legal_address' => 'Lima', 'is_active' => true,
    ]);
    $this->user = User::query()->create([
        'name' => 'Contador NIIF', 'email' => 'niif_'.bin2hex(random_bytes(6)).'@example.test',
        'password' => 'testing-only',
    ]);
    app(TenantContext::class)->run($this->company->id, fn () => DB::table('company_user')->insert([
        'company_id' => $this->company->id, 'user_id' => $this->user->id, 'role' => 'ADMIN',
        'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
    ]));
    Sanctum::actingAs($this->user);
    $this->withHeader('X-Company-Id', (string) $this->company->id);
});

it('persists immutable accounting framework adoptions per year and blocks invalid NIIF 18/role writes', function (): void {
    $url = '/api/v1/company/accounting-frameworks/2026';

    $this->getJson($url.'?annual_revenue_uit=120.00')->assertOk()
        ->assertJsonPath('data.revision', 0)
        ->assertJsonPath('data.recommendation.recommended_framework', 'NPIF_PERU');

    // Reject NIIF 18 on NIIF PYMES
    $this->putJson($url, [
        'expected_revision' => 0, 'framework_code' => 'NIIF_PYMES', 'edition_code' => '2015',
        'early_adoption' => false, 'niif_18_enabled' => true, 'niif_19_enabled' => false,
        'annual_revenue_uit' => '800.00', 'has_public_accountability' => false, 'is_eligible_subsidiary' => false,
        'approval_reference' => 'Acta de directorio 2026-01',
    ])->assertUnprocessable()->assertJsonValidationErrors('niif_18_enabled');

    // Save valid NIIF PYMES 2015 adoption
    $this->putJson($url, [
        'expected_revision' => 0, 'framework_code' => 'NIIF_PYMES', 'edition_code' => '2015',
        'early_adoption' => false, 'niif_18_enabled' => false, 'niif_19_enabled' => false,
        'annual_revenue_uit' => '800.00', 'has_public_accountability' => false, 'is_eligible_subsidiary' => false,
        'approval_reference' => 'Acta de directorio 2026-01 · NIIF PYMES',
    ])->assertOk()
        ->assertJsonPath('data.revision', 1)
        ->assertJsonPath('data.active.framework_code', 'NIIF_PYMES')
        ->assertJsonPath('data.active.assessment.capabilities.borrowing_costs', 'SECCION_25_GASTO');

    // Optimistic locking prevents stale revision overwrite
    $this->putJson($url, [
        'expected_revision' => 0, 'framework_code' => 'NPIF_PERU', 'edition_code' => '2025',
        'early_adoption' => false, 'niif_18_enabled' => false, 'niif_19_enabled' => false,
        'annual_revenue_uit' => '100.00', 'has_public_accountability' => false, 'is_eligible_subsidiary' => false,
        'approval_reference' => 'Cambio stale',
    ])->assertConflict();

    // Non-authorized role cannot write
    app(TenantContext::class)->run($this->company->id, fn () => DB::table('company_user')
        ->where('user_id', $this->user->id)->update(['role' => 'ACCOUNTANT']));
    $this->putJson($url, [
        'expected_revision' => 1, 'framework_code' => 'NPIF_PERU', 'edition_code' => '2025',
        'early_adoption' => false, 'niif_18_enabled' => false, 'niif_19_enabled' => false,
        'annual_revenue_uit' => '100.00', 'has_public_accountability' => false, 'is_eligible_subsidiary' => false,
        'approval_reference' => 'Intento sin permiso',
    ])->assertForbidden();
});
