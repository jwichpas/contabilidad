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
        'business_name' => 'Exportadora Prueba SAC', 'legal_address' => 'Lima', 'is_active' => true,
    ]);
    $this->user = User::query()->create([
        'name' => 'Contador SFMB', 'email' => 'sfmb_'.bin2hex(random_bytes(6)).'@example.test',
        'password' => 'testing-only',
    ]);
    app(TenantContext::class)->run($this->company->id, fn () => DB::table('company_user')->insert([
        'company_id' => $this->company->id, 'user_id' => $this->user->id, 'role' => 'ADMIN',
        'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
    ]));
    Sanctum::actingAs($this->user);
    $this->withHeader('X-Company-Id', (string) $this->company->id);
});

it('persists SFMB determinations across consecutive periods with carryover and enforces optimistic locking', function (): void {
    $oct = '/api/v1/accounting/sunat-f6/sfmb/2026-10';
    $nov = '/api/v1/accounting/sunat-f6/sfmb/2026-11';

    $this->putJson($oct, [
        'expected_revision' => 0,
        'inputs' => [
            'igv_rate' => '18.00', 'igv_bruto_local' => '1800.00', 'credit_eligible_current' => '5400.00',
            'prior_sfe_carryover' => '0.00', 'prior_unused_limit' => '0.00',
            'export_goods_fob' => '10000.00', 'export_services_amount' => '0.00',
            'service_registry_verified' => true, 'reference' => 'DAM 118-2026-40-001',
        ],
        'applications' => [[
            'type' => 'COMPENSACION_IR', 'status' => 'APROBADO', 'amount' => '1000.00',
            'form_code' => 'FV 1648', 'reference' => 'Compensación pago a cuenta oct',
        ]],
    ])->assertOk()
        ->assertJsonPath('data.revision', 1)
        ->assertJsonPath('data.result.sfmb_determinado', '3600.00')
        ->assertJsonPath('data.result.sfmb_dentro_limite', '1800.00')
        ->assertJsonPath('data.result.sfe_arrastrado', '2600.00')
        ->assertJsonPath('data.result.unused_limit_carryover', '800.00');

    // Stale revision conflict
    $this->putJson($oct, [
        'expected_revision' => 0,
        'inputs' => [
            'igv_rate' => '18.00', 'igv_bruto_local' => '0.00', 'credit_eligible_current' => '0.00',
            'prior_sfe_carryover' => '0.00', 'prior_unused_limit' => '0.00',
            'export_goods_fob' => '0.00', 'export_services_amount' => '0.00',
            'service_registry_verified' => true, 'reference' => '',
        ],
        'applications' => [],
    ])->assertConflict();

    // Next month automatically pre-populates carryover from October
    $this->getJson($nov)->assertOk()
        ->assertJsonPath('data.inputs.prior_sfe_carryover', '2600.00')
        ->assertJsonPath('data.inputs.prior_unused_limit', '800.00');
});
