<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { CheckCircle2, Plus, RefreshCw, Save, Trash2 } from 'lucide-vue-next';
import { AccountingApiClient, ApiHttpError } from '../api/httpClient';
import type { CompanyId } from '../types/accountingAccount.types';
import type { TaxJournalDraft } from '../types/annualTaxClose.types';
import { formatExactLocalAmount } from '../utils/formatExactLocalAmount';
import UiSelect from '@/shared/ui/UiSelect.vue';

export type BankAccountOption = { id: number; code: string; name: string; currency_mode: string };
export type BankReconciliationItem = {
  date: string;
  kind: 'DEPOSIT_IN_TRANSIT' | 'OUTSTANDING_CHECK' | 'BANK_CHARGE' | 'BANK_CREDIT';
  description: string;
  amount: string;
  reference: string;
};
export type BankReconciliationMovement = {
  line_id: number;
  entry_id: number;
  entry_number: string;
  entry_date: string;
  description: string;
  debit: string;
  credit: string;
  net: string;
};
export type BankReconciliationData = {
  account: BankAccountOption;
  period: string;
  revision: number;
  status: 'DRAFT' | 'RECONCILED';
  statement_balance: string;
  statement_reference: string;
  cleared_line_ids: number[];
  bank_items: BankReconciliationItem[];
  ledger: {
    book_opening_balance: string;
    book_period_debit: string;
    book_period_credit: string;
    book_closing_balance: string;
    movements: BankReconciliationMovement[];
  };
  summary: {
    book_closing_balance: string;
    statement_balance: string;
    deposits_in_transit: string;
    outstanding_checks: string;
    bank_charges: string;
    bank_credits: string;
    adjusted_bank_balance: string;
    adjusted_book_balance: string;
    difference: string;
    is_balanced: boolean;
    adjustment_journal: TaxJournalDraft | null;
  };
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

const itemKinds = [
  { value: 'DEPOSIT_IN_TRANSIT', label: 'Depósito en tránsito (+ Banco)' },
  { value: 'OUTSTANDING_CHECK', label: 'Cheque/giro en tránsito (− Banco)' },
  { value: 'BANK_CHARGE', label: 'Cargo bancario / ITF (− Libros)' },
  { value: 'BANK_CREDIT', label: 'Abono / interés bancario (+ Libros)' },
] as const;

const accounts = ref<BankAccountOption[]>([]);
const selectedAccountId = ref<string>('');
const month = ref(new Date().toISOString().slice(0, 7));
const record = ref<BankReconciliationData | null>(null);
const statementBalance = ref('0.00');
const statementReference = ref('');
const clearedIds = ref<number[]>([]);
const bankItems = ref<BankReconciliationItem[]>([]);
const busy = ref(false);
const error = ref('');
const notice = ref('');

const accountOptions = computed(() => accounts.value.map((a) => ({ value: String(a.id), label: `${a.code} · ${a.name}` })));
const money = (value?: string) => (value === undefined ? '—' : formatExactLocalAmount(value, 'PEN'));

async function run(task: () => Promise<void>) {
  if (busy.value) return;
  busy.value = true;
  error.value = '';
  notice.value = '';
  try {
    await task();
  } catch (reason) {
    error.value = reason instanceof ApiHttpError
      ? Object.values(reason.validationErrors).flat()[0] ?? reason.message
      : 'No se pudo completar la operación de conciliación bancaria.';
  } finally {
    busy.value = false;
  }
}

async function loadAccounts() {
  accounts.value = await client.fetchBankReconciliationAccounts();
  if (!selectedAccountId.value && accounts.value[0]) {
    selectedAccountId.value = String(accounts.value[0].id);
  }
}

async function loadReconciliation() {
  const id = Number(selectedAccountId.value);
  if (!id || !month.value) return;
  const data: BankReconciliationData = await client.fetchBankReconciliation(id, month.value);
  record.value = data;
  statementBalance.value = data.statement_balance;
  statementReference.value = data.statement_reference;
  clearedIds.value = [...data.cleared_line_ids];
  bankItems.value = data.bank_items.map((item: BankReconciliationItem) => ({ ...item }));
}

function toggleCleared(lineId: number) {
  const idx = clearedIds.value.indexOf(lineId);
  if (idx >= 0) clearedIds.value.splice(idx, 1);
  else clearedIds.value.push(lineId);
}

function addItem() {
  bankItems.value.push({
    date: `${month.value}-01`,
    kind: 'BANK_CHARGE',
    description: '',
    amount: '0.00',
    reference: '',
  });
}

function removeItem(index: number) {
  bankItems.value.splice(index, 1);
}

function save(status: 'DRAFT' | 'RECONCILED') {
  const id = Number(selectedAccountId.value);
  if (!id || !record.value || !props.canEdit) return;
  const expected = record.value.revision;
  void run(async () => {
    const saved: BankReconciliationData = await client.saveBankReconciliation(id, month.value, {
      expected_revision: expected,
      status,
      statement_balance: statementBalance.value.trim() || '0.00',
      statement_reference: statementReference.value.trim(),
      cleared_line_ids: clearedIds.value,
      bank_items: bankItems.value,
    });
    record.value = saved;
    statementBalance.value = saved.statement_balance;
    statementReference.value = saved.statement_reference;
    clearedIds.value = [...saved.cleared_line_ids];
    bankItems.value = saved.bank_items.map((item: BankReconciliationItem) => ({ ...item }));
    notice.value = status === 'RECONCILED' ? 'Conciliación bancaria aprobada y guardada.' : 'Borrador de conciliación guardado.';
  });
}

watch([selectedAccountId, month], () => {
  if (selectedAccountId.value && month.value) void run(loadReconciliation);
});

void run(async () => {
  await loadAccounts();
  if (selectedAccountId.value) await loadReconciliation();
});
</script>

<template>
  <div class="space-y-4">
    <header class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 class="text-xl font-bold">Conciliación bancaria</h1>
        <p class="text-sm text-muted">Contraste del saldo contable en Libro Mayor (cuentas 104xxx) frente al estado de cuenta bancario.</p>
      </div>
      <div class="flex flex-wrap items-end gap-3">
        <div class="min-w-64">
          <label for="bank-rec-account" class="ui-label">Cuenta bancaria (104xxx)</label>
          <UiSelect id="bank-rec-account" v-model="selectedAccountId" :options="accountOptions" :disabled="busy || !accountOptions.length" />
        </div>
        <label class="ui-label">Periodo
          <input v-model="month" type="month" :disabled="busy" class="w-full">
        </label>
        <button type="button" class="ui-btn ui-btn-secondary" :disabled="busy || !selectedAccountId" @click="run(loadReconciliation)">
          <RefreshCw class="size-4" aria-hidden="true" /> Actualizar
        </button>
      </div>
    </header>

    <p v-if="error" role="alert" class="rounded-md border border-line bg-surf p-3 text-sm text-neg">{{ error }}</p>
    <p v-if="notice" role="status" class="text-sm text-pos">{{ notice }}</p>
    <p v-if="!busy && !accounts.length" class="rounded-lg border border-line bg-surf p-4 text-sm text-muted">
      No existen cuentas operativas 104xxx activas en el Plan Contable de esta empresa.
    </p>

    <template v-if="record">
      <section class="overflow-hidden rounded-lg border border-line bg-surf">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line px-4 py-3">
          <div class="flex flex-wrap items-center gap-2">
            <span class="rounded-md bg-soft px-2 py-1 text-xs font-semibold" :class="record.status === 'RECONCILED' ? 'text-pos' : 'text-brand'">
              {{ record.status === 'RECONCILED' ? 'Conciliada' : 'Borrador' }}
            </span>
            <span class="text-xs text-muted">Revisión {{ record.revision }}</span>
            <span class="text-xs font-semibold tabular-nums" :class="record.summary.is_balanced ? 'text-pos' : 'text-neg'">
              Diferencia: {{ money(record.summary.difference) }}
            </span>
          </div>
          <div v-if="canEdit" class="flex flex-wrap gap-2">
            <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" :disabled="busy" @click="save('DRAFT')">
              <Save class="size-4" aria-hidden="true" /> Guardar borrador
            </button>
            <button type="button" class="ui-btn ui-btn-primary ui-btn-sm" :disabled="busy" @click="save('RECONCILED')">
              <CheckCircle2 class="size-4" aria-hidden="true" /> Marcar conciliada
            </button>
            <button v-if="record.summary.adjustment_journal" type="button" class="ui-btn ui-btn-secondary ui-btn-sm"
              @click="emit('prepare-journal', record.summary.adjustment_journal)">
              Preparar asiento de ajuste
            </button>
          </div>
        </div>

        <dl class="grid grid-cols-2 gap-px bg-line lg:grid-cols-4">
          <div class="bg-surf px-4 py-3">
            <dt class="text-xs text-muted">Saldo libros (Mayor)</dt>
            <dd class="mt-0.5 text-base font-semibold tabular-nums">{{ money(record.summary.book_closing_balance) }}</dd>
          </div>
          <div class="bg-surf px-4 py-3">
            <dt class="text-xs text-muted">Saldo extracto bancario</dt>
            <dd class="mt-0.5 text-base font-semibold tabular-nums">{{ money(record.summary.statement_balance) }}</dd>
          </div>
          <div class="bg-surf px-4 py-3">
            <dt class="text-xs text-muted">Saldo banco ajustado</dt>
            <dd class="mt-0.5 text-base font-semibold tabular-nums">{{ money(record.summary.adjusted_bank_balance) }}</dd>
          </div>
          <div class="bg-surf px-4 py-3">
            <dt class="text-xs text-muted">Saldo libros ajustado</dt>
            <dd class="mt-0.5 text-base font-semibold tabular-nums">{{ money(record.summary.adjusted_book_balance) }}</dd>
          </div>
        </dl>
      </section>

      <section class="grid gap-3 rounded-lg border border-line bg-surf p-4 sm:grid-cols-2">
        <label class="ui-label">Saldo final según extracto bancario (S/)
          <input v-model.trim="statementBalance" inputmode="decimal" :disabled="!canEdit || busy" class="w-full">
        </label>
        <label class="ui-label">Referencia del estado de cuenta (banco / N° extracto)
          <input v-model.trim="statementReference" maxlength="250" :disabled="!canEdit || busy" class="w-full">
        </label>
      </section>

      <section class="space-y-3 rounded-lg border border-line bg-surf p-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <h2 class="text-sm font-semibold">Partidas conciliatorias</h2>
          <button v-if="canEdit" type="button" class="ui-btn ui-btn-secondary ui-btn-sm" :disabled="busy" @click="addItem">
            <Plus class="size-4" aria-hidden="true" /> Agregar partida
          </button>
        </div>
        <p v-if="!bankItems.length" class="text-sm text-muted">Sin partidas en tránsito ni cargos/abonos bancarios pendientes.</p>
        <div v-else class="space-y-2">
          <div v-for="(item, index) in bankItems" :key="index" class="grid gap-2 rounded-md border border-line p-3 sm:grid-cols-12">
            <label class="ui-label sm:col-span-2">Fecha<input v-model="item.date" type="date" :disabled="!canEdit || busy" class="w-full"></label>
            <div class="sm:col-span-3">
              <label class="ui-label">Tipo</label>
              <UiSelect v-model="item.kind" :options="itemKinds" :disabled="!canEdit || busy" />
            </div>
            <label class="ui-label sm:col-span-3">Descripción<input v-model.trim="item.description" maxlength="160" :disabled="!canEdit || busy" class="w-full"></label>
            <label class="ui-label sm:col-span-2">Importe<input v-model.trim="item.amount" inputmode="decimal" :disabled="!canEdit || busy" class="w-full"></label>
            <div class="flex items-end gap-1 sm:col-span-2">
              <label class="ui-label flex-1">Ref.<input v-model.trim="item.reference" maxlength="160" :disabled="!canEdit || busy" class="w-full"></label>
              <button v-if="canEdit" type="button" class="ui-btn ui-btn-ghost ui-btn-sm" aria-label="Eliminar partida" @click="removeItem(index)">
                <Trash2 class="size-4" aria-hidden="true" />
              </button>
            </div>
          </div>
        </div>
      </section>

      <section class="overflow-hidden rounded-lg border border-line bg-surf">
        <h2 class="border-b border-line px-4 py-3 text-sm font-semibold">
          Movimientos contabilizados del periodo ({{ record.ledger.movements.length }}) · Apertura: {{ money(record.ledger.book_opening_balance) }}
        </h2>
        <p v-if="!record.ledger.movements.length" class="px-4 py-6 text-sm text-muted">No hay movimientos contabilizados para esta cuenta en {{ month }}.</p>
        <div v-else class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr class="border-b border-line text-left text-xs text-muted">
                <th class="p-2">Extracto</th>
                <th class="p-2">Fecha</th>
                <th class="p-2">Asiento</th>
                <th class="p-2">Glosa</th>
                <th class="p-2 text-right">Debe</th>
                <th class="p-2 text-right">Haber</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="mov in record.ledger.movements" :key="mov.line_id" class="border-t border-line">
                <td class="p-2">
                  <input type="checkbox" :checked="clearedIds.includes(mov.line_id)" :disabled="!canEdit || busy" @change="toggleCleared(mov.line_id)">
                </td>
                <td class="p-2 whitespace-nowrap">{{ mov.entry_date }}</td>
                <td class="p-2 whitespace-nowrap font-mono text-xs">{{ mov.entry_number }}</td>
                <td class="p-2">{{ mov.description }}</td>
                <td class="p-2 text-right tabular-nums">{{ money(mov.debit) }}</td>
                <td class="p-2 text-right tabular-nums">{{ money(mov.credit) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </template>
  </div>
</template>
