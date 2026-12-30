<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Download, RefreshCw } from 'lucide-vue-next';
import { AccountingApiClient, ApiHttpError } from '../api/httpClient';
import type { CompanyId } from '../types/accountingAccount.types';
import type { TaxJournalDraft } from '../types/annualTaxClose.types';
import { formatExactLocalAmount } from '../utils/formatExactLocalAmount';

type OpenItemRow = {
  entity_id: number | null;
  tax_id: string;
  legal_name: string;
  account_id: number;
  account_code: string;
  account_name: string;
  debit_total: string;
  credit_total: string;
  balance: string;
  oldest_open_date: string | null;
  last_movement_date: string;
  movement_count: number;
  days_old: number;
  aging_bucket: string;
  settlement_journal: TaxJournalDraft | null;
};

type OpenItemsReport = {
  kind: 'receivables' | 'payables';
  as_of: string;
  currency: string;
  aging: {
    current: string;
    days_1_30: string;
    days_31_60: string;
    days_61_90: string;
    days_over_90: string;
    total_open: string;
  };
  count: number;
  items: OpenItemRow[];
};

const props = defineProps<{
  activeCompanyId: CompanyId;
  getAccessToken: () => string | null;
  canEdit: boolean;
}>();
const emit = defineEmits<{ 'prepare-journal': [draft: TaxJournalDraft] }>();

const client = new AccountingApiClient('', {
  getActiveCompanyId: () => props.activeCompanyId,
  getAccessToken: props.getAccessToken,
});

const kind = ref<'receivables' | 'payables'>('receivables');
const asOf = ref(new Date().toISOString().slice(0, 10));
const onlyOpen = ref(true);
const search = ref('');
const report = ref<OpenItemsReport | null>(null);
const busy = ref(false);
const error = ref('');

const money = (value?: string) => (value === undefined ? '—' : formatExactLocalAmount(value, 'PEN'));
const bucketLabels: Record<string, string> = {
  current: 'Al día',
  days_1_30: '1–30 d',
  days_31_60: '31–60 d',
  days_61_90: '61–90 d',
  days_over_90: '> 90 d',
};

const filteredItems = computed(() => {
  const list = report.value?.items ?? [];
  const q = search.value.trim().toLowerCase();
  if (!q) return list;
  return list.filter((row) => row.legal_name.toLowerCase().includes(q)
    || row.tax_id.toLowerCase().includes(q)
    || row.account_code.includes(q));
});

async function load() {
  if (busy.value) return;
  busy.value = true;
  error.value = '';
  try {
    report.value = await client.fetchOpenItems(kind.value, asOf.value, onlyOpen.value);
  } catch (reason) {
    error.value = reason instanceof ApiHttpError ? reason.message : 'No se pudo consultar el auxiliar CxC/CxP.';
  } finally {
    busy.value = false;
  }
}

async function downloadCsv() {
  if (busy.value) return;
  busy.value = true;
  error.value = '';
  try {
    const { blob, filename } = await client.downloadOpenItemsCsv(kind.value, asOf.value, onlyOpen.value);
    const url = URL.createObjectURL(blob);
    const anchor = document.createElement('a');
    anchor.href = url;
    anchor.download = filename || `${kind.value === 'receivables' ? 'CxC' : 'CxP'}-${asOf.value}.csv`;
    anchor.click();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
  } catch (reason) {
    error.value = reason instanceof ApiHttpError ? reason.message : 'No se pudo descargar el CSV.';
  } finally {
    busy.value = false;
  }
}

watch([kind, asOf, onlyOpen], () => { void load(); });
void load();
</script>

<template>
  <div class="space-y-4">
    <header class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 class="text-xl font-bold">Cuentas por Cobrar y por Pagar</h1>
        <p class="text-sm text-muted">Auxiliar por tercero y antigüedad de saldos calculados directamente desde el Libro Diario.</p>
      </div>
      <div class="flex flex-wrap items-end gap-2">
        <div class="inline-flex rounded-lg border border-line bg-surf p-1">
          <button type="button" class="ui-btn ui-btn-sm" :class="kind === 'receivables' ? 'ui-btn-primary' : 'ui-btn-ghost'"
            :disabled="busy" @click="kind = 'receivables'">CxC (12 / 13)</button>
          <button type="button" class="ui-btn ui-btn-sm" :class="kind === 'payables' ? 'ui-btn-primary' : 'ui-btn-ghost'"
            :disabled="busy" @click="kind = 'payables'">CxP (42 / 43)</button>
        </div>
        <label class="ui-label">Corte al
          <input v-model="asOf" type="date" :disabled="busy" class="w-full">
        </label>
        <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" :disabled="busy" @click="load">
          <RefreshCw class="size-4" aria-hidden="true" /> Actualizar
        </button>
        <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" :disabled="busy || !report" @click="downloadCsv">
          <Download class="size-4" aria-hidden="true" /> Exportar CSV
        </button>
      </div>
    </header>

    <p v-if="error" role="alert" class="rounded-md border border-line bg-surf p-3 text-sm text-neg">{{ error }}</p>

    <template v-if="report">
      <dl class="grid grid-cols-2 gap-2 lg:grid-cols-6">
        <div class="rounded-lg border border-line bg-surf p-3"><dt class="text-xs text-muted">Total abierto</dt><dd class="font-semibold text-brand tabular-nums">{{ money(report.aging.total_open) }}</dd></div>
        <div class="rounded-lg border border-line bg-surf p-3"><dt class="text-xs text-muted">Al día</dt><dd class="font-semibold tabular-nums">{{ money(report.aging.current) }}</dd></div>
        <div class="rounded-lg border border-line bg-surf p-3"><dt class="text-xs text-muted">1–30 días</dt><dd class="font-semibold tabular-nums">{{ money(report.aging.days_1_30) }}</dd></div>
        <div class="rounded-lg border border-line bg-surf p-3"><dt class="text-xs text-muted">31–60 días</dt><dd class="font-semibold tabular-nums">{{ money(report.aging.days_31_60) }}</dd></div>
        <div class="rounded-lg border border-line bg-surf p-3"><dt class="text-xs text-muted">61–90 días</dt><dd class="font-semibold text-warn tabular-nums">{{ money(report.aging.days_61_90) }}</dd></div>
        <div class="rounded-lg border border-line bg-surf p-3"><dt class="text-xs text-muted">&gt; 90 días</dt><dd class="font-semibold text-neg tabular-nums">{{ money(report.aging.days_over_90) }}</dd></div>
      </dl>

      <section class="overflow-hidden rounded-lg border border-line bg-surf">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line px-4 py-3">
          <input v-model.trim="search" type="search" placeholder="Filtrar por RUC, tercero o cuenta…" class="w-full max-w-xs">
          <label class="flex items-center gap-2 text-xs">
            <input v-model="onlyOpen" type="checkbox"> Solo saldos pendientes
          </label>
        </div>
        <p v-if="!filteredItems.length" class="px-4 py-6 text-sm text-muted">No hay partidas que coincidan con el criterio seleccionado.</p>
        <div v-else class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr class="border-b border-line text-left text-xs text-muted">
                <th class="p-2">Tercero</th>
                <th class="p-2">Cuenta</th>
                <th class="p-2 text-right">Debe</th>
                <th class="p-2 text-right">Haber</th>
                <th class="p-2 text-right">Saldo</th>
                <th class="p-2">Antigüedad</th>
                <th v-if="canEdit" class="p-2 text-right">Acción</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in filteredItems" :key="(row.entity_id ?? 0) + ':' + row.account_id" class="border-t border-line">
                <td class="p-2">{{ row.legal_name }}<span class="block text-xs text-muted">{{ row.tax_id }}</span></td>
                <td class="p-2 whitespace-nowrap font-mono text-xs">{{ row.account_code }}<span class="block font-sans text-muted">{{ row.account_name }}</span></td>
                <td class="p-2 text-right tabular-nums">{{ money(row.debit_total) }}</td>
                <td class="p-2 text-right tabular-nums">{{ money(row.credit_total) }}</td>
                <td class="p-2 text-right font-semibold tabular-nums">{{ money(row.balance) }}</td>
                <td class="p-2 whitespace-nowrap text-xs">{{ bucketLabels[row.aging_bucket] ?? row.aging_bucket }} ({{ row.days_old }} d)</td>
                <td v-if="canEdit" class="p-2 text-right">
                  <button v-if="row.settlement_journal" type="button" class="ui-btn ui-btn-ghost ui-btn-sm"
                    @click="emit('prepare-journal', row.settlement_journal)">
                    {{ kind === 'receivables' ? 'Registrar cobro' : 'Registrar pago' }}
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </template>
  </div>
</template>
