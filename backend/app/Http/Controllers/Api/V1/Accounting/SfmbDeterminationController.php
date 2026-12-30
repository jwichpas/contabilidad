<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Accounting;

use App\Services\Accounting\SfmbDeterminationCalculator;
use App\Support\Tenant\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final readonly class SfmbDeterminationController
{
    private const TABLE = 'company_sfmb_revisions';
    private const MONEY = ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,2})?$/D'];

    public function __construct(
        private TenantContext $tenant,
        private SfmbDeterminationCalculator $calculator,
    ) {}

    public function show(string $month): JsonResponse
    {
        abort_unless(Schema::hasTable(self::TABLE), 503, 'Aplique la migración de SFE/SFMB.');
        $companyId = $this->tenant->requireCompanyId(self::class);
        $period = CarbonImmutable::parse($month.'-01', 'America/Lima');
        $latest = DB::table(self::TABLE)
            ->where('company_id', $companyId)
            ->where('period', $period->toDateString())
            ->orderByDesc('revision')
            ->first();

        $previous = DB::table(self::TABLE)
            ->where('company_id', $companyId)
            ->where('period', $period->subMonth()->toDateString())
            ->orderByDesc('revision')
            ->first();
        $prevResult = $previous ? json_decode((string) $previous->result, true, 512, JSON_THROW_ON_ERROR) : null;

        $suggestedCarryover = $prevResult !== null
            ? ($prevResult['regime_mode'] === 'LOCAL_ONLY' ? ($prevResult['igv_credito_arrastrable'] ?? '0.00') : ($prevResult['sfe_arrastrado'] ?? '0.00'))
            : '0.00';
        $suggestedUnusedLimit = $prevResult['unused_limit_carryover'] ?? '0.00';

        return response()->json(['data' => [
            'period' => $month,
            'revision' => (int) ($latest->revision ?? 0),
            'inputs' => $latest ? json_decode((string) $latest->inputs, true, 512, JSON_THROW_ON_ERROR) : [
                'igv_rate' => '18.00',
                'igv_bruto_local' => '0.00',
                'credit_eligible_current' => '0.00',
                'prior_sfe_carryover' => $suggestedCarryover,
                'prior_unused_limit' => $suggestedUnusedLimit,
                'export_goods_fob' => '0.00',
                'export_services_amount' => '0.00',
                'service_registry_verified' => true,
                'reference' => '',
            ],
            'result' => $latest ? json_decode((string) $latest->result, true, 512, JSON_THROW_ON_ERROR) : null,
            'applications' => $latest ? json_decode((string) $latest->applications, true, 512, JSON_THROW_ON_ERROR) : [],
            'previous_carryover' => [
                'sfe' => $suggestedCarryover,
                'unused_limit' => $suggestedUnusedLimit,
            ],
        ]], 200, ['Cache-Control' => 'no-store']);
    }

    public function save(Request $request, string $month): JsonResponse
    {
        abort_unless(Schema::hasTable(self::TABLE), 503, 'Aplique la migración de SFE/SFMB.');
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:0'],
            'inputs' => ['required', 'array:igv_rate,igv_bruto_local,credit_eligible_current,prior_sfe_carryover,prior_unused_limit,export_goods_fob,export_services_amount,service_registry_verified,reference'],
            'inputs.igv_rate' => ['required', 'string', 'regex:/^\d{1,2}(\.\d{1,2})?$/D', 'numeric', 'between:1,30'],
            'inputs.igv_bruto_local' => self::MONEY,
            'inputs.credit_eligible_current' => self::MONEY,
            'inputs.prior_sfe_carryover' => self::MONEY,
            'inputs.prior_unused_limit' => self::MONEY,
            'inputs.export_goods_fob' => self::MONEY,
            'inputs.export_services_amount' => self::MONEY,
            'inputs.service_registry_verified' => ['required', 'boolean'],
            'inputs.reference' => ['nullable', 'string', 'max:500'],
            'applications' => ['present', 'array', 'list', 'max:50'],
            'applications.*' => ['array:type,status,amount,form_code,reference'],
            'applications.*.type' => ['required', 'in:COMPENSACION_IR,COMPENSACION_OTROS,DEVOLUCION'],
            'applications.*.status' => ['required', 'in:BORRADOR,ENVIADO,OBSERVADO,APROBADO,COBRADO,ANULADO'],
            'applications.*.amount' => [...self::MONEY, 'numeric', 'gt:0'],
            'applications.*.form_code' => ['required', 'string', 'max:40'],
            'applications.*.reference' => ['required', 'string', 'max:250'],
        ]);

        $inputs = $data['inputs'];
        $applications = $data['applications'];
        $result = $this->calculator->calculate($inputs, $applications);

        $companyId = $this->tenant->requireCompanyId(self::class);
        $periodDate = $month.'-01';
        $expected = (int) $data['expected_revision'];

        DB::transaction(function () use ($companyId, $periodDate, $expected, $inputs, $result, $applications, $request): void {
            DB::table('companies')->where('id', $companyId)->lockForUpdate()->first();
            $current = (int) (DB::table(self::TABLE)
                ->where('company_id', $companyId)
                ->where('period', $periodDate)
                ->orderByDesc('revision')
                ->value('revision') ?? 0);
            abort_if($current !== $expected, 409, 'La determinación SFE/SFMB cambió. Vuelva a cargar el periodo.');

            DB::table(self::TABLE)->insert([
                'company_id' => $companyId,
                'period' => $periodDate,
                'revision' => $current + 1,
                'inputs' => json_encode($inputs, JSON_THROW_ON_ERROR),
                'result' => json_encode($result, JSON_THROW_ON_ERROR),
                'applications' => json_encode($applications, JSON_THROW_ON_ERROR),
                'created_by' => $request->user()->id,
                'created_at' => now(),
            ]);
        });

        return $this->show($month);
    }
}
