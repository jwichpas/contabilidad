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
        'business_name' => 'Bancos de prueba SAC', 'legal_address' => 'Lima', 'is_active' => true,
    ]);
    $this->user = User::query()->create([
        'name' => 'Contador Bancos', 'email' => 'bank_'.bin2hex(random_bytes(6)).'@example.test',
        'password' => 'testing-only',
    ]);
    app(TenantContext::class)->run($this->company->id, fn () => DB::table('company_user')->insert([
        'company_id' => $this->company->id, 'user_id' => $this->user->id, 'role' => 'ADMIN',
        'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
    ]));
    Sanctum::actingAs($this->user);
    $this->withHeader('X-Company-Id', (string) $this->company->id);
});

it('reconciles a 104xxx bank account against posted ledger lines, enforces balance and proposes bank adjustment journal', function (): void {
    [$bankId, $lineId] = app(TenantContext::class)->run($this->company->id, function (): array {
        CompanySubdiary::query()->create(['code' => 'GENERAL', 'name' => 'General']);
        $makeAccount = static function (array $codes, string $type = 'ASSET'): int {
            $parent = null;
            foreach ($codes as $i => $code) {
                $parent = AccountingAccount::query()->firstOrCreate(['code' => $code], [
                    'name' => 'Cuenta '.$code, 'parent_id' => $parent?->id, 'level' => $i + 1,
                    'path' => $parent === null ? $code : $parent->path.'.'.$code,
                    'account_type' => $type, 'balance_type' => $type === 'ASSET' ? 'DEBIT' : 'CREDIT',
                    'currency_mode' => 'MULTI', 'is_operational' => $i === 5, 'is_active' => true,
                    'requires_auxiliary' => false, 'entity_requirement_type' => 'NONE',
                    'requires_cash_flow_area' => false, 'cash_flow_category' => 'NONE',
                    'financial_statement_rubric' => 'ESF_ACT_CORR_EFE',
                ]);
            }

            return (int) $parent->id;
        };

        $bankId = $makeAccount(['1', '10', '104', '1041', '10410', '104101']);
        $revId = $makeAccount(['7', '70', '701', '7011', '70110', '701101'], 'REVENUE');
        $period = FiscalPeriod::query()->create([
            'year' => 2026, 'month' => 10, 'start_date' => '2026-10-01', 'end_date' => '2026-10-31', 'status' => 'OPEN',
        ]);
        $entryId = (int) DB::table('journal_entries')->insertGetId([
            'company_id' => $this->company->id, 'fiscal_period_id' => $period->id, 'entry_number' => '10-00001',
            'entry_date' => '2026-10-15', 'entry_type' => 'ADJUSTMENT', 'subdiary_code' => 'GENERAL',
            'currency' => 'PEN', 'exchange_rate' => '1.000000', 'exchange_rate_type' => 'SELL',
            'description' => 'Cobro cliente', 'status' => 'POSTED',
            'created_by_user_id' => $this->user->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $lineId = (int) DB::table('journal_entry_lines')->insertGetId([
            'company_id' => $this->company->id, 'journal_entry_id' => $entryId, 'line_number' => 1, 'accounting_account_id' => $bankId,
            'description' => 'Depósito factura F001-1', 'debit_local' => '1000.0000', 'credit_local' => '0.0000',
            'debit_foreign' => '1000.0000', 'credit_foreign' => '0.0000', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('journal_entry_lines')->insert([
            'company_id' => $this->company->id, 'journal_entry_id' => $entryId, 'line_number' => 2, 'accounting_account_id' => $revId,
            'description' => 'Venta', 'debit_local' => '0.0000', 'credit_local' => '1000.0000',
            'debit_foreign' => '0.0000', 'credit_foreign' => '1000.0000', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$bankId, $lineId];
    });

    $this->getJson('/api/v1/accounting/bank-reconciliation/accounts')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.code', '104101');

    $url = "/api/v1/accounting/bank-reconciliation/{$bankId}/2026-10";
    $this->getJson($url)->assertOk()
        ->assertJsonPath('data.ledger.book_closing_balance', '1000.00')
        ->assertJsonCount(1, 'data.ledger.movements');

    // Cannot mark RECONCILED while unbalanced
    $this->putJson($url, [
        'expected_revision' => 0, 'status' => 'RECONCILED',
        'statement_balance' => '985.00', 'statement_reference' => 'Extracto BCP Oct-2026',
        'cleared_line_ids' => [$lineId], 'bank_items' => [],
    ])->assertUnprocessable()->assertJsonValidationErrors('status');

    // Reconcile with S/ 15.00 bank charge (ITF/mantenimiento): adjusted_bank = 985, adjusted_book = 1000 - 15 = 985
    $reconciled = $this->putJson($url, [
        'expected_revision' => 0, 'status' => 'RECONCILED',
        'statement_balance' => '985.00', 'statement_reference' => 'Extracto BCP Oct-2026',
        'cleared_line_ids' => [$lineId],
        'bank_items' => [[
            'date' => '2026-10-31', 'kind' => 'BANK_CHARGE', 'description' => 'Mantenimiento de cuenta e ITF',
            'amount' => '15.00', 'reference' => 'Nota cargo 991',
        ]],
    ])->assertOk()
        ->assertJsonPath('data.revision', 1)
        ->assertJsonPath('data.status', 'RECONCILED')
        ->assertJsonPath('data.summary.is_balanced', true)
        ->assertJsonPath('data.summary.difference', '0.00')
        ->assertJsonPath('data.summary.adjustment_journal.lines.0.account', '6391')
        ->assertJsonPath('data.summary.adjustment_journal.lines.0.debit', '15.00')
        ->assertJsonPath('data.summary.adjustment_journal.lines.1.account', '104101')
        ->assertJsonPath('data.summary.adjustment_journal.lines.1.credit', '15.00');

    // Optimistic locking prevents stale revision overwrite
    $this->putJson($url, [
        'expected_revision' => 0, 'status' => 'DRAFT',
        'statement_balance' => '985.00', 'statement_reference' => 'Extracto BCP Oct-2026',
        'cleared_line_ids' => [$lineId], 'bank_items' => [],
    ])->assertConflict();
});
