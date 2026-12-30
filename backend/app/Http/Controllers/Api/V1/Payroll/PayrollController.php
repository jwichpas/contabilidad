<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Payroll;

use App\Services\Payroll\FifthCategoryTaxCalculator;
use App\Services\Payroll\PayrollBenefitBatch;
use App\Services\Payroll\PayrollCalculation;
use App\Services\Payroll\PayrollExports;
use App\Services\Payroll\PayrollLedger;
use App\Services\Payroll\PayrollParameters;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final readonly class PayrollController
{
    private const MONEY = ['required', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/D'];
    private const RATE = ['required', 'string', 'regex:/^\d{1,2}(\.\d{1,4})?$/D', 'numeric', 'between:0,10'];
    private const REVISION = ['required', 'integer', 'min:0'];

    public function __construct(
        private PayrollLedger $ledger,
        private PayrollCalculation $calculation,
        private PayrollParameters $parameters,
        private PayrollBenefitBatch $benefitBatch,
        private FifthCategoryTaxCalculator $fifthCategory,
    ) {}

    public function show(string $month): JsonResponse
    {
        $eligible = $this->eligible($month);
        $daily = $this->ledger->records('day', $month.'-');
        $attendance = $this->ledger->records('attendance', $month.'-');
        $versions = $this->dayVersions($daily);
        $pending = [];
        foreach ($eligible as $person) {
            $code = $person['data']['code'];
            $issue = $this->attendanceIssue($person, $attendance["$month-$code"] ?? null, $versions[$code] ?? []);
            if ($issue !== null) {
                $pending[] = ['worker' => $code, 'message' => $issue];
            }
        }

        $payroll = $this->ledger->latest('payroll', $month);
        $parameters = $this->parameters->forMonth($month);

        return $this->json([
            'workers' => array_values($this->ledger->records('worker')),
            'eligible' => array_values($eligible),
            'daily' => array_values($daily),
            'attendance' => array_values($attendance),
            'attendance_pending' => $pending,
            'payroll_inputs' => array_values($this->ledger->records('payroll_input', $month.'-')),
            'fifth_category' => $this->fifthCategorySuggestions($month, $eligible, $parameters),
            'parameters' => $parameters,
            'parameters_changed' => $payroll !== null && ! $payroll['data']['approved']
                && ($payroll['data']['parameters']['revisions'] ?? []) != $parameters['revisions'],
            'vacations' => array_values($this->ledger->records('vacation')),
            'benefits' => array_values($this->ledger->records('benefit', $month.'-')),
            'settlements' => array_values($this->ledger->records('settlement', $month.'-')),
            'posting' => $this->ledger->latest('posting', $month),
            'payroll' => $payroll,
        ]);
    }

    /**
     * @param array<string, array<string, mixed>> $eligible
     * @param array<string, mixed> $parameters
     * @return array<string, array<string, mixed>>
     */
    private function fifthCategorySuggestions(string $month, array $eligible, array $parameters): array
    {
        $uit = $parameters['uit'] ?? null;
        if ($uit === null || $eligible === []) {
            return [];
        }

        $year = substr($month, 0, 4);
        $monthNumber = (int) substr($month, 5, 2);
        $priorTaxable = [];
        $priorWithheld = [];

        foreach ($this->ledger->records('payroll', $year.'-') as $periodRef => $record) {
            if (! ($record['data']['approved'] ?? false)) {
                continue;
            }
            $m = (int) substr($periodRef, 5, 2);
            if ($m < 1 || $m >= $monthNumber) {
                continue;
            }
            foreach ($record['data']['rows'] ?? [] as $row) {
                $code = $row['worker']['code'] ?? null;
                if ($code === null) {
                    continue;
                }
                $priorTaxable[$code] = bcadd($priorTaxable[$code] ?? '0.00', (string) ($row['amounts']['pensionable'] ?? '0.00'), 2);
                $priorWithheld[$code][$m] = bcadd($priorWithheld[$code][$m] ?? '0.00', (string) ($row['amounts']['income_tax'] ?? '0.00'), 2);
            }
        }

        $suggestions = [];
        foreach ($eligible as $person) {
            $worker = $person['data'];
            $code = $worker['code'];
            $family = ($worker['family_allowance'] ?? false) ? ($parameters['family_allowance'] ?? '0.00') : '0.00';
            $monthlyOrdinary = bcadd((string) $worker['salary'], (string) $family, 2);
            $suggestions[$code] = $this->fifthCategory->calculate(
                $monthNumber,
                (string) $uit,
                $monthlyOrdinary,
                $priorTaxable[$code] ?? '0.00',
                $priorWithheld[$code] ?? [],
            );
        }

        return $suggestions;
    }

    public function parameterHistory(): JsonResponse
    {
        return $this->json($this->parameters->history());
    }

    public function parameter(Request $request, string $kind, string $period): JsonResponse
    {
        $request->merge(['period' => $period]);
        $monthly = 'regex:/^20[0-9]{2}-(0[1-9]|1[0-2])$/D';
        $annual = 'regex:/^20[0-9]{2}$/D';
        $rates = ['required', 'string', 'regex:/^\d{1,2}(\.\d{1,4})?$/D', 'numeric', 'between:0,30'];
        $rules = $kind === 'afp' ? [
            'contribution' => [...$rates, 'gt:0'],
            'insurance' => $rates,
            'insurance_ceiling' => [...self::MONEY, 'numeric', 'gt:0'],
            'administrators' => ['required', 'array:HA,IN,PR,RI'],
        ] : [
            'amount' => [...self::MONEY, 'numeric', 'gt:0'],
        ];
        if ($kind === 'afp') {
            foreach (['HA', 'IN', 'PR', 'RI'] as $administrator) {
                $rules["administrators.$administrator"] = ['required', 'array:flow,balance'];
                $rules["administrators.$administrator.flow"] = $rates;
                $rules["administrators.$administrator.balance"] = $rates;
            }
        }
        $data = $request->validate($rules + [
            'expected_revision' => self::REVISION,
            'period' => ['required', 'string', $kind === 'uit' ? $annual : $monthly],
            'source' => ['required', 'string', 'max:250'],
            'url' => ['nullable', 'url:https', 'max:500'],
        ]);
        unset($data['period']);

        return $this->write($request, 'parameter', "$kind:$period", $data, fn (array $input) =>
            ['kind' => $kind, 'period' => $period] + $input
        );
    }

    public function worker(Request $request, string $worker): JsonResponse
    {
        $data = $request->validate([
            'expected_revision' => self::REVISION,
            'dni' => ['required', 'string', 'regex:/^\d{8}$/D'],
            'surname' => ['required', 'string', 'max:60'],
            'second_surname' => ['nullable', 'string', 'max:60'],
            'given_names' => ['required', 'string', 'max:80'],
            'position' => ['required', 'string', 'max:120'],
            'effective_month' => ['required', 'date_format:Y-m'],
            'hired_on' => ['required', 'date_format:Y-m-d'],
            'ended_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:hired_on'],
            'salary' => [...self::MONEY, 'numeric', 'gt:0'],
            'daily_hours' => ['required', 'integer', 'between:4,8'],
            'pension' => ['required', 'in:ONP,AFP'],
            'afp' => ['nullable', 'required_if:pension,AFP', 'in:HA,IN,PR,RI'],
            'health_coverage' => ['nullable', 'in:ESSALUD,EPS'],
            'payslip_profile' => ['nullable', 'array:sex,birth_date,address,nationality'],
            'payslip_profile.sex' => ['nullable', 'in:F,M'],
            'payslip_profile.birth_date' => ['nullable', 'date_format:Y-m-d', 'before:today'],
            'payslip_profile.address' => ['nullable', 'string', 'max:250'],
            'payslip_profile.nationality' => ['nullable', 'string', 'max:80'],
            'family_allowance' => ['sometimes', 'boolean'],
            'night_shift' => ['sometimes', 'boolean'],
            'afp_commission' => ['nullable', 'in:FLOW,BALANCE', 'exclude_unless:pension,AFP'],
            'cuspp' => ['nullable', 'required_if:pension,AFP', 'regex:/^[A-Z0-9]{12}$/D'],
            'vacation_granted' => ['required', 'integer', 'between:0,1000'],
            'reference' => ['required', 'string', 'max:500'],
        ], [
            'cuspp.regex' => 'El CUSPP debe tener 12 caracteres alfanuméricos en mayúsculas.',
        ]);
        return $this->write($request, 'worker', $worker, $data, function (array $input) use ($worker): array {
            $current = $this->ledger->latest('worker', $worker)['data'] ?? null;
            $this->check($current && $input['effective_month'] < $current['effective_month'], 'effective_month',
                'La vigencia debe ser igual o posterior a la revisión actual.');
            $this->check($current && $input['dni'] !== $current['dni'], 'dni', 'El DNI identifica el expediente y requiere una rectificación administrativa.');
            $this->check(collect($this->ledger->records('worker'))->contains(
                fn (array $record) => $record['reference'] !== $worker && $record['data']['dni'] === $input['dni']),
                'dni', 'Ya existe un trabajador con ese DNI.');
            $this->check($input['vacation_granted'] < $this->vacationDays($worker), 'vacation_granted',
                'Los días reconocidos no pueden quedar por debajo de los descansos registrados.');
            $previous = array_intersect_key($current ?? [], array_flip(['family_allowance', 'night_shift', 'afp_commission', 'payslip_profile', 'health_coverage']));
            if ($input['pension'] !== 'AFP') {
                unset($previous['afp_commission']);
            }
            return ['code' => $worker] + $input + $previous;
        });
    }

    public function day(Request $request, string $month, string $worker, string $date): JsonResponse
    {
        $data = $request->validate([
            'expected_revision' => self::REVISION,
            'date' => ['required', 'date_format:Y-m-d'],
            'status' => ['required', 'in:WORKED,ABSENT,REST,VACATION,PAID_LEAVE,UNPAID'],
            'ordinary' => ['required', 'integer', 'between:0,480'],
            'extra' => ['required', 'integer', 'between:0,960'],
            'reference' => ['nullable', 'string', 'max:500'],
        ]);
        $data['reference'] ??= '';
        $this->check($date !== $data['date'] || !str_starts_with($date, $month.'-'), 'date', 'La fecha debe pertenecer al periodo.');
        return $this->write($request, 'day', "$month-$worker-$date", $data, function (array $input) use ($month, $worker, $date): array {
            $person = $this->eligible($month)[$worker]['data'] ?? null;
            abort_unless($person && $date >= $person['hired_on'] && $date <= ($person['ended_on'] ?? '9999-12-31'),
                404, 'La fecha está fuera del vínculo laboral.');
            $this->guardLegacyAttendance($month);
            $this->check($input['ordinary'] > $person['daily_hours'] * 60 ||
                ($input['status'] !== 'WORKED' && $input['ordinary'] + $input['extra'] !== 0),
                'ordinary', 'Revise la jornada pactada y el estado del día.');
            return ['worker' => $worker] + $input;
        });
    }

    public function attendance(Request $request, string $month, string $worker): JsonResponse
    {
        $data = $request->validate(['expected_revision' => self::REVISION]
            + $this->workInputRules() + $this->payrollInputRules(false));
        return $this->write($request, 'attendance', "$month-$worker", $data, function (array $input) use ($month, $worker): array {
            $workerRecord = $this->eligible($month)[$worker] ?? null;
            $person = $workerRecord['data'] ?? null;
            abort_unless($person, 404, 'Trabajador sin vigencia para el periodo solicitado.');
            $this->guardLegacyAttendance($month);
            [$first, $last] = $this->bounds($month);
            $vacation = 0;
            foreach ($this->ledger->records('vacation', $worker.'-') as $record) {
                $rest = $record['data'];
                if ($rest['worker'] === $worker && $rest['from'] <= $last && $rest['to'] >= $first) {
                    $vacation += (int) CarbonImmutable::parse(max($first, $rest['from']))->diffInDays(min($last, $rest['to'])) + 1;
                }
            }
            $this->check($input['vacation_paid_days'] > $vacation, 'vacation_paid_days', 'Los días de vacaciones exceden el descanso registrado.');
            $this->validateWorkInput($month, $person, $input);
            $previous = $this->ledger->latest('attendance', "$month-$worker")['data'] ?? [];
            $input += array_intersect_key($previous, $this->payrollInputRules(false));
            return ['worker' => $worker, 'worker_revision' => $workerRecord['revision'], 'daily_versions' => $this->dayVersions($this->ledger->records('day', $month.'-'))[$worker] ?? []] + $input;
        });
    }

    public function payrollInput(Request $request, string $month, string $worker): JsonResponse
    {
        $data = $request->validate([
            'expected_revision' => self::REVISION,
            'input_source' => ['required', 'in:manual,attendance'],
            'jornada_confirmed' => ['required', 'boolean'],
            'import_attendance' => ['sometimes', 'boolean'],
            'worked_days' => ['nullable', 'integer', 'between:0,31'],
            'employer_insurance' => ['nullable', ...array_slice(self::MONEY, 1)],
        ] + $this->workInputRules() + $this->payrollInputRules(true));
        return $this->write($request, 'payroll_input', "$month-$worker", $data, function (array $input) use ($month, $worker): array {
            abort_if(($this->ledger->latest('payroll', $month)['data']['approved'] ?? false), 409, 'La planilla del periodo está aprobada.');
            $person = $this->eligible($month)[$worker] ?? null;
            abort_unless($person, 404, 'Trabajador sin vigencia para el periodo solicitado.');

            $import = $input['import_attendance'] ?? false;
            unset($input['import_attendance']);
            if ($input['input_source'] === 'attendance') {
                if ($import) {
                    $attendance = $this->ledger->latest('attendance', "$month-$worker");
                    $versions = $this->dayVersions($this->ledger->records('day', $month.'-'));
                    $issue = $this->attendanceIssue($person, $attendance, $versions[$worker] ?? []);
                    if ($issue !== null) {
                        throw ValidationException::withMessages(['attendance' => $issue]);
                    }
                    $work = $attendance['data'];
                    $input['imported_attendance_revision'] = $attendance['revision'];
                } else {
                    $work = $this->ledger->latest('payroll_input', "$month-$worker")['data'] ?? [];
                    $this->check(! isset($work['imported_attendance_revision']), 'attendance', 'Selecciona un cierre de asistencia para importarlo.');
                    $input['imported_attendance_revision'] = $work['imported_attendance_revision'];
                }
                $input = array_replace($input, array_intersect_key($work, $this->workInputRules()));
                $input['jornada_confirmed'] = true;
            }
            $this->validateWorkInput($month, $person['data'], $input);

            return ['worker' => $worker] + $input;
        });
    }

    private function workInputRules(): array
    {
        return [
            'paid_days' => ['required', 'integer', 'between:0,30'],
            'vacation_paid_days' => ['required', 'integer', 'between:0,30', 'lte:paid_days'],
            'ordinary_minutes' => ['required', 'integer', 'between:0,21659'],
            'overtime_25' => ['required', 'integer', 'between:0,21659'],
            'overtime_35' => ['required', 'integer', 'between:0,21659'],
        ];
    }

    private function payrollInputRules(bool $required): array
    {
        $money = $required ? self::MONEY : ['sometimes', ...self::MONEY];
        return [
            'taxable_extra' => $money, 'nontaxable_extra' => $money,
            'income_tax' => $money, 'other_deductions' => $money,
            'reference' => ['nullable', 'string', 'max:500'],
            'afp_rates' => ['nullable', 'array:insurance,commission,insurance_ceiling,source', 'required_array_keys:insurance,commission,insurance_ceiling,source'],
            'afp_rates.insurance' => ['required_with:afp_rates', ...array_slice(self::RATE, 1)],
            'afp_rates.commission' => ['required_with:afp_rates', ...array_slice(self::RATE, 1)],
            'afp_rates.insurance_ceiling' => ['required_with:afp_rates', ...array_slice(self::MONEY, 1), 'numeric', 'gt:0'],
            'afp_rates.source' => ['required_with:afp_rates', 'string', 'max:250'],
            'provisions' => ['nullable', 'array:gratification_base,gratification_month,cts_base,prior_gratification,cts_days,vacation_base,vacation_days,coverage,reference',
                'required_array_keys:gratification_base,gratification_month,cts_base,prior_gratification,cts_days,vacation_base,vacation_days,coverage,reference'],
            'provisions.gratification_base' => ['required_with:provisions', ...array_slice(self::MONEY, 1)],
            'provisions.gratification_month' => ['required_with:provisions', 'boolean'],
            'provisions.cts_base' => ['required_with:provisions', ...array_slice(self::MONEY, 1)],
            'provisions.prior_gratification' => ['required_with:provisions', ...array_slice(self::MONEY, 1)],
            'provisions.cts_days' => ['required_with:provisions', 'integer', 'between:0,30'],
            'provisions.vacation_base' => ['required_with:provisions', ...array_slice(self::MONEY, 1)],
            'provisions.vacation_days' => ['required_with:provisions', 'integer', 'between:0,30'],
            'provisions.coverage' => ['required_with:provisions', 'in:ESSALUD,EPS'],
            'provisions.reference' => ['required_with:provisions', 'string', 'max:500'],
        ];
    }

    private function payableDays(string $month, array $worker): int
    {
        [$first, $last] = $this->bounds($month);
        $start = max($first, $worker['hired_on']);
        $end = min($last, $worker['ended_on'] ?? $last);

        return $start === $first && $end === $last ? 30 : min(30, (int) CarbonImmutable::parse($start)->diffInDays($end) + 1);
    }

    private function validateWorkInput(string $month, array $worker, array $input): void
    {
        $this->check($input['paid_days'] > $this->payableDays($month, $worker)
            || ($input['paid_days'] == 0 && $input['ordinary_minutes'] > 0),
            'paid_days', 'Revise los días remunerados respecto de la jornada y el vínculo laboral.');
        $this->check($input['overtime_25'] + $input['overtime_35'] > 21659,
            'overtime_35', 'El sobretiempo excede el máximo de la jornada PLAME.');
    }

    private function guardLegacyAttendance(string $month): void
    {
        $payroll = $this->ledger->latest('payroll', $month)['data'] ?? null;
        abort_if(($payroll['approved'] ?? false) && ($payroll['input_mode'] ?? null) !== 'independent',
            409, 'La planilla aprobada del periodo está vinculada al cierre de asistencia.');
    }

    public function run(Request $request, string $month): JsonResponse
    {
        $data = $request->validate([
            'expected_revision' => self::REVISION,
            'health_minimum' => ['nullable', ...array_slice(self::MONEY, 1), 'numeric', 'gt:0'],
            'input_mode' => ['sometimes', 'in:independent'],
            'source' => ['nullable', 'string', 'max:500'],
        ]);
        return $this->write($request, 'payroll', $month, $data, function (array $input) use ($month): array {
            $latest = $this->ledger->latest('payroll', $month)['data'] ?? null;
            abort_if(($latest['approved'] ?? false), 409, 'La planilla ya está aprobada.');
            $parameters = $this->parameters->forMonth($month);
            $input['health_minimum'] ??= $parameters['minimum']['amount'] ?? null;
            $this->check($input['health_minimum'] === null, 'health_minimum', 'Registra la base mínima de EsSalud del periodo en Parámetros.');
            $input['source'] ??= $parameters['minimum']['rule'] ?? 'Base registrada en Planilla mensual';
            if ($parameters['minimum']) {
                $this->check(bccomp($input['health_minimum'], $parameters['minimum']['amount'], 2) !== 0,
                    'health_minimum', 'Use la RMV publicada para la base mínima de EsSalud del periodo.');
            }
            $input['payslip_snapshot'] = true;
            $employer = DB::table('companies')->where('id', $this->ledger->company())
                ->first(['business_name', 'tax_id', 'legal_address']);

            $snapshot = $this->snapshot($month, $input, $parameters, true);
            $rectification = $latest['rectification'] ?? null;
            if (is_array($rectification)) {
                $previousTotals = $rectification['previous_totals'] ?? [];
                $deltas = [];
                foreach (['gross', 'net', 'essalud', 'employer_cost', 'income_tax', 'pension'] as $key) {
                    $deltas[$key] = bcsub((string) ($snapshot['totals'][$key] ?? '0.00'), (string) ($previousTotals[$key] ?? '0.00'), 2);
                }
                $rectification['delta_totals'] = $deltas;
            }

            return $snapshot
                + ['approved' => false, 'parameters' => $parameters, 'uses_parameter_catalog' => true,
                    'employer' => ['name' => $employer->business_name, 'ruc' => $employer->tax_id, 'address' => $employer->legal_address]]
                + ($rectification !== null ? ['rectification' => $rectification] : []);
        });
    }

    public function approve(Request $request, string $month): JsonResponse
    {
        $data = $request->validate(['expected_revision' => self::REVISION]);
        return $this->write($request, 'payroll', $month, $data, function () use ($month): array {
            $draft = $this->ledger->latest('payroll', $month)['data'] ?? null;
            abort_if(!$draft || $draft['approved'], 409, 'Genere un cálculo pendiente antes de aprobarlo.');
            $parameters = $draft['parameters'] ?? [];
            $effective = $this->parameters->forMonth($month);
            abort_if(($parameters['revisions'] ?? []) != $effective['revisions'], 409,
                'Cambió la versión de un parámetro del periodo. Recalcule la planilla antes de aprobar.');
            $minimum = $effective['minimum'];
            if ($minimum) {
                abort_if(bccomp($draft['health_minimum'], $minimum['amount'], 2) !== 0, 409,
                    'La base mínima del borrador difiere de la RMV del periodo. Recalcule la planilla.');
            }
            $current = $this->snapshot($month, array_intersect_key($draft, array_flip(['health_minimum', 'source', 'input_mode', 'payslip_snapshot'])),
                $parameters, $draft['uses_parameter_catalog'] ?? false);
            abort_if($current['rows'] != $draft['rows'], 409, 'Cambió un trabajador o sus datos de planilla. Vuelva a calcular el periodo.');
            return array_replace($draft, ['approved' => true]);
        });
    }

    public function linkPosting(Request $request, string $month): JsonResponse
    {
        $data = $request->validate([
            'expected_revision' => self::REVISION,
            'journal_entry_id' => ['required', 'integer', 'min:1'],
            'reference' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->write($request, 'posting', $month, $data, function (array $input) use ($month): array {
            $payroll = $this->ledger->latest('payroll', $month);
            abort_if(! $payroll || ! ($payroll['data']['approved'] ?? false), 409, 'Apruebe la planilla antes de vincular un asiento contable.');
            $existing = $this->ledger->latest('posting', $month)['data'] ?? null;
            if ($existing !== null && ($existing['payroll_revision'] ?? null) === $payroll['revision']) {
                abort(409, 'La revisión aprobada de la planilla ya está vinculada al asiento '.$existing['entry_number'].'.');
            }

            $entry = DB::table('journal_entries')
                ->where('company_id', $this->ledger->company())
                ->where('id', (int) $input['journal_entry_id'])
                ->first(['id', 'entry_number', 'entry_date', 'status']);
            $this->check($entry === null, 'journal_entry_id', 'No se encontró el asiento en la empresa activa.');
            $this->check($entry->status !== 'POSTED', 'journal_entry_id', 'Solo se puede vincular un asiento contabilizado (POSTED).');

            return [
                'journal_entry_id' => (int) $entry->id,
                'entry_number' => (string) $entry->entry_number,
                'entry_date' => (string) $entry->entry_date,
                'payroll_revision' => $payroll['revision'],
                'reference' => (string) ($input['reference'] ?? ''),
            ];
        });
    }

    public function rectify(Request $request, string $month): JsonResponse
    {
        $data = $request->validate([
            'expected_revision' => self::REVISION,
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        return $this->write($request, 'payroll', $month, $data, function (array $input) use ($month): array {
            $approved = $this->ledger->latest('payroll', $month);
            abort_if(! $approved || ! ($approved['data']['approved'] ?? false), 409, 'Solo se puede rectificar una planilla aprobada.');
            $previous = $approved['data'];

            return array_replace($previous, [
                'approved' => false,
                'rectification' => [
                    'source_revision' => $approved['revision'],
                    'reason' => $input['reason'],
                    'previous_totals' => $previous['totals'] ?? [],
                ],
            ]);
        });
    }

    public function settlement(Request $request, string $month, string $worker): JsonResponse
    {
        $data = $request->validate([
            'expected_revision' => self::REVISION,
            'base' => self::MONEY,
            'cts_months' => ['required', 'integer', 'between:0,6'],
            'cts_days' => ['required', 'integer', 'between:0,29'],
            'previous_gratification' => ['nullable', ...array_slice(self::MONEY, 1)],
            'gratification_months' => ['required', 'integer', 'between:0,6'],
            'gratification_days' => ['required', 'integer', 'between:0,180'],
            'vacation_months' => ['required', 'integer', 'between:0,12'],
            'vacation_days' => ['required', 'integer', 'between:0,29'],
            'pending_vacation_days' => ['required', 'integer', 'between:0,365'],
            'health' => ['required', 'in:ESSALUD,EPS'],
            'posting_date' => ['required', 'date_format:Y-m-d'],
            'withholding' => self::MONEY,
            'reference' => ['required', 'string', 'max:500'],
        ]);
        $this->check(! str_starts_with($data['posting_date'], $month.'-'), 'posting_date', 'La fecha contable debe pertenecer al periodo.');
        $this->check((int) $data['cts_months'] === 6 && (int) $data['cts_days'] > 0, 'cts_days', 'Revise el tiempo computable de CTS trunca.');
        $this->check((int) $data['gratification_days'] > (int) $data['gratification_months'] * 30, 'gratification_days', 'Revise las inasistencias de gratificación trunca.');

        return $this->write($request, 'settlement', "$month-$worker", $data, function (array $input) use ($month, $worker): array {
            $person = $this->eligible($month)[$worker]['data'] ?? null;
            abort_unless($person !== null, 404, 'Trabajador sin vigencia para el periodo solicitado.');
            $this->check(($person['ended_on'] ?? null) === null || ! str_starts_with((string) $person['ended_on'], $month.'-'),
                'worker', 'El trabajador debe registrar fecha de cese dentro del periodo para liquidar beneficios.');

            $result = $this->calculation->settlement($input);
            $tax = bcadd($input['withholding'], '0', 2);
            $this->check(bccomp($tax, $result['total'], 2) > 0, 'withholding', 'La retención supera el total de la liquidación.');
            $net = bcsub($result['total'], $tax, 2);

            $lines = [];
            foreach ([
                ['6291', $result['cts'], true],
                ['6214', $result['gratification'], true],
                ['622', $result['gratification_bonus'], true],
                ['6215', $result['vacation'], true],
                ['40173', $tax, false],
                ['4151', $net, false],
            ] as [$account, $amount, $debit]) {
                if (bccomp($amount, '0.00', 2) > 0) {
                    $lines[] = ['account' => $account, 'debit' => $debit ? $amount : '0.00', 'credit' => $debit ? '0.00' : $amount];
                }
            }

            return [
                'worker' => $worker,
                'ended_on' => $person['ended_on'],
                'result' => $result + ['withholding' => $tax, 'net' => $net],
                'journal' => $lines === [] ? null : [
                    'date' => $input['posting_date'],
                    'type' => 'ADJUSTMENT',
                    'description' => "Liquidación de beneficios $month · $worker",
                    'lines' => $lines,
                ],
            ] + $input;
        });
    }

    public function vacation(Request $request, string $worker): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'reference' => ['required', 'string', 'max:500'],
        ]);
        return $this->write($request, 'vacation', $worker.'-'.$data['from'], $data + ['expected_revision' => 0],
            function (array $input) use ($worker): array {
                $person = $this->ledger->latest('worker', $worker)['data'] ?? null;
                abort_unless($person, 404, 'Trabajador no encontrado.');
                $this->check($input['from'] < $person['hired_on'] || $input['to'] > ($person['ended_on'] ?? '9999-12-31'),
                    'from', 'Las vacaciones deben estar dentro del vínculo laboral.');
                $days = (int) CarbonImmutable::parse($input['from'])->diffInDays($input['to']) + 1;
                $this->check($days + $this->vacationDays($worker) > $person['vacation_granted'],
                    'to', 'El descanso supera los días de derecho reconocidos al trabajador.');
                $this->check(collect($this->ledger->records('vacation', $worker.'-'))->contains(
                    fn (array $record) => $record['data']['worker'] === $worker
                        && $record['data']['from'] <= $input['to'] && $record['data']['to'] >= $input['from']),
                    'from', 'El descanso se superpone a un registro anterior.');
                return ['worker' => $worker, 'days' => $days] + $input;
            });
    }

    public function benefitBatchPreview(Request $request, string $month, string $benefit): JsonResponse
    {
        $data = $request->validate(['posting_date' => ['nullable', 'date_format:Y-m-d']]);
        $date = $data['posting_date'] ?? $month.'-01';
        $this->validateBenefitPeriod($month, $benefit, $date);

        return $this->json($this->benefitBatch->preview($month, $benefit, $date));
    }

    public function saveBenefitBatch(Request $request, string $month, string $benefit): JsonResponse
    {
        $data = $request->validate([
            'posting_date' => ['required', 'date_format:Y-m-d'],
            'token' => ['required', 'regex:/^[a-f0-9]{64}$/D'],
            'confirmed' => ['accepted', 'required'],
            'withholdings' => ['sometimes', 'array'],
            'withholdings.*' => self::MONEY,
        ]);
        $this->validateBenefitPeriod($month, $benefit, $data['posting_date']);

        return $this->json(DB::transaction(function () use ($request, $month, $benefit, $data): array {
            $this->ledger->lock();
            $preview = $this->benefitBatch->preview($month, $benefit, $data['posting_date']);
            abort_unless(hash_equals($preview['token'], $data['token']), 409, 'Cambiaron los datos del semestre. Actualiza la vista previa.');

            $count = 0;
            foreach ($preview['rows'] as $row) {
                if ($row['status'] !== 'ready') {
                    continue;
                }
                $code = $row['worker']['code'];
                $input = $row['input'];
                if ($benefit === 'GRATIFICATION') {
                    $tax = $data['withholdings'][$code] ?? null;
                    $this->check($tax === null, 'withholdings', 'Registra la retención validada de '.$code.'.');
                    $input['withholding'] = $tax;
                }
                $this->ledger->save('benefit', "$month-$code-$benefit", 0, $request->user()->id,
                    $this->benefitPayload($month, $code, $benefit, $input));
                $count++;
            }

            return ['saved' => $count];
        }));
    }

    private function validateBenefitPeriod(string $month, string $benefit, string $date): void
    {
        $this->check(! str_starts_with($date, $month.'-'), 'posting_date', 'La fecha contable debe estar en el periodo del beneficio.');
        $this->check(! in_array(substr($month, -2), $benefit === 'CTS' ? ['05', '11'] : ['07', '12'], true),
            'period', 'Seleccione el mes ordinario de pago del beneficio.');
    }

    public function benefit(Request $request, string $month, string $worker, string $benefit): JsonResponse
    {
        $data = $request->validate([
            'expected_revision' => self::REVISION,
            'base' => self::MONEY, 'months' => ['required', 'integer', 'between:0,6'],
            'days' => ['required', 'integer', 'between:0,180'],
            'previous_gratification' => ['nullable', ...array_slice(self::MONEY, 1)],
            'health' => ['required', 'in:ESSALUD,EPS'],
            'posting_date' => ['required', 'date_format:Y-m-d'],
            'withholding' => self::MONEY,
            'reference' => ['required', 'string', 'max:500'],
        ]);
        $this->validateBenefitPeriod($month, $benefit, $data['posting_date']);
        $this->check(($benefit === 'CTS' && ($data['days'] > 29 || ((int) $data['months'] === 6 && $data['days'] > 0)))
            || ($benefit === 'GRATIFICATION' && $data['days'] > $data['months'] * 30), 'days', 'Revise el tiempo computable del semestre.');
        return $this->write($request, 'benefit', "$month-$worker-$benefit", $data, function (array $input) use ($month, $worker, $benefit): array {
            abort_unless(isset($this->eligible($month)[$worker]), 404, 'Trabajador sin vigencia para el periodo solicitado.');
            return $this->benefitPayload($month, $worker, $benefit, $input);
        });
    }

    private function benefitPayload(string $month, string $worker, string $benefit, array $input): array
    {
        $result = $this->calculation->benefit($benefit, $input);
        $total = bcadd($result['amount'], $result['bonus'], 2);
        $tax = bcadd($input['withholding'], '0', 2);
        $this->check(($benefit === 'CTS' && $tax !== '0.00') || bccomp($tax, $total, 2) > 0,
            'withholding', 'Revise la retención del beneficio.');
        $net = bcsub($total, $tax, 2);
        $lines = [];
        foreach ([
            [$benefit === 'CTS' ? '6291' : '6214', $result['amount'], true],
            ['622', $result['bonus'], true], ['40173', $tax, false],
            [$benefit === 'CTS' ? '4151' : '4114', $net, false],
        ] as [$account, $amount, $debit]) {
            if ($amount !== '0.00') {
                $lines[] = ['account' => $account, 'debit' => $debit ? $amount : '0.00', 'credit' => $debit ? '0.00' : $amount];
            }
        }
        $label = $benefit === 'CTS' ? 'CTS' : 'Gratificación';
        return ['worker' => $worker, 'kind' => $benefit, 'result' => $result + ['net' => $net],
            'journal' => $lines === [] ? null : ['date' => $input['posting_date'], 'type' => 'ADJUSTMENT',
                'description' => "$label $month · $worker", 'lines' => $lines]] + $input;
    }

    public function download(string $month, string $format, PayrollExports $export): Response
    {
        $payroll = $this->ledger->latest('payroll', $month)['data'] ?? null;
        abort_unless($payroll && $payroll['approved'], 409, 'Apruebe la planilla antes de exportar.');
        $ruc = (string) DB::table('companies')->where('id', $this->ledger->company())->value('tax_id');
        abort_unless(preg_match('/^\d{11}$/D', $ruc), 422, 'Configure el RUC de la empresa.');
        $period = str_replace('-', '', $month);
        $name = match ($format) {
            'jor' => "0601$period$ruc.jor",
            'rem' => "0601$period$ruc.rem",
            default => "AFPNET-$ruc-$period.txt",
        };
        if ($format === 'jor' && ($payroll['input_mode'] ?? null) === 'independent') {
            abort_if(collect($payroll['rows'])->contains(fn (array $row) => ! ($row['attendance']['jornada_confirmed'] ?? false)),
                409, 'El archivo Jornada PLAME requiere jornada confirmada para todos los trabajadores de la planilla.');
        }
        $content = match ($format) {
            'jor' => $export->plame($payroll['rows']),
            'rem' => $export->plameRem($payroll['rows']),
            default => $export->afp($payroll['rows'], $month),
        };
        return response($content, 200, ['Cache-Control' => 'no-store', 'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="'.$name.'"']);
    }

    private function snapshot(string $month, array $input, array $parameters, bool $useCatalog): array
    {
        $eligible = $this->eligible($month);
        $this->check($eligible === [], 'workers', 'Registre trabajadores vigentes para el periodo.');
        $independent = ($input['input_mode'] ?? null) === 'independent';
        $records = $this->ledger->records($independent ? 'payroll_input' : 'attendance', $month.'-');
        $versions = $independent ? [] : $this->dayVersions($this->ledger->records('day', $month.'-'));
        $payslip = $input['payslip_snapshot'] ?? false;
        [$first, $last] = $this->bounds($month);
        $vacations = [];
        if ($payslip) {
            foreach ($this->ledger->records('vacation') as $entry) {
                $days = $entry['data'];
                if ($days['from'] <= $last && $days['to'] >= $first) {
                    $vacations[$days['worker']][] = ['from' => $days['from'], 'to' => $days['to']];
                }
            }
        }
        $rows = [];
        $totals = array_fill_keys(['gross','regular_expense','vacation_pay','net','pension','essalud','income_tax','other_deductions','employer_cost','onp','afp'], '0.00');
        if ($payslip) {
            $totals += array_fill_keys(['basic', 'family_allowance', 'afp_contribution', 'afp_insurance', 'afp_commission'], '0.00');
        }
        foreach ($eligible as $person) {
            $worker = $person['data'];
            $code = $worker['code'];
            $record = $records["$month-$code"] ?? null;
            if (! $independent) {
                $issue = $this->attendanceIssue($person, $record, $versions[$code] ?? []);
                if ($issue !== null) {
                    throw ValidationException::withMessages(['attendance' => $code.' · '.$issue]);
                }
            }
            $attendanceInput = ($record['data'] ?? []) + [
                'worker' => $code, 'paid_days' => $this->payableDays($month, $worker), 'vacation_paid_days' => 0,
                'ordinary_minutes' => 0, 'overtime_25' => 0, 'overtime_35' => 0, 'jornada_confirmed' => false,
                'taxable_extra' => '0', 'nontaxable_extra' => '0', 'income_tax' => '0', 'other_deductions' => '0',
                'reference' => '', 'afp_rates' => null,
            ];
            if ($independent) {
                $this->validateWorkInput($month, $worker, $attendanceInput);
            } else {
                // Preserve the exact payload of already calculated legacy drafts.
                $attendanceInput = $record['data'] + array_intersect_key($attendanceInput, array_flip([
                    'taxable_extra', 'nontaxable_extra', 'income_tax', 'other_deductions',
                ]));
            }
            $afp = $parameters['afp'] ?? null;
            if ($useCatalog && $afp && $worker['pension'] === 'AFP') {
                $attendanceInput['afp_rates'] = [
                    'insurance' => $afp['insurance'],
                    'commission' => ($worker['afp_commission'] ?? null) === 'BALANCE' ? '0' : $afp['administrators'][$worker['afp']]['flow'],
                    'insurance_ceiling' => $afp['insurance_ceiling'],
                    'source' => $afp['source'],
                ];
            }
            $amounts = $this->calculation->worker($worker, $attendanceInput, $input['health_minimum'], $parameters);
            $rows[] = ['worker' => $worker, 'worker_revision' => $person['revision'], 'attendance_revision' => $independent ? null : $record['revision'],
                'attendance' => $attendanceInput, 'amounts' => $amounts]
                + ($independent ? ['input_revision' => $record['revision'] ?? 0] : [])
                + ($payslip ? ['vacation_periods' => $vacations[$code] ?? []] : []);
            if (isset($amounts['employer_insurance'])) {
                $totals['employer_insurance'] ??= '0.00';
            }
            if (isset($amounts['provision_total'])) {
                $totals['provision_total'] ??= '0.00';
            }
            foreach ($totals as $key => $value) {
                $totals[$key] = bcadd($value, $amounts[$key] ?? '0', 2);
            }
            $pensionKey = strtolower($person['data']['pension']);
            $totals[$pensionKey] = bcadd($totals[$pensionKey], $amounts['pension'], 2);
        }
        [, $date] = $this->bounds($month);
        $lines = [];
        foreach ([
            ['621', 'regular_expense', true], ['6215', 'vacation_pay', true], ['6271', 'essalud', true], ['4111', 'net', false],
            ['4031','essalud',false], ['4032','onp',false], ['417','afp',false],
            ['40173','income_tax',false], ['46','other_deductions',false],
        ] as [$account, $key, $debit]) {
            if ($totals[$key] !== '0.00') {
                $lines[] = ['account' => $account, 'debit' => $debit ? $totals[$key] : '0.00', 'credit' => $debit ? '0.00' : $totals[$key]];
            }
        }
        return $input + ['rows' => $rows, 'totals' => $totals,
            'journal' => $lines === [] ? null : ['date' => $date, 'type' => 'ADJUSTMENT', 'description' => 'Devengo de planilla '.$month, 'lines' => $lines]];
    }

    private function bounds(string $month): array
    {
        $first = CarbonImmutable::parse($month.'-01', 'America/Lima');
        return [$first->toDateString(), $first->endOfMonth()->toDateString()];
    }

    private function eligible(string $month): array
    {
        [$first, $last] = $this->bounds($month);
        return array_filter($this->ledger->workforce($month), fn (array $record) => $record['data']['hired_on'] <= $last
            && ($record['data']['ended_on'] ?? '9999-12-31') >= $first);
    }

    private function attendanceIssue(array $person, ?array $attendance, array $dayVersions): ?string
    {
        return match (true) {
            $attendance === null => 'Falta confirmar la asistencia.',
            ($attendance['data']['worker_revision'] ?? null) !== $person['revision'] =>
                'Cambió la ficha del trabajador. Vuelva a confirmar su asistencia.',
            ($attendance['data']['daily_versions'] ?? []) !== $dayVersions =>
                'Cambió la asistencia diaria. Actualice el cierre de asistencia.',
            default => null,
        };
    }

    private function dayVersions(array $daily): array
    {
        $versions = [];
        foreach ($daily as $record) {
            $versions[$record['data']['worker']][] = $record['reference'].':'.$record['revision'];
        }

        return $versions;
    }

    private function vacationDays(string $worker): int
    {
        return collect($this->ledger->records('vacation', $worker.'-'))->filter(
            fn (array $record) => $record['data']['worker'] === $worker)->sum('data.days');
    }

    private function write(Request $request, string $kind, string $key, array $data, callable $prepare): JsonResponse
    {
        $revision = (int) $data['expected_revision'];
        unset($data['expected_revision']);
        $result = DB::transaction(function () use ($request, $kind, $key, $revision, $data, $prepare): array {
            $this->ledger->lock();
            return $this->ledger->save($kind, $key, $revision, $request->user()->id, $prepare($data));
        });
        return $this->json($result);
    }

    private function check(bool $invalid, string $field, string $message): void
    {
        if ($invalid) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }

    private function json(array $data): JsonResponse
    {
        return response()->json(['data' => $data], 200, ['Cache-Control' => 'no-store']);
    }
}
