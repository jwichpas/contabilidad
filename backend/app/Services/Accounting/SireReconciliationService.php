<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Support\Tenant\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Conciliador de propuesta SIRE (RCE / RVIE) contra registros tributarios locales contabilizados.
 * Acepta líneas delimitadas por '|' (formato compacto tipo|serie|numero|ruc|fecha|base|igv|total
 * o propuesta estándar SIRE SUNAT).
 */
final readonly class SireReconciliationService
{
    public function __construct(private TenantContext $tenant) {}

    public function reconcile(string $module, string $period, string $proposalText): array
    {
        abort_unless(Schema::hasTable('accounting_tax_register_entries'), 503, 'Falta aplicar las migraciones de Registros Tributarios SUNAT.');
        $companyId = $this->tenant->requireCompanyId(self::class);
        $kind = $module === 'purchases' ? 'PURCHASE' : 'SALE';

        [$sireByKey, $duplicates, $sireTotal] = $this->parseProposal($proposalText);
        [$erpByKey, $erpTotal] = $this->loadErpRecords($companyId, $kind, $period);

        $matched = [];
        $mismatches = [];
        $onlyInSire = [];
        $onlyInErp = [];

        foreach ($sireByKey as $key => $sireRow) {
            if (! isset($erpByKey[$key])) {
                $onlyInSire[] = $sireRow;
                continue;
            }
            $erpRow = $erpByKey[$key];
            $diffTotal = bcsub($sireRow['total'], $erpRow['total'], 2);
            $diffTax = bcsub($sireRow['tax'], $erpRow['tax'], 2);
            if (bccomp($diffTotal, '0.00', 2) === 0 && bccomp($diffTax, '0.00', 2) === 0) {
                $matched[] = [
                    'key' => $key,
                    'document' => $sireRow['document'],
                    'tax_id' => $sireRow['tax_id'],
                    'entry_number' => $erpRow['entry_number'],
                    'total' => $erpRow['total'],
                    'tax' => $erpRow['tax'],
                ];
            } else {
                $mismatches[] = [
                    'key' => $key,
                    'document' => $sireRow['document'],
                    'tax_id' => $sireRow['tax_id'],
                    'entry_number' => $erpRow['entry_number'],
                    'sire_total' => $sireRow['total'],
                    'erp_total' => $erpRow['total'],
                    'diff_total' => $diffTotal,
                    'sire_tax' => $sireRow['tax'],
                    'erp_tax' => $erpRow['tax'],
                    'diff_tax' => $diffTax,
                ];
            }
        }

        foreach ($erpByKey as $key => $erpRow) {
            if (! isset($sireByKey[$key])) {
                $onlyInErp[] = $erpRow;
            }
        }

        return [
            'module' => $kind,
            'period' => $period,
            'summary' => [
                'sire_count' => count($sireByKey),
                'erp_count' => count($erpByKey),
                'matched_count' => count($matched),
                'mismatch_count' => count($mismatches),
                'only_in_sire_count' => count($onlyInSire),
                'only_in_erp_count' => count($onlyInErp),
                'duplicate_sire_count' => count($duplicates),
                'sire_total' => $sireTotal,
                'erp_total' => $erpTotal,
                'difference_total' => bcsub($sireTotal, $erpTotal, 2),
            ],
            'matched' => $matched,
            'mismatches' => $mismatches,
            'only_in_sire' => $onlyInSire,
            'only_in_erp' => $onlyInErp,
            'duplicates_in_sire' => $duplicates,
        ];
    }

    /**
     * @return array{0: array<string, array<string, string>>, 1: list<array<string, string>>, 2: string}
     */
    private function parseProposal(string $proposalText): array
    {
        $rawLines = preg_split('/\r\n|\r|\n/', trim($proposalText)) ?: [];
        $byKey = [];
        $duplicates = [];
        $totalSum = '0.00';

        foreach ($rawLines as $index => $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = array_map('trim', explode('|', $line));
            // Skip header row if non-numeric header detected
            if ($index === 0 && ! preg_match('/^\d/', $parts[0] ?? '')) {
                continue;
            }
            if (count($parts) < 8) {
                throw ValidationException::withMessages([
                    'proposal_text' => 'Línea '.($index + 1).' inválida: se esperan al menos 8 campos separados por | (tipo|serie|numero|ruc|fecha|base|igv|total).',
                ]);
            }

            // Detect standard SIRE (starts with RUC 11 digits) vs compact format (starts with doc type 2 digits)
            if (preg_match('/^\d{11}$/', $parts[0]) && count($parts) >= 25) {
                $docType = $parts[6];
                $series = $parts[7];
                $number = $parts[9];
                $taxId = $parts[12];
                $issueDate = $parts[4];
                $base = $this->parseMoney($parts[14], $index + 1);
                $tax = $this->parseMoney($parts[15], $index + 1);
                $total = $this->parseMoney($parts[24], $index + 1);
            } else {
                $docType = $parts[0];
                $series = $parts[1];
                $number = $parts[2];
                $taxId = $parts[3];
                $issueDate = $parts[4];
                $base = $this->parseMoney($parts[5], $index + 1);
                $tax = $this->parseMoney($parts[6], $index + 1);
                $total = $this->parseMoney($parts[7], $index + 1);
            }

            $key = $this->documentKey($docType, $series, $number, $taxId);
            $row = [
                'key' => $key,
                'document' => sprintf('%s-%s-%s', $docType, strtoupper($series), ltrim($number, '0') ?: '0'),
                'tax_id' => $taxId,
                'issue_date' => $issueDate,
                'base' => $base,
                'tax' => $tax,
                'total' => $total,
            ];
            if (isset($byKey[$key])) {
                $duplicates[] = $row;
                continue;
            }
            $byKey[$key] = $row;
            $totalSum = bcadd($totalSum, $total, 2);
        }

        return [$byKey, $duplicates, $totalSum];
    }

    /**
     * @return array{0: array<string, array<string, string>>, 1: string}
     */
    private function loadErpRecords(int $companyId, string $kind, string $period): array
    {
        $rows = DB::table('accounting_tax_register_entries as r')
            ->join('accounting_document_entries as d', function ($join): void {
                $join->on('d.id', '=', 'r.accounting_document_entry_id')
                    ->on('d.company_id', '=', 'r.company_id');
            })
            ->join('journal_entries as j', function ($join): void {
                $join->on('j.id', '=', 'd.journal_entry_id')
                    ->on('j.company_id', '=', 'd.company_id');
            })
            ->where('r.company_id', $companyId)
            ->where('r.module', $kind)
            ->where('r.tax_period', $period)
            ->where('j.status', 'POSTED')
            ->orderBy('d.issue_date')
            ->orderBy('d.id')
            ->get([
                'j.entry_number', 'd.document_type', 'd.series', 'd.number', 'd.issue_date',
                'd.currency', 'd.exchange_rate', 'd.taxable_amount', 'd.tax_amount', 'd.total_amount',
                'r.counterparty_tax_id', 'r.counterparty_name',
            ]);

        $byKey = [];
        $totalSum = '0.00';
        foreach ($rows as $row) {
            $currency = (string) $row->currency;
            $rate = $currency === 'PEN' || bccomp((string) $row->exchange_rate, '0', 6) <= 0 ? '1.000000' : (string) $row->exchange_rate;
            $toPen = static fn (string $v): string => $currency === 'PEN' ? bcadd($v, '0.005', 2) : bcadd(bcmul($v, $rate, 6), '0.005', 2);
            $base = $toPen((string) $row->taxable_amount);
            $tax = $toPen((string) $row->tax_amount);
            $total = $toPen((string) $row->total_amount);

            $key = $this->documentKey((string) $row->document_type, (string) $row->series, (string) $row->number, (string) $row->counterparty_tax_id);
            $byKey[$key] = [
                'key' => $key,
                'document' => sprintf('%s-%s-%s', $row->document_type, strtoupper((string) $row->series), ltrim((string) $row->number, '0') ?: '0'),
                'tax_id' => (string) $row->counterparty_tax_id,
                'counterparty_name' => (string) $row->counterparty_name,
                'entry_number' => (string) $row->entry_number,
                'issue_date' => (string) $row->issue_date,
                'base' => $base,
                'tax' => $tax,
                'total' => $total,
            ];
            $totalSum = bcadd($totalSum, $total, 2);
        }

        return [$byKey, $totalSum];
    }

    private function documentKey(string $docType, string $series, string $number, string $taxId): string
    {
        return sprintf(
            '%s|%s|%s|%s',
            str_pad(trim($docType), 2, '0', STR_PAD_LEFT),
            strtoupper(trim($series)),
            ltrim(trim($number), '0') ?: '0',
            trim($taxId),
        );
    }

    private function parseMoney(string $raw, int $lineNumber): string
    {
        $clean = str_replace(',', '', trim($raw));
        if (! preg_match('/^-?\d{1,12}(\.\d{1,4})?$/D', $clean)) {
            throw ValidationException::withMessages([
                'proposal_text' => "Importe inválido ('{$raw}') en la línea {$lineNumber} de la propuesta SIRE.",
            ]);
        }

        return bcadd($clean, '0.005', 2);
    }
}
