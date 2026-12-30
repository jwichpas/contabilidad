<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Plus } from 'lucide-vue-next';
import PayrollBenefitBatchView from './PayrollBenefitBatchView.vue';
import PayrollAttendanceCalendar from './PayrollAttendanceCalendar.vue';
import PayrollMonthlyView from './PayrollMonthlyView.vue';
import PayrollParametersView from './PayrollParametersView.vue';
import { payrollRoutes, type PayrollModule } from '@/shared/layout/navigation.types';
import UiSelect from '@/shared/ui/UiSelect.vue';
import { AccountingApiClient, ApiHttpError } from '@/modules/accounting/api/httpClient';
import type { CompanyId } from '@/modules/accounting/types/accountingAccount.types';
import type { TaxJournalDraft } from '@/modules/accounting/types/annualTaxClose.types';
import { formatAccountingDate, peruAccountingDate } from '@/modules/accounting/utils/journalPresentation';
import { formatExactLocalAmount } from '@/modules/accounting/utils/formatExactLocalAmount';
import type { PayrollInputDraft, WorkInput, Benefit, BenefitBatch, BenefitBatchRow, BenefitBatchSubmission, PayrollParameterEntry, PayrollParameterRevision, PayrollWorkspace, Revision, Worker } from './payroll.types';

const props = defineProps<{ activeCompanyId: CompanyId; getAccessToken: () => string | null; ruc: string; companyName: string; companyAddress?: string; section: PayrollModule }>();
const emit = defineEmits<{ journal: [draft: TaxJournalDraft]; navigate: [module: PayrollModule] }>();
const api = new AccountingApiClient('', { getActiveCompanyId: () => props.activeCompanyId, getAccessToken: props.getAccessToken });
const today = peruAccountingDate();
const month = ref(today.slice(0, 7));
const workspace = ref<PayrollWorkspace>();
const busy = ref(false);
const error = ref('');
const message = ref('');
const workforce = computed(() => workspace.value?.workers.map(({ data }) => ({
  value: data.code, label: `${data.given_names} ${data.surname} · ${data.code}`,
})) ?? []);
const currentWorkers = computed(() => workspace.value?.eligible.map(({data}) => ({
  value: data.code, label: `${data.given_names} ${data.surname} · ${data.code}`,
})) ?? []);
const monthly = computed(() => workspace.value?.payroll);
const pensionOptions = [{ value: 'ONP', label: 'ONP' }, { value: 'AFP', label: 'AFP' }];
const afpOptions = [{ value: 'HA', label: 'Hábitat' }, { value: 'IN', label: 'Integra' },
  { value: 'PR', label: 'Profuturo' }, { value: 'RI', label: 'Prima' }];
const afpCommissionOptions = [{ value: 'FLOW', label: 'Sobre flujo' }, { value: 'BALANCE', label: 'Sobre saldo' }] as const;
const kindOptions = [{ value: 'CTS', label: 'CTS' }, { value: 'GRATIFICATION', label: 'Gratificación' }] as const;

const worker = ref<(Worker & { expected_revision: number })>();
const workerCodePattern = String.raw`[A-Z0-9][A-Z0-9\-]{0,19}`;
const workerText = [['code','Código interno'], ['dni','DNI'], ['given_names','Nombres'], ['surname','Apellido paterno'],
  ['second_surname','Apellido materno'], ['position','Cargo']] as const;
const attendance = ref<WorkInput & { expected_revision: number }>();
const selectedAttendance = ref('');
const selectedPerson = computed(() => workspace.value?.eligible.find(({ reference }) => reference === selectedAttendance.value)?.data);
const attendanceLocked = computed(() => !!monthly.value?.data.approved && monthly.value.data.input_mode !== 'independent');
const day = ref({ date: '', ordinary: 0, extra: 0, status: 'WORKED', reference: '', expected_revision: 0 });
const workerDays = computed(() => workspace.value?.daily.filter((entry) => entry.data.worker === selectedAttendance.value) ?? []);
const minutesFields = [
  ['paid_days','Días equivalentes remunerados',30], ['vacation_paid_days','Días equivalentes de vacaciones incluidos',30],
  ['ordinary_minutes','Minutos ordinarios trabajados',21659], ['overtime_25','Minutos extra al 25%',21659],
  ['overtime_35','Minutos extra al 35%',21659],
] as const;
const minimum = ref('');
const source = ref('');
const vacation = ref({ worker: '', from: '', to: '', reference: '' });
const manualBenefitOpen = ref(false);
const benefit = ref({ worker: '', kind: 'CTS' as Benefit['kind'], base: '', months: 6, days: 0,
  previous_gratification: '0', health: 'ESSALUD', posting_date: today, withholding: '0', reference: '', expected_revision: 0 });

function money(value: string | undefined) { return formatExactLocalAmount(value ?? '0', 'PEN'); }
async function run(action: () => Promise<void>) {
  if (busy.value) return;
  busy.value = true;
  error.value = '';
  message.value = '';
  try { await action(); }
  catch (reason) {
    if (reason instanceof ApiHttpError && reason.status === 503) {
      error.value = 'Planillas no está disponible. Si la base está pendiente de actualizar, aplica la migración de Planillas y vuelve a intentar.';
    } else if (reason instanceof ApiHttpError && reason.status < 500) {
      error.value = Object.values(reason.validationErrors).flat()[0] ?? reason.message;
    } else {
      error.value = 'No se pudo completar la operación de planillas.';
    }
  } finally { busy.value = false; }
}

async function reload() {
  const period = month.value;
  const data = await api.payrollRequest<PayrollWorkspace>(`periods/${period}`);
  if (period !== month.value) return;
  workspace.value = data;
  minimum.value = (workspace.value.payroll?.data.approved ? workspace.value.payroll.data.health_minimum : workspace.value.parameters?.minimum?.amount)
    ?? workspace.value.payroll?.data.health_minimum ?? '';
  source.value = workspace.value.payroll?.data.source ?? '';
}

function selectMonth(value: string) {
  if (!value || value === month.value) return;
  void run(async () => {
    month.value = value;
    manualBenefitOpen.value = false;
    workspace.value = undefined;
    attendance.value = undefined;
    worker.value = undefined;
    selectedAttendance.value = '';
    benefit.value.posting_date = value + '-01';
    selectBenefit(benefit.value.worker, benefit.value.kind);
    await reload();
    selectBenefit(benefit.value.worker, benefit.value.kind);
  });
}

function editWorker(entry?: Revision<Worker>) {
  worker.value = entry ? { ...entry.data, payslip_profile: { ...entry.data.payslip_profile }, expected_revision: entry.revision } : {
    code: '', dni: '', surname: '', second_surname: null, given_names: '', position: '',
    effective_month: month.value, hired_on: '', ended_on: null, salary: '', daily_hours: 8,
    payslip_profile: {}, pension: 'ONP', afp: null, cuspp: null, family_allowance: false, night_shift: false, vacation_granted: 0, reference: '', expected_revision: 0,
  };
}

function saveWorker() {
  const draft = worker.value;
  if (!draft) return;
  if (draft.pension === 'AFP' && !draft.afp_commission) {
    error.value = 'Selecciona el esquema de comisión AFP de la ficha.';
    return;
  }
  const { code, ...payload } = draft;
  void run(async () => {
    await api.payrollRequest(`workers/${encodeURIComponent(code)}`, 'PUT', {
      ...payload, afp: payload.pension === 'AFP' ? payload.afp : null, cuspp: payload.pension === 'AFP' ? payload.cuspp : null,
    });
    worker.value = undefined;
    await reload();
    message.value = 'Ficha guardada.';
  });
}

function selectAttendance(code: string) {
  selectedAttendance.value = code;
  day.value.date = '';
  const saved = workspace.value?.attendance.find((row) => row.data.worker === code);
  const data = saved?.data;
  attendance.value = {
    worker: code,
    paid_days: data?.paid_days ?? 0,
    vacation_paid_days: data?.vacation_paid_days ?? 0,
    ordinary_minutes: data?.ordinary_minutes ?? 0,
    overtime_25: data?.overtime_25 ?? 0,
    overtime_35: data?.overtime_35 ?? 0,
    reference: data?.reference ?? '',
    expected_revision: saved?.revision ?? 0,
  };
}

function editDay(date: string) {
  const entry = workerDays.value.find(({ data }) => data.date === date);
  day.value = { date, ordinary: entry?.data.ordinary ?? (selectedPerson.value?.daily_hours ?? 0) * 60,
    extra: entry?.data.extra ?? 0, status: entry?.data.status ?? 'WORKED', reference: entry?.data.reference ?? '',
    expected_revision: entry?.revision ?? 0 };
}

function saveDay() {
  if (!selectedAttendance.value || !day.value.date) return;
  const data = { ...day.value };
  if (data.status !== 'WORKED') {
    data.ordinary = 0;
    data.extra = 0;
  }
  void run(async () => {
    await api.payrollRequest(`periods/${month.value}/attendance/${selectedAttendance.value}/days/${data.date}`, 'PUT', data);
    await reload();
    editDay(data.date);
    message.value = 'Día de asistencia guardado.';
  });
}

function bringMinutes() {
  if (!attendance.value) return;
  const totals = workerDays.value.reduce((sum, { data }) => ({
    ordinary: sum.ordinary + data.ordinary, lower: sum.lower + Math.min(data.extra, 120),
    higher: sum.higher + Math.max(data.extra - 120, 0),
  }), { ordinary: 0, lower: 0, higher: 0 });
  attendance.value.ordinary_minutes = totals.ordinary;
  attendance.value.overtime_25 = totals.lower;
  attendance.value.overtime_35 = totals.higher;
}

function saveAttendance() {
  if (!attendance.value) return;
  const { worker: code, ...payload } = attendance.value;
  void run(async () => {
    await api.payrollRequest(`periods/${month.value}/attendance/${code}`, 'PUT', payload);
    await reload();
    message.value = 'Cierre de asistencia guardado.';
  });
}

function savePayrollInput(payload: PayrollInputDraft) {
  const { worker: code, ...input } = payload;
  void run(async () => {
    await api.payrollRequest(`periods/${month.value}/inputs/${code}`, 'PUT', input);
    await reload();
    message.value = 'Novedades guardadas. Puedes calcular la planilla.';
  });
}

function loadParameterHistory() {
  return api.payrollRequest<PayrollParameterRevision[]>('parameters');
}

async function saveParameter(entry: PayrollParameterEntry, expected_revision: number) {
  const { kind, period, ...values } = entry;
  await api.payrollRequest(`parameters/${kind}/${period}`, 'PUT', { ...values, expected_revision });
  try {
    await reload();
  } catch {
    error.value = 'Se registró la versión. Recarga la página para actualizar los parámetros del periodo.';
  }
}

function calculate() {
  void run(async () => {
    await api.payrollRequest(`periods/${month.value}/calculation`, 'PUT', {
      expected_revision: monthly.value?.revision ?? 0,
      ...(minimum.value ? { health_minimum: minimum.value } : {}),
      ...(source.value ? { source: source.value } : {}),
      input_mode: 'independent',
    });
    await reload();
    message.value = 'Cálculo actualizado.';
  });
}

function approve() {
  const revision = monthly.value?.revision;
  if (!revision || !window.confirm('¿Aprobar y congelar la planilla del periodo?')) return;
  void run(async () => {
    await api.payrollRequest(`periods/${month.value}/approval`, 'POST', { expected_revision: revision });
    await reload();
    message.value = 'Planilla aprobada.';
  });
}

function linkPosting(payload: { journal_entry_id: number; reference: string }) {
  void run(async () => {
    await api.payrollRequest(`periods/${month.value}/posting`, 'POST', {
      expected_revision: workspace.value?.posting?.revision ?? 0,
      ...payload,
    });
    await reload();
    message.value = 'Asiento contable vinculado a la planilla aprobada.';
  });
}

function rectify(reason: string) {
  const revision = monthly.value?.revision;
  if (!revision) return;
  void run(async () => {
    await api.payrollRequest(`periods/${month.value}/rectification`, 'POST', { expected_revision: revision, reason });
    await reload();
    message.value = 'Rectificación abierta. Ajusta novedades y recalcula la planilla.';
  });
}

function download(format: 'jor' | 'rem' | 'afp') {
  void run(async () => {
    const { blob, filename } = await api.downloadPayroll(month.value, format);
    const href = URL.createObjectURL(blob);
    const anchor = document.createElement('a');
    anchor.href = href;
    const period = month.value.replace('-', '');
    anchor.download = filename || (format === 'afp' ? `AFPNET-${props.ruc}-${period}.txt` : `0601${period}${props.ruc}.${format}`);
    anchor.click();
    window.setTimeout(() => URL.revokeObjectURL(href), 1000);
  });
}

function saveVacation() {
  const { worker: code, ...payload } = vacation.value;
  if (!code) return;
  void run(async () => {
    await api.payrollRequest(`workers/${code}/vacations`, 'POST', payload);
    vacation.value = { worker: code, from: '', to: '', reference: '' };
    await reload();
    message.value = 'Descanso registrado.';
  });
}

function previewBenefits(kind: Benefit['kind'], date: string) {
  return api.payrollRequest<BenefitBatch>(`periods/${month.value}/benefits/${kind}/batch?posting_date=${encodeURIComponent(date)}`);
}

async function saveBenefitBatch(kind: Benefit['kind'], input: BenefitBatchSubmission) {
  const result = await api.payrollRequest<{ saved: number }>(`periods/${month.value}/benefits/${kind}/batch`, 'POST', input);
  try {
    await reload();
  } catch {
    error.value = 'Se guardó el lote. Recarga la página para actualizar la lista de asientos.';
  }
  return result;
}

function reviewBenefit(row: BenefitBatchRow, kind: Benefit['kind']) {
  selectBenefit(row.worker.code, kind);
  if (row.status !== 'saved') {
    const input = row.input;
    benefit.value = {
      ...benefit.value, ...input, base: input.base ?? '', previous_gratification: input.previous_gratification ?? '',
      health: (kind === 'GRATIFICATION' && !row.worker.health_coverage) ? '' : input.health,
    };
  }
  manualBenefitOpen.value = true;
}

function selectBenefit(code: string, kind: Benefit['kind']) {
  const existing = workspace.value?.benefits.find((entry) => entry.data.worker === code && entry.data.kind === kind);
  benefit.value = {
    worker: code, kind, base: existing?.data.base ?? '', months: existing?.data.months ?? 6, days: existing?.data.days ?? 0,
    health: existing?.data.health ?? 'ESSALUD', previous_gratification: existing?.data.previous_gratification ?? '0',
    posting_date: existing?.data.posting_date ?? month.value + '-01', withholding: existing?.data.withholding ?? '0',
    reference: existing?.data.reference ?? '', expected_revision: existing?.revision ?? 0,
  };
}

function saveBenefit() {
  const { worker: code, kind, ...payload } = benefit.value;
  if (!code) return;
  void run(async () => {
    await api.payrollRequest(`periods/${month.value}/benefits/${code}/${kind}`, 'PUT', payload);
    await reload();
    selectBenefit(code, kind);
    message.value = 'Beneficio calculado y guardado.';
  });
}

const endedWorkers = computed(() => (workspace.value?.eligible ?? [])
  .filter(({ data }) => !!data.ended_on && data.ended_on.startsWith(month.value + '-'))
  .map(({ reference, data }) => ({ value: reference, label: `${reference} · ${data.given_names} ${data.surname} (Cese ${formatAccountingDate(data.ended_on!)})` })));

const settlement = ref({
  worker: '', base: '', cts_months: 0, cts_days: 0, previous_gratification: '0',
  gratification_months: 0, gratification_days: 0, vacation_months: 0, vacation_days: 0,
  pending_vacation_days: 0, health: 'ESSALUD' as 'ESSALUD' | 'EPS',
  posting_date: month.value + '-01', withholding: '0', reference: '', expected_revision: 0,
});

function selectSettlement(code: string) {
  const existing = workspace.value?.settlements?.find((entry) => entry.data.worker === code);
  const person = workspace.value?.eligible.find((entry) => entry.reference === code)?.data;
  settlement.value = {
    worker: code,
    base: existing?.data.base ?? person?.salary ?? '',
    cts_months: existing?.data.cts_months ?? 0,
    cts_days: existing?.data.cts_days ?? 0,
    previous_gratification: existing?.data.previous_gratification ?? '0',
    gratification_months: existing?.data.gratification_months ?? 0,
    gratification_days: existing?.data.gratification_days ?? 0,
    vacation_months: existing?.data.vacation_months ?? 0,
    vacation_days: existing?.data.vacation_days ?? 0,
    pending_vacation_days: existing?.data.pending_vacation_days ?? 0,
    health: existing?.data.health ?? 'ESSALUD',
    posting_date: existing?.data.posting_date ?? person?.ended_on ?? (month.value + '-01'),
    withholding: existing?.data.withholding ?? '0',
    reference: existing?.data.reference ?? '',
    expected_revision: existing?.revision ?? 0,
  };
}

function saveSettlement() {
  const { worker: code, ...payload } = settlement.value;
  if (!code) return;
  void run(async () => {
    await api.payrollRequest(`periods/${month.value}/settlements/${code}`, 'PUT', payload);
    await reload();
    selectSettlement(code);
    message.value = 'Liquidación por cese calculada y guardada.';
  });
}

function vacationBalance(person: Worker) {
  return person.vacation_granted - (workspace.value?.vacations.filter(({ data }) => data.worker === person.code)
    .reduce((days, { data }) => days + data.days, 0) ?? 0);
}
watch([() => props.section, currentWorkers], ([section, workers]) => {
  const first = workers[0];
  if (section === 'payroll-attendance' && !selectedAttendance.value && first && workers.length === 1) {
    selectAttendance(first.value);
  }
});
watch(() => props.section, () => {
  message.value = '';
  if (workspace.value) error.value = '';
});
void run(reload);
</script>

<template>
  <div class="space-y-4">
    <header class="flex flex-wrap items-end justify-between gap-3">
      <div><h1 class="text-xl font-bold">{{ payrollRoutes[section].label }}</h1><p class="text-sm text-muted">Régimen general privado · Remuneración mensual en soles</p></div>
      <label class="ui-label">Periodo <input type="month" :value="month" :disabled="busy" @change="selectMonth(($event.target as HTMLInputElement).value)"></label>
    </header>
    <p v-if="busy" role="status" class="text-sm text-muted">Procesando planillas…</p>
    <div v-if="error" role="alert" class="rounded-md border border-line bg-surf p-3 text-sm text-neg">
      {{ error }} <button v-if="!workspace" class="ui-btn ui-btn-ghost ui-btn-sm" @click="run(reload)">Reintentar</button>
    </div>
    <p v-if="message" role="status" class="text-sm text-pos">{{ message }}</p>

    <section v-if="workspace && section === 'payroll-workers'" class="space-y-3 rounded-lg border border-line bg-surf p-4">
      <div class="flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">{{ workspace.workers.length }} trabajadores</h2>
        <button type="button" class="ui-btn ui-btn-primary" :disabled="busy" @click="editWorker()"><Plus class="size-4" /> Trabajador</button></div>
      <form v-if="worker" class="space-y-3 rounded-md border border-line p-3" @submit.prevent="saveWorker">
        <fieldset class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3" :disabled="busy">
          <label v-for="[key, label] in workerText" :key="key" class="ui-label">{{ label }}
            <input v-model.trim="worker[key]" class="w-full" :required="key !== 'second_surname'"
              :readonly="worker.expected_revision > 0 && (key === 'code' || key === 'dni')" :pattern="key === 'code' ? workerCodePattern : key === 'dni' ? '[0-9]{8}' : undefined"
              :maxlength="key === 'code' ? 20 : key === 'dni' ? 8 : undefined"
              :title="key === 'code' ? 'Usa hasta 20 caracteres: letras mayúsculas, números y guiones. Empieza con una letra o un número.' : undefined">
          </label>
          <label class="ui-label">Fecha de ingreso<input v-model="worker.hired_on" type="date" class="w-full" required></label>
          <label class="ui-label">Fecha de cese<input v-model="worker.ended_on" type="date" class="w-full"></label>
          <label class="ui-label">Vigente desde<input v-model="worker.effective_month" type="month" class="w-full" required></label>
          <label class="ui-label">Remuneración mensual<input v-model.trim="worker.salary" class="w-full" inputmode="decimal" required></label>
          <label class="ui-label">Horas de jornada diaria<input v-model.number="worker.daily_hours" type="number" min="4" max="8" class="w-full" required></label>
          <label class="ui-label">Días vacacionales reconocidos acumulados<input v-model.number="worker.vacation_granted" type="number" min="0" max="1000" class="w-full" required></label>
          <div><label for="payroll-pension" class="ui-label">Pensión</label><UiSelect id="payroll-pension" v-model="worker.pension" :options="pensionOptions" /></div>
          <label class="space-x-2 text-sm">
            <input v-model="worker.family_allowance" type="checkbox"> Derecho a asignación familiar acreditado
            <span class="block text-xs text-muted">La planilla agrega este concepto al sueldo de la ficha.</span>
          </label>
          <label class="flex items-center gap-2 text-sm"><input v-model="worker.night_shift" type="checkbox"> Jornada completa exclusivamente nocturna</label>
          <template v-if="worker.pension === 'AFP'">
            <div><label for="payroll-afp" class="ui-label">AFP</label><UiSelect id="payroll-afp" :model-value="worker.afp ?? ''" :options="afpOptions" @update:model-value="worker.afp = $event" /></div>
            <div>
              <label for="payroll-afp-commission" class="ui-label">Esquema de comisión AFP</label>
              <UiSelect id="payroll-afp-commission" :model-value="worker.afp_commission ?? ''" placeholder="Seleccionar esquema" :options="afpCommissionOptions"
                @update:model-value="worker.afp_commission = $event || null" />
            </div>
            <label class="ui-label">CUSPP
              <input v-model.trim="worker.cuspp" minlength="12" maxlength="12" pattern="[A-Z0-9]{12}"
                class="w-full" aria-describedby="payroll-cuspp-hint" required>
              <span id="payroll-cuspp-hint" class="text-xs text-muted">12 caracteres alfanuméricos en mayúsculas.</span>
            </label>
          </template>
          <div>
            <label for="worker-benefit-coverage" class="ui-label">Cobertura de salud</label>
            <UiSelect id="worker-benefit-coverage" :model-value="worker.health_coverage ?? ''"
              :options="[{ value: 'ESSALUD', label: 'EsSalud' }, { value: 'EPS', label: 'EPS' }] as const"
              @update:model-value="worker.health_coverage = $event || null" />
          </div>
          <label class="ui-label sm:col-span-2">Sustento de la ficha<input v-model.trim="worker.reference" class="w-full" required maxlength="500"></label>
        </fieldset>
        <details v-if="worker.payslip_profile" class="rounded-lg border border-line p-3">
          <summary class="cursor-pointer text-sm font-semibold">Datos de la boleta de pago</summary>
          <fieldset :disabled="busy" class="mt-3 grid gap-2 sm:grid-cols-2">
            <div>
              <label for="worker-payslip-sex" class="ui-label">Sexo</label>
              <UiSelect id="worker-payslip-sex" :model-value="worker.payslip_profile.sex ?? ''"
                :options="[{ value: 'F', label: 'Femenino' }, { value: 'M', label: 'Masculino' }] as const"
                @update:model-value="worker.payslip_profile.sex = $event || null" />
            </div>
            <label class="ui-label">Fecha de nacimiento<input v-model="worker.payslip_profile.birth_date" class="w-full" type="date"></label>
            <label class="ui-label">Nacionalidad<input v-model.trim="worker.payslip_profile.nationality" class="w-full" maxlength="80"></label>
            <label class="ui-label">Domicilio<input v-model.trim="worker.payslip_profile.address" class="w-full" maxlength="250"></label>
          </fieldset>
        </details>
        <button class="ui-btn ui-btn-primary" :disabled="busy" type="submit">Guardar ficha</button>
        <button class="ui-btn ui-btn-ghost" type="button" @click="worker = undefined">Cancelar</button>
      </form>
      <p v-if="!workspace.workers.length" class="text-sm text-muted">Registre el primer trabajador para preparar la asistencia.</p>
      <ul v-else class="divide-y divide-line">
        <li v-for="entry in workspace.workers" :key="entry.reference" class="flex flex-wrap items-center justify-between gap-2 py-3">
          <div><p class="font-medium">{{ entry.data.given_names }} {{ entry.data.surname }} {{ entry.data.second_surname }}</p>
            <p class="text-xs text-muted">{{ entry.reference }} · {{ entry.data.position }} · {{ entry.data.ended_on ? 'Cese ' + formatAccountingDate(entry.data.ended_on) : 'Ingreso ' + formatAccountingDate(entry.data.hired_on) }}</p></div>
          <button type="button" class="ui-btn ui-btn-ghost ui-btn-sm" @click="editWorker(entry)">Editar ficha</button>
        </li>
      </ul>
    </section>

    <section v-if="workspace && section === 'payroll-attendance'" class="min-w-0 space-y-4 rounded-lg border border-line bg-surf p-3 sm:p-4">
      <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h2 class="font-semibold">Calendario del trabajador</h2>
          <p class="text-sm text-muted">Selecciona un día para registrar asistencia, falta, descanso o licencia.</p>
        </div>
        <div class="w-full max-w-sm">
          <label for="payroll-attendance-worker" class="ui-label">Trabajador</label>
          <UiSelect id="payroll-attendance-worker" :model-value="selectedAttendance" :options="currentWorkers"
            :disabled="busy" @update:model-value="selectAttendance" />
        </div>
      </div>
      <PayrollAttendanceCalendar v-if="selectedPerson" v-model:day="day"
        :month="month" :today="today" :worker="selectedPerson" :records="workerDays" :disabled="busy || attendanceLocked"
        @select="editDay" @save="saveDay" />
      <p v-else class="rounded-lg border border-line bg-soft p-4 text-sm text-muted">
        {{ currentWorkers.length ? 'Selecciona un trabajador para consultar el mes.' : 'No hay trabajadores vigentes en este periodo.' }}
      </p>
      <details v-if="attendance" class="space-y-3 rounded-lg border border-line p-3">
        <summary class="cursor-pointer font-semibold">Cierre mensual para importar a Planilla</summary>
        <form class="space-y-3" @submit.prevent="saveAttendance">
          <fieldset class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3" :disabled="busy || attendanceLocked">
            <label v-for="[key, label, max] in minutesFields" :key="key" class="ui-label">{{ label }}
              <input v-model.number="attendance[key]" class="w-full" type="number" min="0" :max="max" required>
            </label>
            <label class="ui-label">Referencia del cierre<input v-model.trim="attendance.reference" class="w-full" maxlength="500"></label>
          </fieldset>
          <div class="flex flex-wrap gap-2">
            <button v-if="workerDays.length" type="button" class="ui-btn ui-btn-secondary ui-btn-sm"
              :disabled="busy || attendanceLocked" @click="bringMinutes">Traer minutos del calendario</button>
            <button type="submit" class="ui-btn ui-btn-primary ui-btn-sm" :disabled="busy || attendanceLocked">Guardar cierre de asistencia</button>
          </div>
        </form>
      </details>
    </section>

    <PayrollParametersView v-if="workspace && section === 'payroll-parameters'"
      :parameters="workspace.parameters" :month="month"
      :load-history="loadParameterHistory" :save-parameter="saveParameter" />

    <PayrollMonthlyView
      v-if="workspace && section === 'payroll-monthly'"
      v-model:minimum="minimum"
      v-model:source="source"
      :workspace="workspace"
      :busy="busy"
      @calculate="calculate"
      @approve="approve"
      @link-posting="linkPosting"
      @rectify="rectify"
      @download="download"
      @journal="monthly?.data.journal && emit('journal', monthly.data.journal)"
      @workers="emit('navigate', 'payroll-workers')"
      :month="month"
      :employer="{ name: companyName, ruc, address: companyAddress }"
      @save-input="savePayrollInput"
    />

    <section v-if="workspace && section === 'payroll-benefits'" class="space-y-3 rounded-lg border border-line bg-surf p-4">
      <PayrollBenefitBatchView :month="month" :refresh-key="workspace.benefits.reduce((sum, entry) => sum + entry.revision, 0)"
        :preview="previewBenefits" :save="saveBenefitBatch" @review="reviewBenefit" />
      <details class="space-y-3 rounded-lg border border-line p-3"
        :open="manualBenefitOpen" @toggle="manualBenefitOpen = ($event.target as HTMLDetailsElement).open">
        <summary class="cursor-pointer text-sm font-semibold">Ajuste individual</summary>
      <form class="space-y-3" @submit.prevent="saveBenefit">
        <fieldset :disabled="busy" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
          <div><label class="ui-label" for="benefit-worker">Trabajador</label><UiSelect id="benefit-worker" :model-value="benefit.worker" :options="currentWorkers" @update:model-value="selectBenefit($event, benefit.kind)" /></div>
          <div><label class="ui-label" for="benefit-kind">Beneficio</label><UiSelect id="benefit-kind" :model-value="benefit.kind" :options="kindOptions" @update:model-value="selectBenefit(benefit.worker, $event)" /></div>
          <label class="ui-label">Remuneración computable validada<input v-model.trim="benefit.base" class="w-full" inputmode="decimal" required></label>
          <label class="ui-label">Meses computables<input v-model.number="benefit.months" class="w-full" type="number" min="0" max="6" required></label>
          <label class="ui-label">{{ benefit.kind === 'CTS' ? 'Días computables adicionales' : 'Días no computables dentro de esos meses' }}<input v-model.number="benefit.days" class="w-full" type="number" min="0" :max="benefit.kind === 'CTS' ? 29 : benefit.months * 30" required></label>
          <label v-if="benefit.kind === 'CTS'" class="ui-label">Gratificación previa computable<input v-model.trim="benefit.previous_gratification" class="w-full" inputmode="decimal" required></label>
          <template v-else>
            <div><label class="ui-label" for="benefit-health">Cobertura</label><UiSelect id="benefit-health" v-model="benefit.health" :options="[{value:'ESSALUD',label:'EsSalud'},{value:'EPS',label:'EPS'}]" /></div>
            <label class="ui-label">Retención de quinta validada<input v-model.trim="benefit.withholding" class="w-full" inputmode="decimal" required></label>
          </template>
          <label class="ui-label">Fecha contable<input v-model="benefit.posting_date" class="w-full" type="date" required></label>
          <label class="ui-label">Sustento del cálculo<input v-model.trim="benefit.reference" class="w-full" required maxlength="500"></label>
        </fieldset>
        <button type="submit" class="ui-btn ui-btn-primary" :disabled="busy || !benefit.worker || (benefit.kind === 'GRATIFICATION' && !benefit.health)">Guardar cálculo individual</button>
      </form>
      </details>
      <ul class="divide-y divide-line">
        <li v-for="{ reference, data } in workspace.benefits" :key="reference" class="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
          <span>{{ data.worker }} · {{ data.kind === 'CTS' ? 'CTS' : 'Gratificación' }} · Neto {{ money(data.result.net) }}</span>
          <button v-if="data.journal" type="button" class="ui-btn ui-btn-ghost ui-btn-sm" @click="emit('journal', data.journal)">Preparar asiento</button>
        </li>
      </ul>
      <div class="space-y-3 border-t border-line pt-4">
        <div>
          <h2 class="text-sm font-semibold">Liquidación de beneficios por cese</h2>
          <p class="text-xs text-muted">Disponible para trabajadores con fecha de cese registrada dentro del periodo {{ month }}.</p>
        </div>
        <form v-if="endedWorkers.length" class="space-y-3" @submit.prevent="saveSettlement">
          <fieldset :disabled="busy" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
            <div><label class="ui-label" for="settlement-worker">Trabajador cesado</label><UiSelect id="settlement-worker" :model-value="settlement.worker" :options="endedWorkers" @update:model-value="selectSettlement" /></div>
            <label class="ui-label">Remuneración computable<input v-model.trim="settlement.base" class="w-full" inputmode="decimal" required></label>
            <div><label class="ui-label" for="settlement-health">Cobertura bonificación</label><UiSelect id="settlement-health" v-model="settlement.health" :options="[{value:'ESSALUD',label:'EsSalud'},{value:'EPS',label:'EPS'}]" /></div>
            <label class="ui-label">CTS trunca: meses<input v-model.number="settlement.cts_months" class="w-full" type="number" min="0" max="6" required></label>
            <label class="ui-label">CTS trunca: días<input v-model.number="settlement.cts_days" class="w-full" type="number" min="0" max="29" required></label>
            <label class="ui-label">Gratificación previa (1/6 CTS)<input v-model.trim="settlement.previous_gratification" class="w-full" inputmode="decimal" required></label>
            <label class="ui-label">Gratificación trunca: meses<input v-model.number="settlement.gratification_months" class="w-full" type="number" min="0" max="6" required></label>
            <label class="ui-label">Gratificación: días no computables<input v-model.number="settlement.gratification_days" class="w-full" type="number" min="0" max="180" required></label>
            <label class="ui-label">Vacaciones truncas: meses<input v-model.number="settlement.vacation_months" class="w-full" type="number" min="0" max="12" required></label>
            <label class="ui-label">Vacaciones truncas: días<input v-model.number="settlement.vacation_days" class="w-full" type="number" min="0" max="29" required></label>
            <label class="ui-label">Vacaciones pendientes (días)<input v-model.number="settlement.pending_vacation_days" class="w-full" type="number" min="0" max="365" required></label>
            <label class="ui-label">Retención de quinta<input v-model.trim="settlement.withholding" class="w-full" inputmode="decimal" required></label>
            <label class="ui-label">Fecha contable<input v-model="settlement.posting_date" class="w-full" type="date" required></label>
            <label class="ui-label sm:col-span-2">Sustento de liquidación<input v-model.trim="settlement.reference" class="w-full" required maxlength="500"></label>
          </fieldset>
          <button type="submit" class="ui-btn ui-btn-primary ui-btn-sm" :disabled="busy || !settlement.worker">Calcular y guardar liquidación</button>
        </form>
        <p v-else class="text-sm text-muted">No hay trabajadores con fecha de cese en este periodo.</p>
        <ul v-if="workspace.settlements?.length" class="divide-y divide-line">
          <li v-for="{ reference, data } in workspace.settlements" :key="reference" class="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
            <span>{{ data.worker }} · Cese {{ formatAccountingDate(data.ended_on) }} · CTS {{ money(data.result.cts) }} · Grat. {{ money(data.result.gratification) }} · Vac. {{ money(data.result.vacation) }} · Neto {{ money(data.result.net) }}</span>
            <button v-if="data.journal" type="button" class="ui-btn ui-btn-ghost ui-btn-sm" @click="emit('journal', data.journal)">Preparar asiento</button>
          </li>
        </ul>
      </div>
    </section>
    <section v-if="workspace && section === 'payroll-vacations'" class="space-y-3 rounded-lg border border-line bg-surf p-4">
      <form class="space-y-3" @submit.prevent="saveVacation">
        <fieldset :disabled="busy" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
          <div><label class="ui-label" for="vacation-worker">Trabajador</label><UiSelect id="vacation-worker" v-model="vacation.worker" :options="workforce" /></div>
          <label class="ui-label">Inicio<input v-model="vacation.from" type="date" class="w-full" required></label>
          <label class="ui-label">Fin<input v-model="vacation.to" type="date" class="w-full" required></label>
          <label class="ui-label sm:col-span-2">Acuerdo o referencia<input v-model.trim="vacation.reference" class="w-full" required maxlength="500"></label>
        </fieldset>
        <p v-if="vacation.worker" class="text-sm text-muted">Saldo reconocido disponible · {{ vacationBalance(workspace.workers.find(entry => entry.reference === vacation.worker)!.data) }} días</p>
        <button type="submit" class="ui-btn ui-btn-primary" :disabled="busy || !vacation.worker">Registrar descanso</button>
      </form>
      <ul class="divide-y divide-line">
        <li v-for="{ reference, data } in workspace.vacations" :key="reference" class="py-2 text-sm">{{ data.worker }} · {{ formatAccountingDate(data.from) }} a {{ formatAccountingDate(data.to) }} · {{ data.days }} días</li>
      </ul>
    </section>
  </div>
</template>
