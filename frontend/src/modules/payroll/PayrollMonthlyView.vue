<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import { Calculator, ChevronDown, Download, FileCheck, Settings2, UsersRound, Printer } from 'lucide-vue-next';
import { formatExactLocalAmount } from '@/modules/accounting/utils/formatExactLocalAmount';
import { buildPayrollReportHtml, buildPayslipHtml, payslipMissing, printPayrollDocument, type PayrollPrintEmployer } from './payrollPrint';
import PayrollWorkerInputs from './PayrollWorkerInputs.vue';
import type { PayrollInputDraft, PayrollRow, PayrollWorkspace } from './payroll.types';

const props = defineProps<{ workspace: PayrollWorkspace; busy: boolean; month: string; employer: PayrollPrintEmployer }>();
const emit = defineEmits<{
  calculate: [];
  approve: [];
  journal: [];
  download: [format: 'jor' | 'rem' | 'afp'];
  linkPosting: [payload: { journal_entry_id: number; reference: string }];
  rectify: [reason: string];
  workers: [];
  saveInput: [data: PayrollInputDraft];
}>();
const minimum = defineModel<string>('minimum', { required: true });
const source = defineModel<string>('source', { required: true });

const monthly = computed(() => props.workspace.payroll);
const approved = computed(() => monthly.value?.data.approved ?? false);
const rows = computed(() => monthly.value?.data.rows ?? []);
const rowsByWorker = computed(() => new Map(rows.value.map((row) => [row.worker.code, row])));
const attendanceByWorker = computed(() => new Map(props.workspace.attendance.map((entry) => [entry.data.worker, entry])));
const inputs = computed(() => new Map((props.workspace.payroll_inputs ?? []).map((entry) => [entry.data.worker, entry])));
const pending = computed(() => new Set((props.workspace.attendance_pending ?? []).map(({ worker }) => worker)));
const editing = ref('');
const editingWorker = computed(() => props.workspace.eligible.find(({ reference }) => reference === editing.value)?.data);
const needsRecalculation = computed(() => !!monthly.value && !approved.value && (
  monthly.value.data.input_mode !== 'independent'
  || props.workspace.parameters_changed
  || (props.workspace.parameters?.minimum && Number(monthly.value.data.health_minimum) !== Number(props.workspace.parameters.minimum.amount))
  || rows.value.length !== props.workspace.eligible.length
  || props.workspace.eligible.some(({ reference, revision }) => {
    const row = rowsByWorker.value.get(reference);
    return row?.worker_revision !== revision || row?.input_revision !== (inputs.value.get(reference)?.revision ?? 0);
  })
));
const roster = computed(() => approved.value
  ? rows.value.map((row) => ({ worker: row.worker, input: row.attendance, row }))
  : props.workspace.eligible.map(({ data: worker }) => ({
    worker,
    input: inputs.value.get(worker.code)?.data,
    row: rowsByWorker.value.get(worker.code),
  })),
);
const jornadaAvailable = computed(() => monthly.value?.data.input_mode !== 'independent'
  || rows.value.every(({ attendance }) => attendance.jornada_confirmed));
const state = computed(() => {
  if (approved.value) return { label: 'Aprobada', color: 'text-pos' };
  if (needsRecalculation.value) return { label: 'Requiere recálculo', color: 'text-warn' };
  if (monthly.value) return { label: 'Borrador calculado', color: 'text-brand' };
  if (!roster.value.length) return { label: 'Sin trabajadores vigentes', color: 'text-muted' };
  return { label: 'Pendiente de cálculo', color: 'text-brand' };
});
const indicators = [
  { key: 'gross', label: 'Total ingresos' },
  { key: 'net', label: 'Neto a pagar' },
  { key: 'essalud', label: 'Aporte EsSalud' },
  { key: 'employer_cost', label: 'Costo del empleador' },
] as const;

const openParameters = ref(false);
const openLinkPosting = ref(false);
const openRectify = ref(false);
const postingEntryId = ref('');
const postingReference = ref('');
const rectifyReason = ref('');
const linkedPosting = computed(() => (
  props.workspace.posting && monthly.value && props.workspace.posting.data.payroll_revision === monthly.value.revision
    ? props.workspace.posting
    : null
));
const report = ref<'payroll' | PayrollRow>();
const reportHeading = ref<HTMLElement>();
const printBlocked = ref(false);
const selected = ref<string>();
const canCalculate = computed(() => roster.value.length > 0 && !approved.value);

function submitLinkPosting() {
  const id = Number(postingEntryId.value);
  if (!Number.isInteger(id) || id < 1 || props.busy) return;
  emit('linkPosting', { journal_entry_id: id, reference: postingReference.value.trim() });
  openLinkPosting.value = false;
  postingEntryId.value = '';
  postingReference.value = '';
}

function submitRectify() {
  const reason = rectifyReason.value.trim();
  if (reason.length < 5 || props.busy) return;
  emit('rectify', reason);
  openRectify.value = false;
  rectifyReason.value = '';
}

function money(value?: string) {
  return value === undefined ? '—' : formatExactLocalAmount(value, 'PEN').replace(/^PEN (.*,[0-9]{2})00$/, 'S/ $1');
}

function detail(row: PayrollRow) {
  return [
    { label: 'Ingresos', items: [
      ['Básico devengado', row.amounts.basic],
      ['Remuneración vacacional incluida', row.amounts.vacation_pay],
      ...(row.amounts.family_allowance ? [['Asignación familiar', row.amounts.family_allowance]] : []),
      ['Horas extra', row.amounts.overtime],
      ['Otros ingresos afectos', row.attendance.taxable_extra],
      ['Otros ingresos inafectos', row.attendance.nontaxable_extra],
      ['Total ingresos', row.amounts.gross],
    ] },
    { label: 'Descuentos del trabajador', items: [
      [row.worker.pension === 'AFP' ? 'AFP total' : 'ONP', row.amounts.pension],
      ...(row.amounts.afp_contribution ? [
        ['Aporte al fondo AFP', row.amounts.afp_contribution],
        ['Prima AFP', row.amounts.afp_insurance],
        ['Comisión AFP sobre remuneración', row.amounts.afp_commission],
      ] : []),
      ['Retención de quinta categoría registrada', row.amounts.income_tax],
      ['Otros descuentos', row.amounts.other_deductions],
      ['Neto a pagar', row.amounts.net],
    ] },
    { label: 'Aportes y costo del empleador', items: [
      ['EsSalud', row.amounts.essalud],
      ['Costo del empleador', row.amounts.employer_cost],
      ...(row.amounts.provision_total ? [
        ['Provisión de gratificación', row.amounts.provision_gratification],
        ['Provisión de bonificación extraordinaria', row.amounts.provision_gratification_bonus],
        ['Provisión de CTS', row.amounts.provision_cts],
        ['Provisión de vacaciones', row.amounts.provision_vacation],
        ['Total estimado de provisiones', row.amounts.provision_total],
      ] : []),
    ] },
  ];
}

const reportHtml = computed(() => {
  if (!monthly.value || !report.value) return '';
  const employer = monthly.value.data.employer ?? props.employer;
  if (report.value === 'payroll') {
    return buildPayrollReportHtml(employer, props.month, monthly.value.data, needsRecalculation.value);
  }
  const row = rowsByWorker.value.get(report.value.worker.code);
  return row ? buildPayslipHtml(employer, props.month, monthly.value.data, row, needsRecalculation.value) : '';
});
const incompletePayslips = computed(() => monthly.value
  ? rows.value.filter(row => payslipMissing(row, monthly.value!.data)).length : 0);

async function showReport(target: 'payroll' | PayrollRow) {
  report.value = target;
  printBlocked.value = false;
  await nextTick();
  reportHeading.value?.focus();
}

function calculate() {
  if (!canCalculate.value || props.busy) return;
  if (minimum.value || props.workspace.parameters?.minimum) {
    openParameters.value = false;
    emit('calculate');
  } else {
    openParameters.value = true;
  }
}
</script>

<template>
  <div class="space-y-4">
    <section aria-label="Resumen de la planilla" class="overflow-hidden rounded-lg border border-line bg-surf">
      <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line px-4 py-3">
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
          <span class="rounded-md bg-soft px-2 py-1 text-xs font-semibold" :class="state.color">{{ state.label }}</span>
          <span v-if="linkedPosting" class="rounded-md bg-soft px-2 py-1 text-xs font-semibold text-pos">
            Contabilizada · Asiento {{ linkedPosting.data.entry_number }}
          </span>
          <span class="text-sm text-muted">{{ roster.length }} {{ roster.length === 1 ? 'trabajador' : 'trabajadores' }}</span>
          <span v-if="monthly" class="text-xs text-muted">Revisión {{ monthly.revision }}</span>
        </div>
        <div v-if="roster.length" class="flex flex-wrap gap-2">
          <button v-if="!approved" type="button" class="ui-btn ui-btn-sm ui-btn-secondary"
            :aria-expanded="openParameters" aria-controls="payroll-calculation-parameters"
            @click="openParameters = !openParameters">
            <Settings2 class="size-4" aria-hidden="true" /> Parámetros
          </button>
          <button v-if="monthly && !approved && !needsRecalculation" type="button" class="ui-btn ui-btn-sm ui-btn-primary"
            :disabled="busy" @click="emit('approve')"><FileCheck class="size-4" aria-hidden="true" /> Aprobar planilla</button>
          <button v-if="canCalculate" type="button" class="ui-btn ui-btn-sm"
            :class="monthly && !needsRecalculation ? 'ui-btn-secondary' : 'ui-btn-primary'"
            :disabled="busy" @click="calculate">
            <Calculator class="size-4" aria-hidden="true" /> {{ monthly ? 'Recalcular planilla' : 'Calcular planilla' }}
          </button>
          <button v-if="monthly" type="button" class="ui-btn ui-btn-sm ui-btn-secondary"
            :disabled="busy" @click="showReport('payroll')">Ver planilla</button>
          <template v-if="approved">
            <button v-if="monthly?.data.journal" type="button" class="ui-btn ui-btn-sm"
              :class="linkedPosting ? 'ui-btn-secondary' : 'ui-btn-primary'" @click="emit('journal')">
              {{ linkedPosting ? 'Ver borrador contable' : 'Preparar asiento' }}
            </button>
            <button v-if="!linkedPosting" type="button" class="ui-btn ui-btn-sm ui-btn-secondary" :disabled="busy"
              @click="openLinkPosting = !openLinkPosting; openRectify = false">Vincular asiento</button>
            <button type="button" class="ui-btn ui-btn-sm ui-btn-secondary" :disabled="busy"
              @click="openRectify = !openRectify; openLinkPosting = false">Rectificar planilla</button>
            <button v-if="jornadaAvailable" type="button" class="ui-btn ui-btn-sm ui-btn-secondary" :disabled="busy" @click="emit('download', 'jor')">
              <Download class="size-4" aria-hidden="true" /> Jornada PLAME
            </button>
            <button type="button" class="ui-btn ui-btn-sm ui-btn-secondary" :disabled="busy" @click="emit('download', 'rem')">
              <Download class="size-4" aria-hidden="true" /> Remuneraciones PLAME (.rem)
            </button>
            <button v-if="rows.some(({ worker }) => worker.pension === 'AFP')" type="button" class="ui-btn ui-btn-sm ui-btn-secondary"
              :disabled="busy" @click="emit('download', 'afp')"><Download class="size-4" aria-hidden="true" /> AFPnet TXT</button>
          </template>
        </div>
      </div>
      <dl class="grid grid-cols-2 gap-px bg-line lg:grid-cols-4">
        <div v-for="{ key, label } in indicators" :key="key" class="min-w-0 bg-surf px-3 py-3 sm:px-4">
          <dt class="text-xs text-muted sm:text-sm">{{ label }}</dt>
          <dd class="mt-0.5 break-words text-base font-semibold tabular-nums sm:text-lg" :class="{ 'text-brand': key === 'net' }">
            {{ money(monthly?.data.totals[key]) }}
          </dd>
        </div>
      </dl>
      <p v-if="monthly?.data.totals.provision_total" class="border-t border-line px-4 py-2 text-sm">
        Provisiones estimadas <strong class="tabular-nums">{{ money(monthly.data.totals.provision_total) }}</strong>
        <span class="text-muted"> · {{ rows.filter(row => row.amounts.provision_total).length }} de {{ rows.length }} trabajadores</span>
      </p>
    </section>

    <form v-if="openLinkPosting && approved && !linkedPosting" class="space-y-3 rounded-lg border border-line bg-surf p-4" @submit.prevent="submitLinkPosting">
      <h2 class="text-sm font-semibold">Vincular asiento contable registrado</h2>
      <div class="grid gap-3 sm:grid-cols-[minmax(10rem,14rem)_minmax(0,1fr)]">
        <label class="ui-label">ID del asiento (POSTED)<input v-model.trim="postingEntryId" class="w-full" type="number" min="1" required></label>
        <label class="ui-label">Referencia (opcional)<input v-model.trim="postingReference" class="w-full" maxlength="500"></label>
      </div>
      <div class="flex gap-2">
        <button type="submit" class="ui-btn ui-btn-sm ui-btn-primary" :disabled="busy">Guardar vínculo</button>
        <button type="button" class="ui-btn ui-btn-sm ui-btn-ghost" @click="openLinkPosting = false">Cancelar</button>
      </div>
    </form>

    <form v-if="openRectify && approved" class="space-y-3 rounded-lg border border-line bg-surf p-4" @submit.prevent="submitRectify">
      <h2 class="text-sm font-semibold">Abrir rectificación auditada</h2>
      <p class="text-xs text-muted">Conserva la revisión {{ monthly?.revision }} intacta en el historial y habilita una nueva revisión con resumen de diferencias.</p>
      <label class="ui-label">Motivo de la rectificación
        <input v-model.trim="rectifyReason" class="w-full" minlength="5" maxlength="500" required>
      </label>
      <div class="flex gap-2">
        <button type="submit" class="ui-btn ui-btn-sm ui-btn-primary" :disabled="busy">Abrir rectificación</button>
        <button type="button" class="ui-btn ui-btn-sm ui-btn-ghost" @click="openRectify = false">Cancelar</button>
      </div>
    </form>

    <section v-if="monthly?.data.rectification" class="rounded-lg border border-line bg-soft px-4 py-3 text-sm">
      <p class="font-semibold">Rectificación de revisión {{ monthly.data.rectification.source_revision }} · {{ monthly.data.rectification.reason }}</p>
      <p v-if="monthly.data.rectification.delta_totals" class="mt-1 text-xs text-muted tabular-nums">
        Diferencias vs. revisión anterior — Ingresos: {{ money(monthly.data.rectification.delta_totals.gross) }}
        · Neto: {{ money(monthly.data.rectification.delta_totals.net) }}
        · EsSalud: {{ money(monthly.data.rectification.delta_totals.essalud) }}
        · Costo empleador: {{ money(monthly.data.rectification.delta_totals.employer_cost) }}
      </p>
    </section>

    <form v-if="openParameters && !approved" id="payroll-calculation-parameters" class="space-y-3 rounded-lg border border-line bg-surf p-4"
      @submit.prevent="calculate">
      <h2 class="text-sm font-semibold">Parámetros del cálculo</h2>
      <div class="grid gap-3 sm:grid-cols-[minmax(10rem,14rem)_minmax(0,1fr)]">
        <label class="ui-label">Base mínima EsSalud (S/)<input v-model.trim="minimum" class="w-full" inputmode="decimal" :readonly="!!workspace.parameters?.minimum" pattern="[0-9]{1,9}(\.[0-9]{1,2})?" required></label>
        <label class="ui-label">Referencia adicional (opcional)<input v-model.trim="source" class="w-full" maxlength="500"></label>
      </div>
      <button type="submit" class="ui-btn ui-btn-sm ui-btn-primary" :disabled="busy || !canCalculate">
        {{ monthly ? 'Recalcular planilla' : 'Calcular planilla' }}
      </button>
    </form>

    <p v-if="!approved && !monthly && roster.length" class="text-sm text-muted">
      Calcula con el sueldo y los días del vínculo. Registra novedades solo si necesitas ajustar el periodo.
    </p>
    <p v-if="monthly && !approved && incompletePayslips" class="text-sm text-muted">
      {{ incompletePayslips }} {{ incompletePayslips === 1 ? 'boleta tiene' : 'boletas tienen' }} datos pendientes.
      Revisa cada boleta y completa los datos de la ficha o la jornada antes de aprobar.
    </p>
    <section v-if="reportHtml" class="space-y-3 rounded-lg border border-line bg-surf p-3" aria-label="Vista previa del documento">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 ref="reportHeading" tabindex="-1" class="font-semibold">{{ report === 'payroll' ? 'Planilla de remuneraciones' : 'Boleta de pago' }}</h2>
        <div class="flex flex-wrap gap-2">
          <button type="button" class="ui-btn ui-btn-primary ui-btn-sm" @click="printBlocked = !printPayrollDocument(reportHtml)">
            <Printer class="size-4" aria-hidden="true" /> Imprimir / guardar PDF
          </button>
          <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="report = undefined">Cerrar vista previa</button>
        </div>
      </div>
      <p v-if="printBlocked" role="alert" class="text-sm text-neg">Permite las ventanas emergentes para abrir la impresión.</p>
      <iframe sandbox="" :srcdoc="reportHtml" title="Documento de remuneraciones"
        class="h-[40rem] w-full rounded-lg border border-line bg-white"></iframe>
    </section>
    <p v-if="monthly && !jornadaAvailable" class="rounded-lg border border-line bg-soft px-4 py-3 text-sm">
      {{ approved ? 'El archivo Jornada PLAME requiere jornada confirmada para todos los trabajadores.'
        : 'Si necesitas exportar Jornada PLAME, confirma la jornada de todos los trabajadores antes de aprobar.' }}
    </p>
    <PayrollWorkerInputs v-if="editingWorker && !approved"
      :key="editingWorker.code + ':' + (inputs.get(editingWorker.code)?.revision ?? 0)"
      :month="month" :worker="editingWorker" :saved="inputs.get(editingWorker.code)"
      :attendance="attendanceByWorker.get(editingWorker.code)?.data"
      :fifth-category="workspace.fifth_category?.[editingWorker.code]"
      :can-import="attendanceByWorker.has(editingWorker.code) && !pending.has(editingWorker.code)"
      :catalog-afp="!!workspace.parameters?.afp" :busy="busy" @save="emit('saveInput', $event)" @close="editing = ''" />
    <p v-if="needsRecalculation" role="status" class="rounded-lg border border-line bg-soft px-4 py-3 text-sm">
      <template v-if="workspace.parameters_changed">Cambió un parámetro del periodo. </template>
      Los importes corresponden a la revisión {{ monthly?.revision }}. Vuelve a calcular antes de aprobar.
    </p>

    <details v-if="approved && monthly?.data.parameters" class="rounded-lg border border-line bg-surf px-4 py-3 text-sm">
      <summary class="cursor-pointer font-semibold">Parámetros de la planilla aprobada</summary>
      <dl class="mt-2 grid gap-2 text-muted sm:grid-cols-3">
        <div><dt>RMV aplicada</dt><dd>{{ money(monthly.data.parameters.minimum?.amount) }} · {{ monthly.data.parameters.minimum?.rule ?? 'Sin fuente registrada' }}</dd></div>
        <div><dt>UIT del ejercicio</dt><dd>{{ money(monthly.data.parameters.uit ?? undefined) }}</dd></div>
        <div><dt>Tasas AFP</dt><dd>{{ monthly.data.parameters.afp?.source ?? 'Tasas registradas para el cálculo' }}</dd></div>
      </dl>
    </details>

    <section aria-labelledby="payroll-roster-title" class="min-w-0 overflow-hidden rounded-lg border border-line bg-surf">
      <h2 id="payroll-roster-title" class="px-4 py-3 text-sm font-semibold">Nómina del periodo</h2>
      <div v-if="!roster.length" class="border-t border-line px-4 py-8 text-center">
        <UsersRound class="mx-auto mb-2 size-6 text-muted" aria-hidden="true" />
        <p class="font-semibold">No hay trabajadores vigentes en este periodo.</p>
        <p class="mt-1 text-sm text-muted">Registra un trabajador o revisa las fechas de su vínculo laboral.</p>
        <button type="button" class="ui-btn ui-btn-sm ui-btn-secondary mt-3" @click="emit('workers')">Ir a Trabajadores</button>
      </div>
      <div v-else class="overflow-x-auto" tabindex="0" role="region" aria-label="Importes de la nómina por trabajador">
        <table class="ui-table w-full">
          <thead><tr>
            <th scope="col">Trabajador</th>
            <th scope="col" class="hidden text-right md:table-cell">Días pagados</th>
            <th scope="col" class="hidden text-right lg:table-cell">Ingresos</th>
            <th scope="col" class="hidden text-right xl:table-cell">Pensión</th>
            <th scope="col" class="hidden text-right xl:table-cell">Quinta categoría</th>
            <th scope="col" class="hidden text-right xl:table-cell">Otros descuentos</th>
            <th scope="col" class="text-right">Neto a pagar</th>
            <th scope="col" class="hidden text-right lg:table-cell">Costo empleador</th>
          </tr></thead>
          <tbody>
            <template v-for="{ worker, input, row } in roster" :key="worker.code">
              <tr>
                <th scope="row" class="min-w-0 border-b border-line px-3 py-2 text-left font-normal">
                  <button v-if="row" type="button" class="flex items-center gap-1 text-left font-semibold hover:text-brand"
                    :aria-expanded="selected === worker.code" :aria-controls="`payroll-worker-${worker.code}`"
                    @click="selected = selected === worker.code ? undefined : worker.code">
                    {{ worker.given_names }} {{ worker.surname }} {{ worker.second_surname }}
                    <ChevronDown class="size-3.5 shrink-0" :class="{ 'rotate-180': selected === worker.code }" aria-hidden="true" />
                  </button>
                  <span v-else class="block font-semibold">{{ worker.given_names }} {{ worker.surname }} {{ worker.second_surname }}</span>
                  <span class="block text-xs text-muted">{{ worker.code }} · {{ worker.pension }}</span>
                  <button v-if="!approved" type="button" class="mt-1 text-xs font-medium text-brand underline"
                    @click="editing = editing === worker.code ? '' : worker.code">{{ input ? 'Editar novedades' : 'Registrar novedades' }}</button>
                  <button v-if="row" type="button" class="ml-2 mt-1 text-xs font-medium text-brand underline"
                    @click="showReport(row)">Ver boleta</button>
                </th>
                <td class="hidden text-right tabular-nums md:table-cell">{{ (row ? row.attendance : input)?.paid_days ?? '—' }}</td>
                <td class="hidden whitespace-nowrap text-right tabular-nums lg:table-cell">{{ money(row?.amounts.gross) }}</td>
                <td class="hidden whitespace-nowrap text-right tabular-nums xl:table-cell">{{ money(row?.amounts.pension) }}</td>
                <td class="hidden whitespace-nowrap text-right tabular-nums xl:table-cell">{{ money(row?.amounts.income_tax) }}</td>
                <td class="hidden whitespace-nowrap text-right tabular-nums xl:table-cell">{{ money(row?.amounts.other_deductions) }}</td>
                <td class="whitespace-nowrap text-right font-semibold tabular-nums">{{ money(row?.amounts.net) }}</td>
                <td class="hidden whitespace-nowrap text-right tabular-nums lg:table-cell">{{ money(row?.amounts.employer_cost) }}</td>
              </tr>
              <tr v-if="row" v-show="selected === worker.code" :id="`payroll-worker-${worker.code}`">
                <td colspan="8" class="bg-soft">
                  <p class="mb-2 text-xs text-muted">Días pagados {{ row.attendance.paid_days }} · Días de vacaciones {{ row.attendance.vacation_paid_days }}</p>
                  <div class="grid gap-4 lg:grid-cols-3">
                    <section v-for="group in detail(row)" :key="group.label">
                      <h3 class="mb-1 text-xs font-semibold">{{ group.label }}</h3>
                      <dl class="space-y-1 text-xs">
                        <div v-for="[label, amount] in group.items" :key="label" class="flex justify-between gap-2">
                          <dt class="text-muted">{{ label }}</dt><dd class="shrink-0 tabular-nums">{{ money(amount) }}</dd>
                        </div>
                      </dl>
                    </section>
                  </div>
                </td>
              </tr>
            </template>
          </tbody>
          <tfoot v-if="monthly" class="border-t border-line bg-soft font-semibold tabular-nums">
            <tr>
              <th scope="row" class="px-3 py-2 text-left">Total de la revisión</th>
              <td class="hidden text-right md:table-cell"></td>
              <td class="hidden whitespace-nowrap px-3 py-2 text-right lg:table-cell">{{ money(monthly.data.totals.gross) }}</td>
              <td class="hidden whitespace-nowrap px-3 py-2 text-right xl:table-cell">{{ money(monthly.data.totals.pension) }}</td>
              <td class="hidden whitespace-nowrap px-3 py-2 text-right xl:table-cell">{{ money(monthly.data.totals.income_tax) }}</td>
              <td class="hidden whitespace-nowrap px-3 py-2 text-right xl:table-cell">{{ money(monthly.data.totals.other_deductions) }}</td>
              <td class="whitespace-nowrap px-3 py-2 text-right">{{ money(monthly.data.totals.net) }}</td>
              <td class="hidden whitespace-nowrap px-3 py-2 text-right lg:table-cell">{{ money(monthly.data.totals.employer_cost) }}</td>
            </tr>
          </tfoot>
        </table>
      </div>
    </section>
  </div>
</template>
