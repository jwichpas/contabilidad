<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Support\Tenant\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final readonly class BankReconciliationService
{
    public const TABLE = 'company_bank_reconciliation_revisions';

    public function __construct(private TenantContext $tenant) {}

    /**
     * @return list<array{id: int, code: string, name: string, currency_mode: string}>
     */
    public function bankAccounts(): array
    {
        $companyId = $this->tenant->requireCompanyId(self::class);

        return DB::table('accounting_accounts')
            ->where('company_id', $companyId)
            ->where('code', 'like', '104%')
            ->where('is_operational', true)
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'currency_mode'])
            ->map(static fn (object $row): array => [
                'id' => (int) $row->id,
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'currency_mode' => (string) $row->currency_mode,
            ])
            ->all();
    }

    public function show(int $accountId, string $month): array
    {
        abort_unless(Schema::hasTable(self::TABLE), 503, 'Aplique la migración de conciliación bancaria.');
        $companyId = $this->tenant->requireCompanyId(self::class);
        $account = $this->resolveBankAccount($companyId, $accountId);
        [$first, $last] = $this->bounds($month);

        $ledger = $this->readLedger($companyId, $accountId, $first, $last);
        $latest = DB::table(self::TABLE)
            ->where('company_id', $companyId)
            ->where('accounting_account_id', $accountId)
            ->where('period', $first)
            ->orderByDesc('revision')
            ->first();

        $saved = $latest ? json_decode((string) $latest->payload, true, 512, JSON_THROW_ON_ERROR) : [
            'statement_balance' => '0.00',
            'statement_reference' => '',
            'cleared_line_ids' => [],
            'bank_items' => [],
        ];

        $summary = $this->summarize($account, $last, $ledger['book_closing_balance'], $saved);

        return [
            'account' => $account,
            'period' => $month,
            'revision' => (int) ($latest->revision ?? 0),
            'status' => $latest->status ?? 'DRAFT',
            'statement_balance' => bcadd((string) ($saved['statement_balance'] ?? '0'), '0', 2),
            'statement_reference' => (string) ($saved['statement_reference'] ?? ''),
            'cleared_line_ids' => array_values(array_map('intval', $saved['cleared_line_ids'] ?? [])),
            'bank_items' => array_values($saved['bank_items'] ?? []),
            'ledger' => $ledger,
            'summary' => $summary,
        ];
    }

    public function save(int $accountId, string $month, int $userId, array $input): array
    {
        abort_unless(Schema::hasTable(self::TABLE), 503, 'Aplique la migración de conciliación bancaria.');
        $companyId = $this->tenant->requireCompanyId(self::class);
        $account = $this->resolveBankAccount($companyId, $accountId);
        [$first, $last] = $this->bounds($month);
        $expected = (int) $input['expected_revision'];
        $status = (string) $input['status'];

        $ledger = $this->readLedger($companyId, $accountId, $first, $last);
        $validLineIds = array_fill_keys(array_column($ledger['movements'], 'line_id'), true);
        $cleared = array_values(array_unique(array_map('intval', $input['cleared_line_ids'])));
        foreach ($cleared as $lineId) {
            if (! isset($validLineIds[$lineId])) {
                throw ValidationException::withMessages(['cleared_line_ids' => 'Solo se pueden marcar partidas del mayor del periodo seleccionado.']);
            }
        }

        $payload = [
            'statement_balance' => bcadd((string) $input['statement_balance'], '0', 2),
            'statement_reference' => trim((string) ($input['statement_reference'] ?? '')),
            'cleared_line_ids' => $cleared,
            'bank_items' => array_values(array_map(static fn (array $item): array => [
                'date' => (string) $item['date'],
                'kind' => (string) $item['kind'],
                'description' => trim((string) $item['description']),
                'amount' => bcadd((string) $item['amount'], '0', 2),
                'reference' => trim((string) ($item['reference'] ?? '')),
            ], $input['bank_items'])),
        ];

        $summary = $this->summarize($account, $last, $ledger['book_closing_balance'], $payload);
        if ($status === 'RECONCILED') {
            if (! $summary['is_balanced']) {
                throw ValidationException::withMessages(['status' => 'Para marcar como conciliada la diferencia debe ser S/ 0.00.']);
            }
            if ($payload['statement_reference'] === '') {
                throw ValidationException::withMessages(['statement_reference' => 'Registre la referencia del estado de cuenta bancario antes de conciliar.']);
            }
        }

        DB::transaction(function () use ($companyId, $accountId, $first, $expected, $status, $payload, $userId): void {
            DB::table('companies')->where('id', $companyId)->lockForUpdate()->first();
            $current = (int) (DB::table(self::TABLE)
                ->where('company_id', $companyId)
                ->where('accounting_account_id', $accountId)
                ->where('period', $first)
                ->orderByDesc('revision')
                ->value('revision') ?? 0);
            abort_if($current !== $expected, 409, 'La conciliación cambió. Vuelva a cargar el periodo.');

            DB::table(self::TABLE)->insert([
                'company_id' => $companyId,
                'accounting_account_id' => $accountId,
                'period' => $first,
                'revision' => $current + 1,
                'status' => $status,
                'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
                'created_by' => $userId,
                'created_at' => now(),
            ]);
        });

        return $this->show($accountId, $month);
    }

    /**
     * @return array{id: int, code: string, name: string, currency_mode: string}
     */
    private function resolveBankAccount(int $companyId, int $accountId): array
    {
        $row = DB::table('accounting_accounts')
            ->where('company_id', $companyId)
            ->where('id', $accountId)
            ->first(['id', 'code', 'name', 'currency_mode', 'is_operational']);

        abort_if($row === null, 404, 'Cuenta bancaria no encontrada en la empresa activa.');
        if (! str_starts_with((string) $row->code, '104') || ! $row->is_operational) {
            throw ValidationException::withMessages(['account_id' => 'Seleccione una cuenta bancaria operativa 104xxx.']);
        }

        return [
            'id' => (int) $row->id,
            'code' => (string) $row->code,
            'name' => (string) $row->name,
            'currency_mode' => (string) $row->currency_mode,
        ];
    }

    private function readLedger(int $companyId, int $accountId, string $first, string $last): array
    {
        $openingRow = DB::table('journal_entry_lines as l')
            ->join('journal_entries as j', function ($join): void {
                $join->on('j.id', '=', 'l.journal_entry_id')
                    ->on('j.company_id', '=', 'l.company_id');
            })
            ->where('l.company_id', $companyId)
            ->where('j.company_id', $companyId)
            ->where('l.accounting_account_id', $accountId)
            ->where('j.entry_date', '<', $first)
            ->whereIn('j.status', ['POSTED', 'REVERSED'])
            ->selectRaw('COALESCE(SUM(l.debit_local), 0) AS debit, COALESCE(SUM(l.credit_local), 0) AS credit')
            ->first();

        $opening = bcsub(
            bcadd((string) ($openingRow->debit ?? '0'), '0', 2),
            bcadd((string) ($openingRow->credit ?? '0'), '0', 2),
            2,
        );

        $rows = DB::table('journal_entry_lines as l')
            ->join('journal_entries as j', function ($join): void {
                $join->on('j.id', '=', 'l.journal_entry_id')
                    ->on('j.company_id', '=', 'l.company_id');
            })
            ->where('l.company_id', $companyId)
            ->where('j.company_id', $companyId)
            ->where('l.accounting_account_id', $accountId)
            ->whereBetween('j.entry_date', [$first, $last])
            ->whereIn('j.status', ['POSTED', 'REVERSED'])
            ->orderBy('j.entry_date')
            ->orderBy('j.id')
            ->orderBy('l.id')
            ->get([
                'l.id as line_id', 'j.id as entry_id', 'j.entry_number', 'j.entry_date',
                'j.description as entry_description', 'l.description as line_description',
                'l.debit_local', 'l.credit_local',
            ]);

        $periodDebit = '0.00';
        $periodCredit = '0.00';
        $movements = [];
        foreach ($rows as $row) {
            $debit = bcadd((string) $row->debit_local, '0', 2);
            $credit = bcadd((string) $row->credit_local, '0', 2);
            $periodDebit = bcadd($periodDebit, $debit, 2);
            $periodCredit = bcadd($periodCredit, $credit, 2);
            $movements[] = [
                'line_id' => (int) $row->line_id,
                'entry_id' => (int) $row->entry_id,
                'entry_number' => (string) $row->entry_number,
                'entry_date' => (string) $row->entry_date,
                'description' => (string) ($row->line_description ?: $row->entry_description),
                'debit' => $debit,
                'credit' => $credit,
                'net' => bcsub($debit, $credit, 2),
            ];
        }

        $closing = bcsub(bcadd($opening, $periodDebit, 2), $periodCredit, 2);

        return [
            'book_opening_balance' => $opening,
            'book_period_debit' => $periodDebit,
            'book_period_credit' => $periodCredit,
            'book_closing_balance' => $closing,
            'movements' => $movements,
        ];
    }

    /**
     * @param array{id: int, code: string, name: string, currency_mode: string} $account
     */
    private function summarize(array $account, string $lastDate, string $bookClosing, array $saved): array
    {
        $statement = bcadd((string) ($saved['statement_balance'] ?? '0'), '0', 2);
        $depositsInTransit = '0.00';
        $outstandingChecks = '0.00';
        $bankCharges = '0.00';
        $bankCredits = '0.00';

        foreach ($saved['bank_items'] ?? [] as $item) {
            $amount = bcadd((string) ($item['amount'] ?? '0'), '0', 2);
            match ($item['kind'] ?? '') {
                'DEPOSIT_IN_TRANSIT' => $depositsInTransit = bcadd($depositsInTransit, $amount, 2),
                'OUTSTANDING_CHECK' => $outstandingChecks = bcadd($outstandingChecks, $amount, 2),
                'BANK_CHARGE' => $bankCharges = bcadd($bankCharges, $amount, 2),
                'BANK_CREDIT' => $bankCredits = bcadd($bankCredits, $amount, 2),
                default => null,
            };
        }

        $adjustedBank = bcsub(bcadd($statement, $depositsInTransit, 2), $outstandingChecks, 2);
        $adjustedBook = bcsub(bcadd($bookClosing, $bankCredits, 2), $bankCharges, 2);
        $difference = bcsub($adjustedBank, $adjustedBook, 2);

        $lines = [];
        if (bccomp($bankCharges, '0.00', 2) > 0) {
            $lines[] = ['account' => '6391', 'debit' => $bankCharges, 'credit' => '0.00'];
            $lines[] = ['account' => $account['code'], 'debit' => '0.00', 'credit' => $bankCharges];
        }
        if (bccomp($bankCredits, '0.00', 2) > 0) {
            $lines[] = ['account' => $account['code'], 'debit' => $bankCredits, 'credit' => '0.00'];
            $lines[] = ['account' => '7721', 'debit' => '0.00', 'credit' => $bankCredits];
        }

        return [
            'book_closing_balance' => $bookClosing,
            'statement_balance' => $statement,
            'deposits_in_transit' => $depositsInTransit,
            'outstanding_checks' => $outstandingChecks,
            'bank_charges' => $bankCharges,
            'bank_credits' => $bankCredits,
            'adjusted_bank_balance' => $adjustedBank,
            'adjusted_book_balance' => $adjustedBook,
            'difference' => $difference,
            'is_balanced' => bccomp($difference, '0.00', 2) === 0,
            'adjustment_journal' => $lines === [] ? null : [
                'date' => $lastDate,
                'type' => 'ADJUSTMENT',
                'description' => 'Ajuste conciliación bancaria '.$account['code'].' · '.substr($lastDate, 0, 7),
                'lines' => $lines,
            ],
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function bounds(string $month): array
    {
        $first = CarbonImmutable::parse($month.'-01', 'America/Lima');

        return [$first->toDateString(), $first->endOfMonth()->toDateString()];
    }
}
