<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Company;

use App\Services\Accounting\AccountingFrameworkCatalog;
use App\Support\Tenant\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final readonly class CompanyAccountingFrameworkController
{
    private const TABLE = 'company_accounting_framework_revisions';

    public function __construct(
        private TenantContext $tenant,
        private AccountingFrameworkCatalog $catalog,
    ) {}

    public function show(Request $request, int $year): JsonResponse
    {
        abort_unless(Schema::hasTable(self::TABLE), 503, 'Aplique la migración de marco contable financiero.');
        abort_if($year < 2020 || $year > 2100, 422, 'Ejercicio fuera de rango.');
        $companyId = $this->tenant->requireCompanyId(self::class);

        $latest = DB::table(self::TABLE)
            ->where('company_id', $companyId)
            ->where('fiscal_year', $year)
            ->orderByDesc('revision')
            ->first();

        $history = DB::table(self::TABLE)
            ->where('company_id', $companyId)
            ->where('fiscal_year', $year)
            ->orderByDesc('revision')
            ->limit(20)
            ->get(['revision', 'framework_code', 'edition_code', 'early_adoption', 'niif_18_enabled', 'niif_19_enabled', 'approval_reference', 'created_at']);

        $assessment = $latest ? json_decode((string) $latest->assessment, true, 512, JSON_THROW_ON_ERROR) : null;
        $revenueUit = (string) ($request->query('annual_revenue_uit', $assessment['annual_revenue_uit'] ?? '500.00'));
        if (! preg_match('/^\d{1,9}(\.\d{1,2})?$/D', $revenueUit)) {
            $revenueUit = '500.00';
        }
        $publicAccountability = filter_var($request->query('has_public_accountability', $assessment['has_public_accountability'] ?? false), FILTER_VALIDATE_BOOLEAN);
        $eligibleSubsidiary = filter_var($request->query('is_eligible_subsidiary', $assessment['is_eligible_subsidiary'] ?? false), FILTER_VALIDATE_BOOLEAN);

        return response()->json(['data' => [
            'fiscal_year' => $year,
            'revision' => (int) ($latest->revision ?? 0),
            'active' => $latest ? [
                'framework_code' => (string) $latest->framework_code,
                'edition_code' => (string) $latest->edition_code,
                'early_adoption' => (bool) $latest->early_adoption,
                'niif_18_enabled' => (bool) $latest->niif_18_enabled,
                'niif_19_enabled' => (bool) $latest->niif_19_enabled,
                'approval_reference' => (string) $latest->approval_reference,
                'assessment' => $assessment,
            ] : null,
            'recommendation' => $this->catalog->recommend($year, $revenueUit, $publicAccountability, $eligibleSubsidiary),
            'catalog' => AccountingFrameworkCatalog::FRAMEWORKS,
            'history' => $history,
        ]], 200, ['Cache-Control' => 'no-store']);
    }

    public function save(Request $request, int $year): JsonResponse
    {
        abort_unless(Schema::hasTable(self::TABLE), 503, 'Aplique la migración de marco contable financiero.');
        abort_if($year < 2020 || $year > 2100, 422, 'Ejercicio fuera de rango.');
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:0'],
            'framework_code' => ['required', 'in:NIIF_COMPLETAS,NIIF_PYMES,NPIF_PERU'],
            'edition_code' => ['required', 'string', 'max:32'],
            'early_adoption' => ['required', 'boolean'],
            'niif_18_enabled' => ['required', 'boolean'],
            'niif_19_enabled' => ['required', 'boolean'],
            'annual_revenue_uit' => ['required', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/D'],
            'has_public_accountability' => ['required', 'boolean'],
            'is_eligible_subsidiary' => ['required', 'boolean'],
            'approval_reference' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $validated = $this->catalog->validateSelection(
            $year,
            $data['framework_code'],
            $data['edition_code'],
            (bool) $data['early_adoption'],
            (bool) $data['niif_18_enabled'],
            (bool) $data['niif_19_enabled'],
            (bool) $data['has_public_accountability'],
            (bool) $data['is_eligible_subsidiary'],
        );

        $assessment = $validated + [
            'annual_revenue_uit' => bcadd($data['annual_revenue_uit'], '0', 2),
            'has_public_accountability' => (bool) $data['has_public_accountability'],
            'is_eligible_subsidiary' => (bool) $data['is_eligible_subsidiary'],
        ];

        $companyId = $this->tenant->requireCompanyId(self::class);
        $expected = (int) $data['expected_revision'];

        DB::transaction(function () use ($companyId, $year, $expected, $data, $assessment, $request): void {
            DB::table('companies')->where('id', $companyId)->lockForUpdate()->first();
            $current = (int) (DB::table(self::TABLE)
                ->where('company_id', $companyId)
                ->where('fiscal_year', $year)
                ->orderByDesc('revision')
                ->value('revision') ?? 0);
            abort_if($current !== $expected, 409, 'El marco contable del ejercicio cambió. Vuelva a cargar.');

            DB::table(self::TABLE)->insert([
                'company_id' => $companyId,
                'fiscal_year' => $year,
                'revision' => $current + 1,
                'framework_code' => $data['framework_code'],
                'edition_code' => $data['edition_code'],
                'early_adoption' => (bool) $data['early_adoption'],
                'niif_18_enabled' => (bool) $data['niif_18_enabled'],
                'niif_19_enabled' => (bool) $data['niif_19_enabled'],
                'assessment' => json_encode($assessment, JSON_THROW_ON_ERROR),
                'approval_reference' => trim($data['approval_reference']),
                'created_by' => $request->user()->id,
                'created_at' => now(),
            ]);
        });

        return $this->show($request, $year);
    }
}
