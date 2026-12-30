<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Support\Tenant\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Generador de archivos TXT para Libros Electrónicos PLE SUNAT
 * (5.1 Diario, 6.1 Mayor, 8.1 Compras, 14.1 Ventas) con aritmética decimal exacta.
 */
final readonly class SunatPleExportService
{
    public const BOOKS = [
        '050100' => 'Libro Diario 5.1',
        '060100' => 'Libro Mayor 6.1',
        '080100' => 'Registro de Compras 8.1',
        '140100' => 'Registro de Ventas 14.1',
    ];

    public function __construct(private TenantContext $tenant) {}

    /**
     * @return array{filename: string, content: string, row_count: int}
     */
    public function generate(string $bookCode, string $month): array
    {
        if (! isset(self::BOOKS[$bookCode])) {
            throw ValidationException::withMessages(['book' => 'Código de libro PLE no soportado.']);
        }
        $companyId = $this->tenant->requireCompanyId(self::class);
        $ruc = (string) DB::table('companies')->where('id', $companyId)->value('tax_id');
        abort_unless(preg_match('/^\d{11}$/D', $ruc) === 1, 422, 'Configure el RUC de 11 dígitos de la empresa.');

        $period = str_replace('-', '', $month);
        $lines = match ($bookCode) {
            '050100' => $this->ledgerLines($companyId, $month, $period, false),
            '060100' => $this->ledgerLines($companyId, $month, $period, true),
            '080100' => $this->purchaseLines($companyId, $period),
            '140100' => $this->saleLines($companyId, $period),
        };

        $hasData = $lines === [] ? '0' : '1';
        $filename = "LE{$ruc}{$period}00{$bookCode}001{$hasData}11.txt";
        $content = $lines === [] ? '' : implode("\r\n", $lines)."\r\n";

        return ['filename' => $filename, 'content' => $content, 'row_count' => count($lines)];
    }

    /**
     * @return list<string>
     */
    private function ledgerLines(int $companyId, string $month, string $period, bool $orderByAccount): array
    {
        $first = CarbonImmutable::parse($month.'-01', 'America/Lima');
        $query = DB::table('journal_entry_lines as l')
            ->join('journal_entries as j', function ($join): void {
                $join->on('j.id', '=', 'l.journal_entry_id')
                    ->on('j.company_id', '=', 'l.company_id');
            })
            ->join('accounting_accounts as a', function ($join): void {
                $join->on('a.id', '=', 'l.accounting_account_id')
                    ->on('a.company_id', '=', 'l.company_id');
            })
            ->where('l.company_id', $companyId)
            ->where('j.company_id', $companyId)
            ->where('a.company_id', $companyId)
            ->whereBetween('j.entry_date', [$first->toDateString(), $first->endOfMonth()->toDateString()])
            ->where('j.status', 'POSTED');

        if ($orderByAccount) {
            $query->orderBy('a.code')->orderBy('j.entry_date')->orderBy('j.id')->orderBy('l.line_number');
        } else {
            $query->orderBy('j.entry_date')->orderBy('j.id')->orderBy('l.line_number');
        }

        $rows = $query->get([
            'j.id as entry_id', 'j.entry_number', 'j.entry_date', 'j.entry_type', 'j.currency',
            'j.description as entry_description', 'l.line_number', 'l.description as line_description',
            'l.debit_local', 'l.credit_local', 'a.code as account_code',
        ]);

        $lines = [];
        foreach ($rows as $row) {
            $prefix = match ($row->entry_type) {
                'OPENING' => 'A',
                'CLOSING' => 'C',
                default => 'M',
            };
            $date = $this->pleDate((string) $row->entry_date);
            $glosa = $this->cleanText((string) ($row->line_description ?: $row->entry_description), 200);
            $lines[] = implode('|', [
                $period.'00',
                (string) $row->entry_number,
                $prefix.str_pad((string) $row->line_number, 4, '0', STR_PAD_LEFT),
                (string) $row->account_code,
                '',
                '',
                (string) ($row->currency ?: 'PEN'),
                '',
                '',
                '00',
                '',
                '0',
                $date,
                '',
                $date,
                $glosa !== '' ? $glosa : 'ASIENTO CONTABLE',
                '',
                $this->money((string) $row->debit_local),
                $this->money((string) $row->credit_local),
                '',
                '1',
            ]).'|';
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function purchaseLines(int $companyId, string $period): array
    {
        $records = $this->taxRegisterRows($companyId, 'PURCHASE', $period);
        $lines = [];
        foreach ($records as $row) {
            $rate = $this->effectiveRate((string) $row->currency, (string) $row->exchange_rate);
            $base = $this->toPen((string) $row->taxable_amount, (string) $row->currency, $rate);
            $tax = $this->toPen((string) $row->tax_amount, (string) $row->currency, $rate);
            $total = $this->toPen((string) $row->total_amount, (string) $row->currency, $rate);
            $nonTaxable = bcsub(bcsub($total, $base, 2), $tax, 2);
            if (bccomp($nonTaxable, '0.00', 2) < 0) {
                $nonTaxable = '0.00';
            }
            $lines[] = implode('|', [
                $period.'00',
                (string) $row->entry_number,
                'M0001',
                $this->pleDate((string) $row->issue_date),
                $row->due_date ? $this->pleDate((string) $row->due_date) : '',
                (string) $row->document_type,
                $this->cleanText((string) $row->series, 20),
                '',
                $this->cleanText((string) $row->number, 20),
                '',
                (string) ($row->counterparty_identity_type ?: '6'),
                $this->cleanText((string) $row->counterparty_tax_id, 15),
                $this->cleanText((string) $row->counterparty_name, 100),
                $base,
                $tax,
                '0.00',
                '0.00',
                '0.00',
                '0.00',
                $nonTaxable,
                '0.00',
                '0.00',
                '0.00',
                $total,
                (string) $row->currency,
                (string) $row->currency === 'PEN' ? '1.000' : bcadd($rate, '0.0005', 3),
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '1',
            ]).'|';
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function saleLines(int $companyId, string $period): array
    {
        $records = $this->taxRegisterRows($companyId, 'SALE', $period);
        $lines = [];
        foreach ($records as $row) {
            $rate = $this->effectiveRate((string) $row->currency, (string) $row->exchange_rate);
            $base = $this->toPen((string) $row->taxable_amount, (string) $row->currency, $rate);
            $tax = $this->toPen((string) $row->tax_amount, (string) $row->currency, $rate);
            $total = $this->toPen((string) $row->total_amount, (string) $row->currency, $rate);
            $inafecto = bcsub(bcsub($total, $base, 2), $tax, 2);
            if (bccomp($inafecto, '0.00', 2) < 0) {
                $inafecto = '0.00';
            }
            $lines[] = implode('|', [
                $period.'00',
                (string) $row->entry_number,
                'M0001',
                $this->pleDate((string) $row->issue_date),
                $row->due_date ? $this->pleDate((string) $row->due_date) : '',
                (string) $row->document_type,
                $this->cleanText((string) $row->series, 20),
                $this->cleanText((string) $row->number, 20),
                '',
                (string) ($row->counterparty_identity_type ?: '6'),
                $this->cleanText((string) $row->counterparty_tax_id, 15),
                $this->cleanText((string) $row->counterparty_name, 100),
                '0.00',
                $base,
                '0.00',
                $tax,
                '0.00',
                '0.00',
                $inafecto,
                '0.00',
                '0.00',
                '0.00',
                '0.00',
                '0.00',
                $total,
                (string) $row->currency,
                (string) $row->currency === 'PEN' ? '1.000' : bcadd($rate, '0.0005', 3),
                '',
                '',
                '',
                '',
                '',
                '',
                '1',
            ]).'|';
        }

        return $lines;
    }

    /**
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function taxRegisterRows(int $companyId, string $module, string $period): \Illuminate\Support\Collection
    {
        abort_unless(Schema::hasTable('accounting_tax_register_entries'), 503, 'Falta aplicar las migraciones de Registros Tributarios SUNAT.');

        return DB::table('accounting_tax_register_entries as r')
            ->join('accounting_document_entries as d', function ($join): void {
                $join->on('d.id', '=', 'r.accounting_document_entry_id')
                    ->on('d.company_id', '=', 'r.company_id');
            })
            ->join('journal_entries as j', function ($join): void {
                $join->on('j.id', '=', 'd.journal_entry_id')
                    ->on('j.company_id', '=', 'd.company_id');
            })
            ->where('r.company_id', $companyId)
            ->where('r.module', $module)
            ->where('r.tax_period', $period)
            ->where('j.status', 'POSTED')
            ->orderBy('d.issue_date')
            ->orderBy('d.id')
            ->get([
                'j.entry_number', 'd.document_type', 'd.series', 'd.number', 'd.issue_date',
                'd.currency', 'd.exchange_rate', 'd.taxable_amount', 'd.tax_amount', 'd.total_amount',
                'r.due_date', 'r.counterparty_identity_type', 'r.counterparty_tax_id', 'r.counterparty_name',
            ]);
    }

    private function effectiveRate(string $currency, string $rate): string
    {
        return $currency === 'PEN' || bccomp($rate, '0', 6) <= 0 ? '1.000000' : $rate;
    }

    private function toPen(string $amount, string $currency, string $rate): string
    {
        return $currency === 'PEN' ? $this->money($amount) : bcadd(bcmul($amount, $rate, 6), '0.005', 2);
    }

    private function money(string $value): string
    {
        return bcadd($value, '0.005', 2);
    }

    private function pleDate(string $isoDate): string
    {
        return CarbonImmutable::parse($isoDate)->format('d/m/Y');
    }

    private function cleanText(string $value, int $maxLength): string
    {
        $clean = trim(str_replace(['|', "\r", "\n"], ' ', $value));

        return mb_substr($clean, 0, $maxLength);
    }
}
