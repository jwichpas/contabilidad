<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Support\Tenant\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Auxiliar de Cuentas por Cobrar (12/13) y Cuentas por Pagar (42/43) con antigüedad
 * de saldos derivada exclusivamente del Libro Diario (fuente única de verdad).
 */
final readonly class ReceivablesPayablesService
{
    public function __construct(private TenantContext $tenant) {}

    public function report(string $kind, string $asOfDate, ?int $entityId = null, bool $onlyOpen = true): array
    {
        $companyId = $this->tenant->requireCompanyId(self::class);
        $isReceivable = $kind === 'receivables';
        $prefixes = $isReceivable ? ['12%', '13%'] : ['42%', '43%'];
        $cutoff = CarbonImmutable::parse($asOfDate, 'America/Lima');

        $query = DB::table('journal_entry_lines as l')
            ->join('journal_entries as j', function ($join): void {
                $join->on('j.id', '=', 'l.journal_entry_id')
                    ->on('j.company_id', '=', 'l.company_id');
            })
            ->join('accounting_accounts as a', function ($join): void {
                $join->on('a.id', '=', 'l.accounting_account_id')
                    ->on('a.company_id', '=', 'l.company_id');
            })
            ->leftJoin('entities as e', function ($join): void {
                $join->on('e.id', '=', 'l.entity_id')
                    ->on('e.company_id', '=', 'l.company_id');
            })
            ->where('l.company_id', $companyId)
            ->where('j.company_id', $companyId)
            ->where('a.company_id', $companyId)
            ->where('j.entry_date', '<=', $asOfDate)
            ->whereIn('j.status', ['POSTED', 'REVERSED'])
            ->where(function ($q) use ($prefixes): void {
                $q->where('a.code', 'like', $prefixes[0])
                    ->orWhere('a.code', 'like', $prefixes[1]);
            });

        if ($entityId !== null) {
            $query->where('l.entity_id', $entityId);
        }

        $rows = $query
            ->orderBy('e.legal_name')
            ->orderBy('a.code')
            ->orderBy('j.entry_date')
            ->orderBy('j.id')
            ->get([
                'l.entity_id', 'e.tax_id', 'e.legal_name',
                'a.id as account_id', 'a.code as account_code', 'a.name as account_name',
                'j.entry_date', 'j.entry_number', 'l.debit_local', 'l.credit_local',
            ]);

        $groups = [];
        foreach ($rows as $row) {
            $key = ($row->entity_id ?? 0).':'.$row->account_id;
            $debit = bcadd((string) $row->debit_local, '0', 2);
            $credit = bcadd((string) $row->credit_local, '0', 2);
            $delta = $isReceivable ? bcsub($debit, $credit, 2) : bcsub($credit, $debit, 2);

            if (! isset($groups[$key])) {
                $groups[$key] = [
                    'entity_id' => $row->entity_id !== null ? (int) $row->entity_id : null,
                    'tax_id' => (string) ($row->tax_id ?? 'SIN-ANEXO'),
                    'legal_name' => (string) ($row->legal_name ?? 'Sin tercero asignado'),
                    'account_id' => (int) $row->account_id,
                    'account_code' => (string) $row->account_code,
                    'account_name' => (string) $row->account_name,
                    'debit_total' => '0.00',
                    'credit_total' => '0.00',
                    'balance' => '0.00',
                    'oldest_open_date' => null,
                    'last_movement_date' => (string) $row->entry_date,
                    'movement_count' => 0,
                ];
            }

            $groups[$key]['debit_total'] = bcadd($groups[$key]['debit_total'], $debit, 2);
            $groups[$key]['credit_total'] = bcadd($groups[$key]['credit_total'], $credit, 2);
            $groups[$key]['balance'] = bcadd($groups[$key]['balance'], $delta, 2);
            $groups[$key]['movement_count']++;
            if ((string) $row->entry_date > $groups[$key]['last_movement_date']) {
                $groups[$key]['last_movement_date'] = (string) $row->entry_date;
            }
            if (bccomp($delta, '0.00', 2) > 0 && ($groups[$key]['oldest_open_date'] === null || (string) $row->entry_date < $groups[$key]['oldest_open_date'])) {
                $groups[$key]['oldest_open_date'] = (string) $row->entry_date;
            }
        }

        $aging = [
            'current' => '0.00',
            'days_1_30' => '0.00',
            'days_31_60' => '0.00',
            'days_61_90' => '0.00',
            'days_over_90' => '0.00',
            'total_open' => '0.00',
        ];
        $items = [];

        foreach ($groups as $group) {
            if ($onlyOpen && bccomp($group['balance'], '0.00', 2) === 0) {
                continue;
            }
            $refDate = $group['oldest_open_date'] ?? $group['last_movement_date'];
            $daysOld = max(0, (int) CarbonImmutable::parse($refDate, 'America/Lima')->diffInDays($cutoff, false));
            $bucket = match (true) {
                $daysOld <= 0 => 'current',
                $daysOld <= 30 => 'days_1_30',
                $daysOld <= 60 => 'days_31_60',
                $daysOld <= 90 => 'days_61_90',
                default => 'days_over_90',
            };
            if (bccomp($group['balance'], '0.00', 2) > 0) {
                $aging[$bucket] = bcadd($aging[$bucket], $group['balance'], 2);
                $aging['total_open'] = bcadd($aging['total_open'], $group['balance'], 2);
            }

            $absBalance = ltrim($group['balance'], '-');
            $settlementJournal = bccomp($group['balance'], '0.00', 2) > 0 ? [
                'date' => $asOfDate,
                'type' => 'ADJUSTMENT',
                'description' => ($isReceivable ? 'Cobranza ' : 'Pago ').$group['legal_name'].' · '.$group['account_code'],
                'lines' => $isReceivable ? [
                    ['account' => '1041', 'debit' => $absBalance, 'credit' => '0.00'],
                    ['account' => $group['account_code'], 'debit' => '0.00', 'credit' => $absBalance],
                ] : [
                    ['account' => $group['account_code'], 'debit' => $absBalance, 'credit' => '0.00'],
                    ['account' => '1041', 'debit' => '0.00', 'credit' => $absBalance],
                ],
            ] : null;

            $items[] = $group + [
                'days_old' => $daysOld,
                'aging_bucket' => $bucket,
                'settlement_journal' => $settlementJournal,
            ];
        }

        usort($items, static fn (array $a, array $b): int => bccomp($b['balance'], $a['balance'], 2) ?: strcmp($a['legal_name'], $b['legal_name']));

        return [
            'kind' => $kind,
            'as_of' => $asOfDate,
            'currency' => 'PEN',
            'aging' => $aging,
            'count' => count($items),
            'items' => $items,
        ];
    }

    public function toCsv(array $report): string
    {
        $rows = [[
            'RUC/DNI', 'Tercero', 'Cuenta', 'Nombre cuenta', 'Debe PEN', 'Haber PEN',
            'Saldo PEN', 'Fecha referencia', 'Días', 'Tramo antigüedad',
        ]];
        foreach ($report['items'] as $item) {
            $rows[] = [
                $item['tax_id'],
                $item['legal_name'],
                $item['account_code'],
                $item['account_name'],
                $item['debit_total'],
                $item['credit_total'],
                $item['balance'],
                $item['oldest_open_date'] ?? $item['last_movement_date'],
                (string) $item['days_old'],
                $item['aging_bucket'],
            ];
        }

        $escape = static function (string $cell): string {
            $unsafe = preg_match('/^[\s\xEF\xBB\xBF]*[=+\-@]/', $cell) === 1 && ! preg_match('/^-?\d+(?:\.\d+)?$/', $cell);

            return '"'.($unsafe ? "'" : '').str_replace('"', '""', $cell).'"';
        };

        return "\xEF\xBB\xBF".implode("\r\n", array_map(
            static fn (array $row): string => implode(',', array_map($escape, $row)),
            $rows,
        ))."\r\n";
    }
}
