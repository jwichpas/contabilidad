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
        'business_name' => 'PLE SIRE Prueba SAC', 'legal_address' => 'Lima', 'is_active' => true,
    ]);
    $this->user = User::query()->create([
        'name' => 'Contador PLE', 'email' => 'ple_'.bin2hex(random_bytes(6)).'@example.test',
        'password' => 'testing-only',
    ]);
    app(TenantContext::class)->run($this->company->id, fn () => DB::table('company_user')->insert([
        'company_id' => $this->company->id, 'user_id' => $this->user->id, 'role' => 'ADMIN',
        'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
    ]));
    Sanctum::actingAs($this->user);
    $this->withHeader('X-Company-Id', (string) $this->company->id);
});

it('exports PLE 5.1, 6.1, 8.1 and 14.1 TXT files with official SUNAT naming and reconciles SIRE proposals', function (): void {
    app(TenantContext::class)->run($this->company->id, function (): void {
        CompanySubdiary::query()->create(['code' => 'PURCHASES', 'name' => 'Compras']);
        $makeAccount = static function (array $codes, string $type = 'ASSET'): int {
            $parent = null;
            foreach ($codes as $i => $code) {
                $parent = AccountingAccount::query()->firstOrCreate(['code' => $code], [
                    'name' => 'Cuenta '.$code, 'parent_id' => $parent?->id, 'level' => $i + 1,
                    'path' => $parent === null ? $code : $parent->path.'.'.$code,
                    'account_type' => $type, 'balance_type' => $type === 'LIABILITY' ? 'CREDIT' : 'DEBIT',
                    'currency_mode' => 'MULTI', 'is_operational' => $i === 5, 'is_active' => true,
                    'requires_auxiliary' => false, 'entity_requirement_type' => 'NONE',
                    'requires_cash_flow_area' => false, 'cash_flow_category' => 'NONE',
                    'financial_statement_rubric' => 'ESF_ACT_CORR_EFE',
                ]);
            }

            return (int) $parent->id;
        };

        $expId = $makeAccount(['6', '60', '601', '6011', '60110', '601101'], 'EXPENSE');
        $payId = $makeAccount(['4', '42', '421', '4212', '42120', '421201'], 'LIABILITY');
        $period = FiscalPeriod::query()->create([
            'year' => 2026, 'month' => 10, 'start_date' => '2026-10-01', 'end_date' => '2026-10-31', 'status' => 'OPEN',
        ]);
        $entryId = (int) DB::table('journal_entries')->insertGetId([
            'company_id' => $this->company->id, 'fiscal_period_id' => $period->id, 'entry_number' => '10-00010',
            'entry_date' => '2026-10-12', 'entry_type' => 'ADJUSTMENT', 'subdiary_code' => 'PURCHASES',
            'currency' => 'PEN', 'exchange_rate' => '1.000000', 'exchange_rate_type' => 'SELL',
            'description' => 'Compra mercaderia F001-123', 'status' => 'POSTED',
            'created_by_user_id' => $this->user->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('journal_entry_lines')->insert([
            [
                'company_id' => $this->company->id, 'journal_entry_id' => $entryId, 'line_number' => 1, 'accounting_account_id' => $expId,
                'description' => 'Compra', 'debit_local' => '1180.0000', 'credit_local' => '0.0000',
                'debit_foreign' => '1180.0000', 'credit_foreign' => '0.0000', 'created_at' => now(), 'updated_at' => now(),
            ],
            [
                'company_id' => $this->company->id, 'journal_entry_id' => $entryId, 'line_number' => 2, 'accounting_account_id' => $payId,
                'description' => 'Por pagar', 'debit_local' => '0.0000', 'credit_local' => '1180.0000',
                'debit_foreign' => '0.0000', 'credit_foreign' => '1180.0000', 'created_at' => now(), 'updated_at' => now(),
            ],
        ]);
        $entityId = (int) DB::table('entities')->insertGetId([
            'company_id' => $this->company->id, 'identity_document_type_code' => '6', 'tax_id' => '20100047218',
            'legal_name' => 'PROVEEDOR PRUEBA SAC', 'is_supplier' => true, 'is_client' => false, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $docId = (int) DB::table('accounting_document_entries')->insertGetId([
            'company_id' => $this->company->id, 'module' => 'PURCHASE', 'journal_entry_id' => $entryId, 'entity_id' => $entityId,
            'document_type' => '01', 'series' => 'F001', 'number' => '0000123',
            'issue_date' => '2026-10-12', 'entry_date' => '2026-10-12', 'currency' => 'PEN', 'exchange_rate' => '1.000000',
            'taxable_amount' => '1000.0000', 'tax_amount' => '180.0000', 'total_amount' => '1180.0000',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('accounting_tax_register_entries')->insert([
            'company_id' => $this->company->id, 'accounting_document_entry_id' => $docId,
            'module' => 'PURCHASE', 'tax_period' => '202610', 'source' => 'INTERNAL',
            'reconciliation_status' => 'PENDING_REVIEW', 'counterparty_identity_type' => '6',
            'counterparty_tax_id' => '20100047218', 'counterparty_name' => 'PROVEEDOR PRUEBA SAC',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    });

    $ruc = $this->company->tax_id;

    // PLE 5.1 Diario (with data -> indicator 1)
    $diario = $this->get('/api/v1/accounting/sunat-f6/ple/050100/2026-10')->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename="LE'.$ruc.'20261000050100001111.txt"')
        ->getContent();
    expect($diario)->toContain('20261000|10-00010|M0001|601101|')->toContain('|1180.00|0.00||1|');

    // PLE 6.1 Mayor (ordered by account: 421201 before 601101)
    $mayor = $this->get('/api/v1/accounting/sunat-f6/ple/060100/2026-10')->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename="LE'.$ruc.'20261000060100001111.txt"')
        ->getContent();
    expect(strpos($mayor, '|421201|'))->toBeLessThan(strpos($mayor, '|601101|'));

    // PLE 8.1 Compras
    $compras = $this->get('/api/v1/accounting/sunat-f6/ple/080100/2026-10')->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename="LE'.$ruc.'20261000080100001111.txt"')
        ->getContent();
    expect($compras)->toContain('20261000|10-00010|M0001|12/10/2026||01|F001||0000123||6|20100047218|PROVEEDOR PRUEBA SAC|1000.00|180.00|');

    // PLE 14.1 Ventas (empty -> indicator 0)
    $this->get('/api/v1/accounting/sunat-f6/ple/140100/2026-10')->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename="LE'.$ruc.'20261000140100001011.txt"')
        ->assertHeader('X-PLE-Row-Count', '0');

    // SIRE RCE reconciliation: 1 matched + 1 duplicate + 1 only in SIRE
    $proposal = implode("\r\n", [
        '01|F001|123|20100047218|12/10/2026|1000.00|180.00|1180.00',
        '01|F001|0000123|20100047218|12/10/2026|1000.00|180.00|1180.00',
        '01|F002|999|20555555551|20/10/2026|500.00|90.00|590.00',
    ]);
    $this->postJson('/api/v1/accounting/sunat-f6/sire-reconcile', [
        'module' => 'purchases', 'period' => '202610', 'proposal_text' => $proposal,
    ])->assertOk()
        ->assertJsonPath('data.summary.matched_count', 1)
        ->assertJsonPath('data.summary.only_in_sire_count', 1)
        ->assertJsonPath('data.summary.only_in_erp_count', 0)
        ->assertJsonPath('data.summary.duplicate_sire_count', 1)
        ->assertJsonPath('data.summary.difference_total', '590.00');
});
