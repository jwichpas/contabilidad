<?php

declare(strict_types=1);

use App\Models\AccountingAccount;
use App\Models\Company;
use App\Models\CompanySubdiary;
use App\Models\FiscalPeriod;
use App\Models\User;
use App\Support\Tenant\TenantContext;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    $this->company = Company::query()->create([
        'tax_id' => '20'.random_int(100000000, 999999999),
        'business_name' => 'NIIF 18 Prueba SAC', 'legal_address' => 'Lima', 'is_active' => true,
    ]);
    $this->user = User::query()->create([
        'name' => 'Contador NIIF 18', 'email' => 'niif18_'.bin2hex(random_bytes(6)).'@example.test',
        'password' => 'testing-only',
    ]);
    app(TenantContext::class)->run($this->company->id, function (): void {
        DB::table('company_user')->insert([
            'company_id' => $this->company->id, 'user_id' => $this->user->id, 'role' => 'ADMIN',
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('company_settings')->insert([
            'company_id' => $this->company->id,
            'base_currency_id' => DB::table('currencies')->where('code', 'PEN')->value('id'),
            'tax_regime' => 'GENERAL', 'default_vat_rate' => '18.00',
        ]);
    });
    Sanctum::actingAs($this->user);
    $this->withHeader('X-Company-Id', (string) $this->company->id);
});

it('classifies NIIF 18 categories, reconciles net profit, respects F7.0 framework and main activity exceptions', function (): void {
    app(TenantContext::class)->run($this->company->id, function (): void {
        CompanySubdiary::query()->create(['code' => 'GENERAL', 'name' => 'General']);
        $makeAccount = static function (array $codes, string $type): int {
            $parent = null;
            foreach ($codes as $i => $code) {
                $parent = AccountingAccount::query()->firstOrCreate(['code' => $code], [
                    'name' => 'Cuenta '.$code, 'parent_id' => $parent?->id, 'level' => $i + 1,
                    'path' => $parent === null ? $code : $parent->path.'.'.$code,
                    'account_type' => $type, 'balance_type' => $type === 'REVENUE' ? 'CREDIT' : 'DEBIT',
                    'currency_mode' => 'MULTI', 'is_operational' => $i === 5, 'is_active' => true,
                    'requires_auxiliary' => false, 'entity_requirement_type' => 'NONE',
                    'requires_cash_flow_area' => false, 'cash_flow_category' => 'NONE',
                    'financial_statement_rubric' => 'ESF_ACT_CORR_EFE',
                ]);
            }

            return (int) $parent->id;
        };

        $salesId = $makeAccount(['7', '70', '701', '7011', '70110', '701101'], 'REVENUE');
        $invIncId = $makeAccount(['7', '77', '772', '7721', '77210', '772101'], 'REVENUE');
        $opExpId = $makeAccount(['6', '63', '631', '6311', '63110', '631101'], 'EXPENSE');
        $finExpId = $makeAccount(['6', '67', '673', '6731', '67310', '673101'], 'EXPENSE');
        $taxExpId = $makeAccount(['8', '88', '881', '8811', '88110', '881101'], 'EXPENSE');
        $cashId = $makeAccount(['1', '10', '104', '1041', '10410', '104101'], 'ASSET');

        $period = FiscalPeriod::query()->create([
            'year' => 2027, 'month' => 6, 'start_date' => '2027-06-01', 'end_date' => '2027-06-30', 'status' => 'OPEN',
        ]);
        $entryId = (int) DB::table('journal_entries')->insertGetId([
            'company_id' => $this->company->id, 'fiscal_period_id' => $period->id, 'entry_number' => '06-00001',
            'entry_date' => '2027-06-30', 'entry_type' => 'ADJUSTMENT', 'subdiary_code' => 'GENERAL',
            'currency' => 'PEN', 'exchange_rate' => '1.000000', 'exchange_rate_type' => 'SELL',
            'description' => 'Resultados NIIF 18', 'status' => 'POSTED',
            'created_by_user_id' => $this->user->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        // Sales +1000, OpExp -400 -> Operating Profit = 600
        // Investing +100 -> Profit before financing & tax = 700
        // Financing -50 -> Profit before tax = 650
        // Income tax -150 -> Net profit = 500 (Cash debit 500 balances the entry)
        DB::table('journal_entry_lines')->insert([
            ['company_id' => $this->company->id, 'journal_entry_id' => $entryId, 'line_number' => 1, 'accounting_account_id' => $salesId, 'description' => 'Ventas', 'debit_local' => '0.0000', 'credit_local' => '1000.0000', 'debit_foreign' => '0.0000', 'credit_foreign' => '1000.0000', 'created_at' => now(), 'updated_at' => now()],
            ['company_id' => $this->company->id, 'journal_entry_id' => $entryId, 'line_number' => 2, 'accounting_account_id' => $invIncId, 'description' => 'Intereses inversion', 'debit_local' => '0.0000', 'credit_local' => '100.0000', 'debit_foreign' => '0.0000', 'credit_foreign' => '100.0000', 'created_at' => now(), 'updated_at' => now()],
            ['company_id' => $this->company->id, 'journal_entry_id' => $entryId, 'line_number' => 3, 'accounting_account_id' => $opExpId, 'description' => 'Gasto operativo', 'debit_local' => '400.0000', 'credit_local' => '0.0000', 'debit_foreign' => '400.0000', 'credit_foreign' => '0.0000', 'created_at' => now(), 'updated_at' => now()],
            ['company_id' => $this->company->id, 'journal_entry_id' => $entryId, 'line_number' => 4, 'accounting_account_id' => $finExpId, 'description' => 'Interes prestamo', 'debit_local' => '50.0000', 'credit_local' => '0.0000', 'debit_foreign' => '50.0000', 'credit_foreign' => '0.0000', 'created_at' => now(), 'updated_at' => now()],
            ['company_id' => $this->company->id, 'journal_entry_id' => $entryId, 'line_number' => 5, 'accounting_account_id' => $taxExpId, 'description' => 'Impuesto renta', 'debit_local' => '150.0000', 'credit_local' => '0.0000', 'debit_foreign' => '150.0000', 'credit_foreign' => '0.0000', 'created_at' => now(), 'updated_at' => now()],
            ['company_id' => $this->company->id, 'journal_entry_id' => $entryId, 'line_number' => 6, 'accounting_account_id' => $cashId, 'description' => 'Caja neta', 'debit_local' => '500.0000', 'credit_local' => '0.0000', 'debit_foreign' => '500.0000', 'credit_foreign' => '0.0000', 'created_at' => now(), 'updated_at' => now()],
        ]);
    });

    // Without F7.0 NIIF 18 adoption -> simulation mode
    $this->getJson('/api/v1/accounting/reports/niif18-income?as_of=2027-06-30')->assertOk()
        ->assertJsonPath('data.presentation_mode', 'NIIF_18_SIMULATION')
        ->assertJsonPath('data.subtotals.operating_profit', '600.00')
        ->assertJsonPath('data.subtotals.profit_before_financing_and_tax', '700.00')
        ->assertJsonPath('data.subtotals.net_profit', '500.00')
        ->assertJsonPath('data.reconciliation.reconciled', true);

    // Adopt NIIF Completas + NIIF 18 for 2027 via F7.0 -> official mode
    $this->putJson('/api/v1/company/accounting-frameworks/2027', [
        'expected_revision' => 0, 'framework_code' => 'NIIF_COMPLETAS', 'edition_code' => '2027_NIIF18',
        'early_adoption' => false, 'niif_18_enabled' => true, 'niif_19_enabled' => false,
        'annual_revenue_uit' => '3000.00', 'has_public_accountability' => false, 'is_eligible_subsidiary' => false,
        'approval_reference' => 'Acta adopcion NIIF 18 2027',
    ])->assertOk();

    // Standard activity
    $this->getJson('/api/v1/accounting/reports/niif18-income?as_of=2027-06-30')->assertOk()
        ->assertJsonPath('data.presentation_mode', 'NIIF_18_OFFICIAL')
        ->assertJsonPath('data.subtotals.operating_profit', '600.00');

    // Main activity = INVESTING -> 7721 (+100) moves to OPERATING (700.00), net profit stays 500.00
    $this->getJson('/api/v1/accounting/reports/niif18-income?as_of=2027-06-30&main_activity=INVESTING')->assertOk()
        ->assertJsonPath('data.subtotals.operating_profit', '700.00')
        ->assertJsonPath('data.subtotals.profit_before_financing_and_tax', '700.00')
        ->assertJsonPath('data.subtotals.net_profit', '500.00')
        ->assertJsonPath('data.reconciliation.reconciled', true);
});
