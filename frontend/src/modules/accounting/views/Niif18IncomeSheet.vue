<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { RefreshCw } from 'lucide-vue-next';
import { AccountingApiClient, ApiHttpError } from '../api/httpClient';
import type { CompanyId } from '../types/accountingAccount.types';
import { formatExactLocalAmount } from '../utils/formatExactLocalAmount';
import UiSelect from '@/shared/ui/UiSelect.vue';

type Niif18Line = { account_id: number; code: string; name: string; amount: string };
type Niif18Category = { label: string; lines: Niif18Line[]; subtotal: string };
type Niif18Report = {
  as_of: string;
  fiscal_year: number;
  currency: string;
  main_activity: 'STANDARD' | 'INVESTING' | 'FINANCING';
  presentation_mode: 'NIIF_18_OFFICIAL' | 'NIIF_18_SIMULATION';
  framework: { framework_code: string | null; edition_code: string | null; niif_18_active: boolean; notice: string };
  categories: Record<'OPERATING' | 'INVESTING' | 'FINANCING' | 'INCOME_TAX' | 'DISCONTINUED_OPERATIONS', Niif18Category>;
  subtotals: {
    operating_profit: string;
    profit_before_financing_and_tax: string;
    profit_before_tax: string;
    profit_from_continuing: string;
    net_profit: string;
  };
  reconciliation: { ledger_net_result: string; difference: string; reconciled: boolean };
};

const props = defineProps<{
  activeCompanyId: CompanyId;
  getAccessToken: () => string | null;
  asOf: string;
}>();

const client = computed(() => new AccountingApiClient('', {
  getAccessToken: props.getAccessToken,
  getActiveCompanyId: () => props.activeCompanyId,
}));

const mainActivity = ref<'STANDARD' | 'INVESTING' | 'FINANCING'>('STANDARD');
const activities = [
  { value: 'STANDARD', label: 'Actividad principal estándar' },
  { value: 'INVESTING', label: 'Inversión como actividad principal (excepción NIIF 18)' },
  { value: 'FINANCING', label: 'Financiación como actividad principal (excepción NIIF 18)' },
] as const;

const report = ref<Niif18Report | null>(null);
const loading = ref(false);
const error = ref('');

const money = (value?: string) => (value === undefined ? '—' : formatExactLocalAmount(value, report.value?.currency ?? 'PEN'));

async function load() {
  if (!props.asOf || loading.value) return;
  loading.value = true;
  error.value = '';
  try {
    report.value = await client.value.fetchNiif18Income(props.asOf, mainActivity.value);
  } catch (reason) {
    error.value = reason instanceof ApiHttpError ? reason.message : 'No se pudo consultar el Estado de Resultados NIIF 18.';
  } finally {
    loading.value = false;
  }
}

watch([() => props.activeCompanyId, () => props.asOf, mainActivity], () => { void load(); }, { immediate: true });
</script>

<template>
  <section class="space-y-4" aria-label="Estado de Resultados NIIF 18">
    <div class="flex flex-wrap items-end justify-between gap-3 rounded-lg border border-border bg-surface p-4">
      <div>
        <h2 class="text-base font-semibold">Estado de Resultados · Estructura NIIF 18 (F7.6)</h2>
        <p class="text-xs text-muted">Cinco categorías y dos subtotales obligatorios conciliados contra el Libro Diario al {{ asOf }}.</p>
      </div>
      <div class="flex flex-wrap items-end gap-2">
        <div class="min-w-64">
          <label for="niif18-main-activity" class="ui-label">Actividad principal (excepciones NIIF 18)</label>
          <UiSelect id="niif18-main-activity" v-model="mainActivity" :options="activities" :disabled="loading" />
        </div>
        <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" :disabled="loading" @click="load">
          <RefreshCw class="size-4" :class="{ 'animate-spin': loading }" aria-hidden="true" /> Actualizar
        </button>
      </div>
    </div>

    <p v-if="error" role="alert" class="rounded-md border border-border bg-surface p-3 text-sm text-neg">{{ error }}</p>

    <template v-if="report">
      <div class="rounded-lg border border-border bg-soft p-3 text-xs">
        <span class="mr-2 rounded bg-surface px-2 py-0.5 font-semibold" :class="report.framework.niif_18_active ? 'text-pos' : 'text-warn'">
          {{ report.framework.niif_18_active ? 'NIIF 18 Oficial (F7.0)' : 'Simulación comparativa' }}
        </span>
        <span class="text-muted">{{ report.framework.notice }}</span>
      </div>

      <div class="overflow-hidden rounded-lg border border-border bg-surface">
        <table class="w-full text-sm">
          <thead>
            <tr class="border-b border-border text-left text-xs text-muted">
              <th class="p-3">Categoría / Cuenta</th>
              <th class="p-3 text-right">Importe ({{ report.currency }})</th>
            </tr>
          </thead>
          <tbody>
            <template v-for="(catKey, idx) in (['OPERATING', 'INVESTING', 'FINANCING', 'INCOME_TAX', 'DISCONTINUED_OPERATIONS'] as const)" :key="catKey">
              <tr class="border-t border-border bg-soft/60 font-semibold">
                <td class="p-3">{{ idx + 1 }}. {{ report.categories[catKey].label }}</td>
                <td class="p-3 text-right tabular-nums">{{ money(report.categories[catKey].subtotal) }}</td>
              </tr>
              <tr v-for="line in report.categories[catKey].lines" :key="line.account_id" class="border-t border-border text-xs">
                <td class="py-2 pl-6 pr-3"><span class="font-mono text-muted">{{ line.code }}</span> · {{ line.name }}</td>
                <td class="py-2 px-3 text-right tabular-nums">{{ money(line.amount) }}</td>
              </tr>
              <tr v-if="catKey === 'OPERATING'" class="border-t-2 border-border bg-brand/5 font-semibold">
                <td class="p-3">Subtotal NIIF 18 · Resultado operativo</td>
                <td class="p-3 text-right tabular-nums">{{ money(report.subtotals.operating_profit) }}</td>
              </tr>
              <tr v-if="catKey === 'INVESTING'" class="border-t-2 border-border bg-brand/5 font-semibold">
                <td class="p-3">Subtotal NIIF 18 · Resultado antes de financiación e impuesto a las ganancias</td>
                <td class="p-3 text-right tabular-nums">{{ money(report.subtotals.profit_before_financing_and_tax) }}</td>
              </tr>
            </template>
          </tbody>
          <tfoot>
            <tr class="border-t-2 border-border bg-soft font-bold">
              <td class="p-3">Resultado neto del ejercicio ({{ report.reconciliation.reconciled ? 'Conciliado con Libro Diario' : 'Diferencia detectada' }})</td>
              <td class="p-3 text-right tabular-nums">{{ money(report.subtotals.net_profit) }}</td>
            </tr>
          </tfoot>
        </table>
      </div>
    </template>
  </section>
</template>
