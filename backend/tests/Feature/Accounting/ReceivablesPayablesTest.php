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
        'business_name' => 'CxC CxP Prueba SAC', 'legal_address' => 'Lima', 'is_active' => true,
    ]);
    $this->user = User::query()->create([
        'name' => 'Contador CxC', 'email' => 'cxc_'.bin2hex(random_bytes(6)).'@example.test',
        'password' => 'testing-only',
    ]);
    app(TenantContext::class)->run($this->company->id, fn () => DB::table('company_user')->insert([
        'company_id' => $this->company->id, 'user_id' => $this->user->id, 'role' => 'ADMIN',
        'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
    ]));
    Sanctum::actingAs($this->user);
    $this->withHeader('X-Company-Id', (string) $this->company->id);
});

it('computes CxC and CxP balances by entity with aging buckets, CSV export and balanced settlement proposals', function (): void {
    app(TenantContext::class)->run($this->company->id, function (): void {
        CompanySubdiary::query()->create(['code' => 'GENERAL', 'name' => 'General']);
        $makeAccount = static function (array $codes, string $type): int {
            $parent = null;
            foreach ($codes as $i => $code) {
                $parent = AccountingAccount::query()->firstOrCreate(['code' => $code], [
                    'name' => 'Cuenta '.$code, 'parent_id' => $parent?->id, 'level' => $i + 1,
                    'path' => $parent === null ? $code : $parent->path.'.'.$code,
                    'account_type' => $type, 'balance_type' => in_array($type, ['LIABILITY', 'REVENUE'], true) ? 'CREDIT' : 'DEBIT',
                    'currency_mode' => 'MULTI', 'is_operational' => $i === 5, 'is_active' => true,
                    'requires_auxiliary' => false, 'entity_requirement_type' => 'NONE',
                    'requires_cash_flow_area' => false, 'cash_flow_category' => 'NONE',
                    'financial_statement_rubric' => 'ESF_ACT_CORR_CXC_COM',
                ]);
            }

            return (int) $parent->id;
        };

        $cxcId = $makeAccount(['1', '12', '121', '1212', '12120', '121201'], 'ASSET');
        $revId = $makeAccount(['7', '70', '701', '7011', '70110', '701101'], 'REVENUE');
        $cxpId = $makeAccount(['4', '42', '421', '4212', '42120', '421201'], 'LIABILITY');
        $expId = $makeAccount(['6', '60', '601', '6011', '60110', '601101'], 'EXPENSE');

        $clientId = (int) DB::table('entities')->insertGetId([
            'company_id' => $this->company->id, 'identity_document_type_code' => '6', 'tax_id' => '20111111111',
            'legal_name' => 'CLIENTE ALPHA SAC', 'is_client' => true, 'is_supplier' => false, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $supplierId = (int) DB::table('entities')->insertGetId([
            'company_id' => $this->company->id, 'identity_document_type_code' => '6', 'tax_id' => '20222222222',
            'legal_name' => 'PROVEEDOR BETA SAC', 'is_client' => false, 'is_supplier' => true, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $period = FiscalPeriod::query()->create([
            'year' => 2026, 'month' => 9, 'start_date' => '2026-09-01', 'end_date' => '2026-09-30', 'status' => 'OPEN',
        ]);

        // Sale on 2026-09-15 (46 days old as of 2026-10-31 -> days_31_60), partial collection of 300 -> 700 open
        $saleEntry = (int) DB::table('journal_entries')->insertGetId([
            'company_id' => $this->company->id, 'fiscal_period_id' => $period->id, 'entry_number' => '09-00001',
            'entry_date' => '2026-09-15', 'entry_type' => 'ADJUSTMENT', 'subdiary_code' => 'GENERAL',
            'currency' => 'PEN', 'exchange_rate' => '1.000000', 'exchange_rate_type' => 'SELL',
            'description' => 'Venta credito', 'status' => 'POSTED',
            'created_by_user_id' => $this->user->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('journal_entry_lines')->insert([
            [
                'company_id' => $this->company->id, 'journal_entry_id' => $saleEntry, 'line_number' => 1,
                'accounting_account_id' => $cxcId, 'entity_id' => $clientId, 'description' => 'Factura F001-1',
                'debit_local' => '1000.0000', 'credit_local' => '0.0000', 'debit_foreign' => '1000.0000', 'credit_foreign' => '0.0000',
                'created_at' => now(), 'updated_at' => now(),
            ],
            [
                'company_id' => $this->company->id, 'journal_entry_id' => $saleEntry, 'line_number' => 2,
                'accounting_account_id' => $revId, 'entity_id' => null, 'description' => 'Ingreso',
                'debit_local' => '0.0000', 'credit_local' => '1000.0000', 'debit_foreign' => '0.0000', 'credit_foreign' => '1000.0000',
                'created_at' => now(), 'updated_at' => now(),
            ],
        ]);
        $payEntry = (int) DB::table('journal_entries')->insertGetId([
            'company_id' => $this->company->id, 'fiscal_period_id' => $period->id, 'entry_number' => '09-00002',
            'entry_date' => '2026-09-25', 'entry_type' => 'ADJUSTMENT', 'subdiary_code' => 'GENERAL',
            'currency' => 'PEN', 'exchange_rate' => '1.000000', 'exchange_rate_type' => 'SELL',
            'description' => 'Cobro parcial y compra', 'status' => 'POSTED',
            'created_by_user_id' => $this->user->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('journal_entry_lines')->insert([
            [
                'company_id' => $this->company->id, 'journal_entry_id' => $payEntry, 'line_number' => 1,
                'accounting_account_id' => $cxcId, 'entity_id' => $clientId, 'description' => 'Abono parcial',
                'debit_local' => '0.0000', 'credit_local' => '300.0000', 'debit_foreign' => '0.0000', 'credit_foreign' => '300.0000',
                'created_at' => now(), 'updated_at' => now(),
            ],
            [
                'company_id' => $this->company->id, 'journal_entry_id' => $payEntry, 'line_number' => 2,
                'accounting_account_id' => $expId, 'entity_id' => null, 'description' => 'Gasto',
                'debit_local' => '800.0000', 'credit_local' => '0.0000', 'debit_foreign' => '800.0000', 'credit_foreign' => '0.0000',
                'created_at' => now(), 'updated_at' => now(),
            ],
            [
                'company_id' => $this->company->id, 'journal_entry_id' => $payEntry, 'line_number' => 3,
                'accounting_account_id' => $cxpId, 'entity_id' => $supplierId, 'description' => 'Factura proveedor',
                'debit_local' => '0.0000', 'credit_local' => '500.0000', 'debit_foreign' => '0.0000', 'credit_foreign' => '500.0000',
                'created_at' => now(), 'updated_at' => now(),
            ],
        ]);
    });

    // CxC as of 2026-10-31
    $this->getJson('/api/v1/accounting/open-items/receivables?as_of=2026-10-31')->assertOk()
        ->assertJsonPath('data.aging.total_open', '700.00')
        ->assertJsonPath('data.aging.days_31_60', '700.00')
        ->assertJsonPath('data.items.0.legal_name', 'CLIENTE ALPHA SAC')
        ->assertJsonPath('data.items.0.balance', '700.00')
        ->assertJsonPath('data.items.0.settlement_journal.lines.0.account', '1041')
        ->assertJsonPath('data.items.0.settlement_journal.lines.0.debit', '700.00');

    // CxP as of 2026-10-31
    $this->getJson('/api/v1/accounting/open-items/payables?as_of=2026-10-31')->assertOk()
        ->assertJsonPath('data.aging.total_open', '500.00')
        ->assertJsonPath('data.items.0.legal_name', 'PROVEEDOR BETA SAC')
        ->assertJsonPath('data.items.0.settlement_journal.lines.0.account', '421201')
        ->assertJsonPath('data.items.0.settlement_journal.lines.1.account', '1041');

    // CSV export
    $csv = $this->get('/api/v1/accounting/open-items/receivables/csv?as_of=2026-10-31')->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename="CxC-antiguedad-2026-10-31.csv"')
        ->getContent();
    expect($csv)->toContain('CLIENTE ALPHA SAC')->toContain('700.00');
});
