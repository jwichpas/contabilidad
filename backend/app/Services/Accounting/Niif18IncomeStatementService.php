<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Support\Tenant\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Estado de Resultados con las 5 categorías y 2 subtotales definidos por NIIF 18,
 * condicionado al marco contable adoptado en F7.0 (sin imponer NIIF 18 sobre NIIF PYMES o NPIF).
 */
final readonly class Niif18IncomeStatementService
{
    public function __construct(private TenantContext $tenant) {}

    public function build(string $asOf, string $mainActivity = 'STANDARD'): array
    {
        $companyId = $this->tenant->requireCompanyId(self::class);
        $year = (int) substr($asOf, 0, 4);
        $yearStart = $year.'-01-01';

        $currency = DB::table('company_settings as s')
            ->join('currencies as c', 'c.id', '=', 's.base_currency_id')
            ->where('s.company_id', $companyId)
            ->where('c.is_active', true)
            ->value('c.code');
        if (! is_string($currency) || $currency === '') {
            throw new ConflictHttpException('Configure la moneda funcional de la empresa antes de consultar estados financieros.');
        }

        $framework = $this->resolveFramework($companyId, $year);

        $periodMovement = "j.entry_date >= ? AND (CASE
            WHEN j.entry_type = 'REVERSAL' AND original.entry_date >= ?
                THEN original.entry_type
            ELSE j.entry_type END) NOT IN ('OPENING', 'CLOSING')";

        $rows = DB::table('journal_entry_lines as l')
            ->join('journal_entries as j', function ($join): void {
                $join->on('j.id', '=', 'l.journal_entry_id')->on('j.company_id', '=', 'l.company_id');
            })
            ->leftJoin('journal_entries as original', function ($join): void {
                $join->on('original.id', '=', 'j.reversed_entry_id')->on('original.company_id', '=', 'j.company_id');
            })
            ->join('accounting_accounts as a', function ($join): void {
                $join->on('a.id', '=', 'l.accounting_account_id')->on('a.company_id', '=', 'l.company_id');
            })
            ->where('l.company_id', $companyId)
            ->where('j.company_id', $companyId)
            ->where('a.company_id', $companyId)
            ->where('j.entry_date', '<=', $asOf)
            ->whereIn('j.status', ['POSTED', 'REVERSED'])
            ->whereIn('a.account_type', ['REVENUE', 'EXPENSE'])
            ->groupBy('a.id', 'a.code', 'a.name', 'a.account_type')
            ->orderBy('a.code')
            ->select('a.id', 'a.code', 'a.name', 'a.account_type')
            ->selectRaw("SUM(CASE WHEN $periodMovement THEN l.debit_local ELSE 0 END) AS period_debit", [$yearStart, $yearStart])
            ->selectRaw("SUM(CASE WHEN $periodMovement THEN l.credit_local ELSE 0 END) AS period_credit", [$yearStart, $yearStart])
            ->get();

        $categories = [
            'OPERATING' => ['label' => 'Categoría de Operación', 'lines' => [], 'subtotal' => '0.00'],
            'INVESTING' => ['label' => 'Categoría de Inversión', 'lines' => [], 'subtotal' => '0.00'],
            'FINANCING' => ['label' => 'Categoría de Financiación', 'lines' => [], 'subtotal' => '0.00'],
            'INCOME_TAX' => ['label' => 'Impuesto a las Ganancias', 'lines' => [], 'subtotal' => '0.00'],
            'DISCONTINUED_OPERATIONS' => ['label' => 'Operaciones Discontinuadas', 'lines' => [], 'subtotal' => '0.00'],
        ];

        $ledgerNetResult = '0.00';

        foreach ($rows as $row) {
            $code = (string) $row->code;
            // Excluir cuentas analíticas de función/cierre (79, 89, 9x) para evitar doble conteo con naturaleza (6x/7x)
            if (str_starts_with($code, '79') || str_starts_with($code, '89') || str_starts_with($code, '9')) {
                continue;
            }
            $debit = bcadd((string) $row->period_debit, '0', 2);
            $credit = bcadd((string) $row->period_credit, '0', 2);
            // Convención de signo del Estado de Resultados: ingresos positivos (+), gastos negativos (-)
            $net = bcsub($credit, $debit, 2);
            if (bccomp($net, '0.00', 2) === 0) {
                continue;
            }

            $category = $this->classifyAccount($code, $mainActivity);
            $categories[$category]['lines'][] = [
                'account_id' => (int) $row->id,
                'code' => $code,
                'name' => (string) $row->name,
                'amount' => $net,
            ];
            $categories[$category]['subtotal'] = bcadd($categories[$category]['subtotal'], $net, 2);
            $ledgerNetResult = bcadd($ledgerNetResult, $net, 2);
        }

        $operatingProfit = $categories['OPERATING']['subtotal'];
        $profitBeforeFinancingAndTax = bcadd($operatingProfit, $categories['INVESTING']['subtotal'], 2);
        $profitBeforeTax = bcadd($profitBeforeFinancingAndTax, $categories['FINANCING']['subtotal'], 2);
        $profitFromContinuing = bcadd($profitBeforeTax, $categories['INCOME_TAX']['subtotal'], 2);
        $netProfit = bcadd($profitFromContinuing, $categories['DISCONTINUED_OPERATIONS']['subtotal'], 2);

        return [
            'as_of' => $asOf,
            'fiscal_year' => $year,
            'currency' => $currency,
            'main_activity' => $mainActivity,
            'framework' => $framework,
            'presentation_mode' => $framework['niif_18_active'] ? 'NIIF_18_OFFICIAL' : 'NIIF_18_SIMULATION',
            'categories' => $categories,
            'subtotals' => [
                'operating_profit' => $operatingProfit,
                'profit_before_financing_and_tax' => $profitBeforeFinancingAndTax,
                'profit_before_tax' => $profitBeforeTax,
                'profit_from_continuing' => $profitFromContinuing,
                'net_profit' => $netProfit,
            ],
            'reconciliation' => [
                'ledger_net_result' => $ledgerNetResult,
                'difference' => bcsub($netProfit, $ledgerNetResult, 2),
                'reconciled' => bccomp($netProfit, $ledgerNetResult, 2) === 0,
            ],
        ];
    }

    private function classifyAccount(string $code, string $mainActivity): string
    {
        if (str_starts_with($code, '88')) {
            return 'INCOME_TAX';
        }
        if (str_starts_with($code, '6599') || str_starts_with($code, '7599')) {
            return 'DISCONTINUED_OPERATIONS';
        }
        if (str_starts_with($code, '67')) {
            return $mainActivity === 'FINANCING' ? 'OPERATING' : 'FINANCING';
        }
        if (str_starts_with($code, '77') || str_starts_with($code, '66')) {
            return $mainActivity === 'INVESTING' ? 'OPERATING' : 'INVESTING';
        }

        return 'OPERATING';
    }

    /**
     * @return array{framework_code: string|null, edition_code: string|null, niif_18_active: bool, notice: string}
     */
    private function resolveFramework(int $companyId, int $year): array
    {
        if (! Schema::hasTable('company_accounting_framework_revisions')) {
            return [
                'framework_code' => null,
                'edition_code' => null,
                'niif_18_active' => false,
                'notice' => 'Sin marco contable F7.0 adoptado. Se muestra simulación comparativa NIIF 18.',
            ];
        }

        $row = DB::table('company_accounting_framework_revisions')
            ->where('company_id', $companyId)
            ->where('fiscal_year', $year)
            ->orderByDesc('revision')
            ->first(['framework_code', 'edition_code', 'niif_18_enabled']);

        if ($row === null) {
            return [
                'framework_code' => null,
                'edition_code' => null,
                'niif_18_active' => false,
                'notice' => "No hay adopción de marco contable registrada para {$year}. Configure F7.0 en Historial fiscal.",
            ];
        }

        $active = $row->framework_code === 'NIIF_COMPLETAS' && (bool) $row->niif_18_enabled;

        return [
            'framework_code' => (string) $row->framework_code,
            'edition_code' => (string) $row->edition_code,
            'niif_18_active' => $active,
            'notice' => $active
                ? "Presentación NIIF 18 activa conforme a adopción {$row->framework_code} ({$row->edition_code})."
                : "El marco adoptado para {$year} es {$row->framework_code} ({$row->edition_code}). NIIF 18 no se impone sobre este marco; vista únicamente comparativa.",
        ];
    }
}
