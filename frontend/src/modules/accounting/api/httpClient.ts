import type { DaotReport, PdbInput, PdbReport } from '../types/externalTaxReports.types';
import type { MonthlyPaper, MonthlyProfile, MonthlyWork, PayrollRow } from '../types/monthlyWork.types';
import type { SunatCalendarProfile, SunatCalendarReport } from '../types/sunatCalendar.types';
import type { TaxClose, TaxCloseAction, TaxCloseInputs, TaxCloseRevision, TaxCloseTrialBalance, TaxOpeningSource } from '../types/annualTaxClose.types';
import { reportUnauthorizedBearer } from '@/shared/auth/sessionInvalidation';
import {
  accountingAccountTreeApiResponseSchema,
  createAccountingAccountDtoSchema,
  singleAccountingAccountApiResponseSchema,
  type CreateAccountingAccountFormValues,
} from '../schemas/accountingAccount.schema';
import type {
  AccountId,
  AccountingAccountResponse,
  CompanyId,
  CreateAccountingAccountPayload,
  UpdateAccountingAccountPayload,
} from '../types/accountingAccount.types';
import type {
  CashFlowAreaItem,
  CompanyAreaItem,
  CostCenterItem,
  CurrencyItem,
  FinancialStatementRubricItem,
  SunatCatalogItem,
} from '../types/catalogs.types';
import type {
  CreateJournalEntryPayload,
  JournalEntryResponse,
  JournalEditorAccount,
  CompanySubdiaryItem,
  NextCorrelativeResponse,
  OperationalAccount,
} from '../types/journalEntry.types';
import type { SeeCatalogItem, SeeCatalogSummary, SeePage, SeeUbigeo, SeeCompanyVisibility, SeeCompanyVisibilityRevision } from '../types/seeReferences.types';
import { buildDocumentJournalEntityQuery } from './documentJournalEntityQuery';
import type { DocumentJournalModule, DocumentJournalSettings, UpdateDocumentJournalSettings, DocumentJournalInput, DocumentJournalRecord, DocumentJournalPage, DocumentJournalEntityPage, TaxRegisterPage, TaxRegisterSummary } from '../types/documentJournal.types';
import type { FiscalPeriodAction, FiscalPeriodSummary, FiscalPeriodTransitionResult } from '../types/fiscalPeriod.types';
import type { FinancialSnapshot, GeneralLedgerPage } from '../types/financialSnapshot.types';
import type { TrialBalanceReport, EquityChangesReport, IndirectCashFlowReport, NiifNotesResponse } from '../types/financialContinuation.types';
import type { FinancialReportCode, FinancialReportLayoutResponse, FinancialReportLayoutSettings } from '../types/financialLayout.types';
import type { AnnualCashFlowReport, CashFlowPresentationResponse, CashFlowPresentationSettings, CashFlowPresentationRevision, CashFlowQuery, CashFlowReport } from '../types/cashFlow.types';
import type {
  CompanyOnboardingResult, PcgeTemplateSummary, CreateCompanyOnboardingPayload,
  SunatContributorType, SunatCiiuClass, SunatTaxCode,
} from '@/modules/company/types/companyOnboarding.types';
import type { EntityMaster, EntityMasterInput, EntityMasterPage } from '@/modules/company/types/entityMaster.types';
import type { CompanyFiscalProfile, CreateCompanyFiscalProfilePayload } from '@/modules/company/types/companyFiscalProfile.types';
import type { CostCenterInput, CostCenterMaster, CostCenterPage, CostCenterStatus } from '@/modules/company/types/costCenterMaster.types';
import type {
  CompanyExchangeRatesResponse,
  CompanySettingsData,
  SaveCompanyExchangeRatesPayload,
  UpdateCompanySettingsPayload,
} from '@/modules/company/types/companySettings.types';

/**
 * Proveedor reactivo/dinámico de credenciales y contexto de empresa activa para el cliente HTTP.
 */
export interface HttpAuthContextProvider {
  readonly getAccessToken: () => string | null;
  readonly getActiveCompanyId: () => CompanyId | null;
  readonly onUnauthorized?: () => void;
}

/**
 * Error estructurado de API que conserva los errores de validación 422 de Laravel.
 */
export class ApiHttpError extends Error {
  public constructor(
    public readonly status: number,
    message: string,
    public readonly validationErrors: Readonly<Record<string, readonly string[]>> = {},
  ) {
    super(message);
    this.name = 'ApiHttpError';
  }
}

/**
 * Cliente HTTP tipado sin dependencias pesadas basado en `fetch` estándar,
 * con inyección automática del token Sanctum (`Authorization: Bearer ...`)
 * y del encabezado multi-tenant (`X-Company-Id`).
 */
export class AccountingApiClient {
  private readonly baseUrl: string;

  public constructor(
    baseUrl: string,
    private readonly authContext: HttpAuthContextProvider,
  ) {
    this.baseUrl = baseUrl.replace(/\/+$/, '');
  }

  /**
   * Construye los encabezados por petición inyectando `Authorization` y `X-Company-Id`.
   */
  private buildHeaders(requireTenantHeader: boolean, requestToken: string | null): Headers {
    const headers = new Headers({
      Accept: 'application/json',
      'Content-Type': 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
    });

    if (requestToken !== null && requestToken.trim() !== '') {
      headers.set('Authorization', `Bearer ${requestToken}`);
    }

    const activeCompanyId = this.authContext.getActiveCompanyId();
    if (activeCompanyId !== null) {
      headers.set('X-Company-Id', String(activeCompanyId));
    } else if (requireTenantHeader) {
      throw new ApiHttpError(
        400,
        'Operación bloqueada en cliente: No hay una empresa activa seleccionada (X-Company-Id).',
      );
    }

    return headers;
  }

  private async request<TResponse>(
    path: string,
    init: RequestInit,
    requireTenantHeader = true,
  ): Promise<TResponse> {
    // Captura el Bearer realmente enviado; evita invalidar sesiones nuevas
    // por respuestas 401 de solicitudes anteriores.
    const requestToken = this.authContext.getAccessToken();
    const headers = this.buildHeaders(requireTenantHeader, requestToken);
    // The caller can attach an Idempotency-Key. Never allow RequestInit to
    // override the authenticated Bearer or active-company tenant header.
    const idempotencyKey = new Headers(init.headers).get('Idempotency-Key');
    if (idempotencyKey) headers.set('Idempotency-Key', idempotencyKey);
    const response = await fetch(`${this.baseUrl}${path}`, {
      ...init,
      headers,
    });

    if (response.status === 401 && requestToken?.trim()) {
      reportUnauthorizedBearer(requestToken);
      this.authContext.onUnauthorized?.();
    }

    const rawBody: unknown = await response.json().catch(() => null);

    if (!response.ok) {
      const errorObj =
        typeof rawBody === 'object' && rawBody !== null
          ? (rawBody as Record<string, unknown>)
          : {};
      const message =
        typeof errorObj.message === 'string'
          ? errorObj.message
          : `Error HTTP ${response.status} al comunicarse con el servidor contable.`;
      const validationErrors =
        typeof errorObj.errors === 'object' && errorObj.errors !== null
          ? (errorObj.errors as Record<string, readonly string[]>)
          : {};

      throw new ApiHttpError(response.status, message, validationErrors);
    }

    return rawBody as TResponse;
  }

  /**
   * Obtiene el árbol jerárquico del Plan de Cuentas y valida el contrato en tiempo de ejecución con Zod.
   */
  public async fetchAccountTree(params?: {
    readonly onlyActive?: boolean;
    readonly codePrefix?: string;
    readonly signal?: AbortSignal;
  }): Promise<readonly AccountingAccountResponse[]> {
    const searchParams = new URLSearchParams();
    if (params?.onlyActive !== undefined) {
      searchParams.set('only_active', params.onlyActive ? '1' : '0');
    }
    if (params?.codePrefix !== undefined && params.codePrefix.trim() !== '') {
      searchParams.set('code_prefix', params.codePrefix.trim());
    }

    const queryString = searchParams.toString();
    const url = `/api/v1/accounting/accounts/tree${queryString ? `?${queryString}` : ''}`;

    const rawPayload = await this.request<unknown>(url, { method: 'GET', signal: params?.signal });
    const parsed = accountingAccountTreeApiResponseSchema.parse(rawPayload);

    return parsed.data;
  }

  /**
   * Valida el formulario con Zod (incluyendo reglas cruzadas `superRefine`),
   * envía el DTO limpio al backend y valida la respuesta con `singleAccountingAccountApiResponseSchema`.
   */
  public async createAccount(
    formValues: CreateAccountingAccountPayload | CreateAccountingAccountFormValues,
  ): Promise<AccountingAccountResponse> {
    const validatedDto = createAccountingAccountDtoSchema.parse({
      is_active: true,
      ...formValues,
      parent_id: formValues.parent_id === null ? null : Number(formValues.parent_id),
    });

    const rawPayload = await this.request<unknown>('/api/v1/accounting/accounts', {
      method: 'POST',
      body: JSON.stringify(validatedDto),
    });

    return singleAccountingAccountApiResponseSchema.parse(rawPayload).data;
  }

  /**
   * Actualiza la configuración operativa de una cuenta (`PUT /api/v1/accounting/accounts/{id}`).
   * El código, nivel, naturaleza y padre son inmutables y no se envían.
   */
  public async updateAccount(
    accountId: AccountId,
    payload: UpdateAccountingAccountPayload,
  ): Promise<AccountingAccountResponse> {
    const rawPayload = await this.request<unknown>(`/api/v1/accounting/accounts/${accountId}`, {
      method: 'PUT',
      body: JSON.stringify(payload),
    });

    return singleAccountingAccountApiResponseSchema.parse(rawPayload).data;
  }

  /**
   * Desactiva lógicamente una cuenta contable (`PATCH /api/v1/accounting/accounts/{id}/deactivate`).
   */
  public async deactivateAccount(accountId: AccountId): Promise<AccountingAccountResponse> {
    const rawPayload = await this.request<unknown>(
      `/api/v1/accounting/accounts/${accountId}/deactivate`,
      {
        method: 'PATCH',
      },
    );

    return singleAccountingAccountApiResponseSchema.parse(rawPayload).data;
  }

  /**
   * Catálogos oficiales de monedas disponibles (PEN, USD, EUR).
   */
  public async fetchCurrencies(): Promise<readonly CurrencyItem[]> {
    const rawPayload = await this.request<{ data: CurrencyItem[] }>(
      '/api/v1/catalogs/currencies',
      { method: 'GET' },
      false,
    );
    return rawPayload.data;
  }

  /**
   * Catálogo oficial de Rubros de Estados Financieros (SMV / NIIF 18 / PCGE 2026).
   */
  public async fetchFinancialStatementRubrics(params?: {
    readonly statementType?: string;
  }): Promise<readonly FinancialStatementRubricItem[]> {
    const searchParams = new URLSearchParams();
    if (params?.statementType) {
      searchParams.set('statement_type', params.statementType);
    }
    const query = searchParams.toString();
    const rawPayload = await this.request<{ data: FinancialStatementRubricItem[] }>(
      `/api/v1/catalogs/financial-statement-rubrics${query ? `?${query}` : ''}`,
      { method: 'GET' },
      false,
    );
    return rawPayload.data;
  }

  /**
   * Centros de costos con asignación de cuentas de amarre (94 / 95 y 79).
   */
  public async fetchCostCenters(): Promise<readonly CostCenterItem[]> {
    const rawPayload = await this.request<{ data: CostCenterItem[] }>(
      '/api/v1/company/cost-centers',
      { method: 'GET' },
      true,
    );
    return rawPayload.data;
  }

  public async fetchCostCenterMaster(params: { search: string; status: CostCenterStatus; page: number; signal?: AbortSignal }): Promise<CostCenterPage> {
    const query = new URLSearchParams({ search: params.search, status: params.status, page: String(params.page), per_page: '25' });
    return this.request<CostCenterPage>(`/api/v1/company/cost-centers/manage?${query}`, { method: 'GET', signal: params.signal }, true);
  }

  public async createCostCenter(payload: CostCenterInput): Promise<CostCenterMaster> {
    const result = await this.request<{ data: CostCenterMaster }>('/api/v1/company/cost-centers', { method: 'POST', body: JSON.stringify(payload) }, true);
    return result.data;
  }

  public async updateCostCenter(id: number, payload: CostCenterInput): Promise<CostCenterMaster> {
    const result = await this.request<{ data: CostCenterMaster }>(`/api/v1/company/cost-centers/${id}`, { method: 'PUT', body: JSON.stringify(payload) }, true);
    return result.data;
  }

  public async deactivateCostCenter(id: number): Promise<CostCenterMaster> {
    const result = await this.request<{ data: CostCenterMaster }>(`/api/v1/company/cost-centers/${id}/deactivate`, { method: 'PATCH' }, true);
    return result.data;
  }

  /**
   * Áreas de flujo de efectivo por categoría de actividad (NIC 7).
   */
  public async fetchCompanyAreas(): Promise<readonly CompanyAreaItem[]> {
    const result = await this.request<{ data: CompanyAreaItem[] }>(
      '/api/v1/company/areas', { method: 'GET' }, true,
    );
    return result.data;
  }

  public async fetchCashFlowAreas(params?: {
    readonly category?: string;
  }): Promise<readonly CashFlowAreaItem[]> {
    const searchParams = new URLSearchParams();
    if (params?.category) {
      searchParams.set('activity_category', params.category);
    }
    const query = searchParams.toString();
    const rawPayload = await this.request<{ data: CashFlowAreaItem[] }>(
      `/api/v1/company/cash-flow-areas${query ? `?${query}` : ''}`,
      { method: 'GET' },
      true,
    );
    return rawPayload.data;
  }

  /**
   * Catálogos y tablas de referencia de SUNAT (ej. tabla 02 comprobantes, 03 bancos, etc.).
   */
  public async fetchSunatTable(
    tableNumber: number | string,
    signal?: AbortSignal,
  ): Promise<readonly SunatCatalogItem[]> {
    return (await this.fetchSunatTableReference(tableNumber, signal)).data;
  }

  /** Return edition metadata alongside PLE rows for the global reference browser. */
  public async fetchSunatTableReference(
    tableNumber: number | string,
    signal?: AbortSignal,
    version: 'latest' | 'legacy-seed' | '2015-06-anexo-3' = 'latest',
  ): Promise<{ data: readonly SunatCatalogItem[]; meta: { version?: string; classification?: string; source_url?: string | null; amendment_url?: string | null } }> {
    const num = String(tableNumber).padStart(2, '0');
    const suffix = version === 'latest' ? '' : `?version=${encodeURIComponent(version)}`;
    const rawPayload = await this.request<{ data: SunatCatalogItem[]; meta: { version?: string; classification?: string; source_url?: string | null; amendment_url?: string | null } }>(
      `/api/v1/catalogs/sunat/${num}${suffix}`,
      { method: 'GET', signal },
      false,
    );
    // SUNAT tables expose either name or description; normalize at the API boundary.
    return {
      data: rawPayload.data.map((item) => ({
        ...item,
        description: typeof item.description === 'string' && item.description.trim()
          ? item.description
          : typeof item.name === 'string' && item.name.trim() ? item.name : item.code,
      })),
      meta: rawPayload.meta,
    };
  }

  /** RUC annexes and CIIU, separate from both PLE/SIRE and SEE tables. */
  public async fetchSunatRucReference(
    dataset: 'contributor-types' | 'ciiu' | 'tax-codes',
    signal?: AbortSignal,
  ): Promise<readonly (SunatContributorType | SunatCiiuClass | SunatTaxCode)[]> {
    const result = await this.request<{ data: (SunatContributorType | SunatCiiuClass | SunatTaxCode)[] }>(
      `/api/v1/catalogs/sunat-ruc/${dataset}`, { method: 'GET', signal }, false,
    );
    return result.data;
  }

  /** Global electronic invoicing references. Independent of PLE/SIRE catalogs. */
  public async fetchSeeCatalogs(signal?: AbortSignal): Promise<readonly SeeCatalogSummary[]> {
    const result = await this.request<{ data: SeeCatalogSummary[] }>(
      '/api/v1/catalogs/sunat-see', { method: 'GET', signal }, false,
    );
    return result.data;
  }

  public async fetchSeeCatalog(
    number: string,
    params: { readonly q: string; readonly page: number; readonly version?: string; readonly signal?: AbortSignal },
  ): Promise<SeePage<SeeCatalogItem>> {
    const query = new URLSearchParams({ page: String(params.page), per_page: '3000' });
    if (params.q.trim()) query.set('q', params.q.trim());
    if (params.version && params.version !== 'latest') query.set('version', params.version);
    return this.request<SeePage<SeeCatalogItem>>(
      `/api/v1/catalogs/sunat-see/${encodeURIComponent(number)}?${query}`,
      { method: 'GET', signal: params.signal }, false,
    );
  }

  public async fetchSeeUbigeos(
    params: { readonly q: string; readonly page: number; readonly version?: string; readonly signal?: AbortSignal },
  ): Promise<SeePage<SeeUbigeo>> {
    const query = new URLSearchParams({ page: String(params.page), per_page: '2000' });
    if (params.q.trim()) query.set('q', params.q.trim());
    if (params.version && params.version !== 'latest') query.set('version', params.version);
    return this.request<SeePage<SeeUbigeo>>(
      `/api/v1/catalogs/sunat-see/ubigeos?${query}`,
      { method: 'GET', signal: params.signal }, false,
    );
  }

  public async fetchCompanySeeVisibility(signal?: AbortSignal): Promise<SeeCompanyVisibility> {
    const response = await this.request<{ data: SeeCompanyVisibility }>(
      '/api/v1/company/see-visibility', { method: 'GET', signal }, true,
    );
    return response.data;
  }

  public async saveCompanySeeVisibility(
    number: '03' | '04', visibleCodes: readonly string[], expectedRevision: number, sourceVersion: string,
  ): Promise<SeeCompanyVisibilityRevision> {
    const response = await this.request<{ data: SeeCompanyVisibilityRevision }>(
      `/api/v1/company/see-visibility/${number}`,
      { method: 'PUT', body: JSON.stringify({ visible_codes: visibleCodes, expected_revision: expectedRevision, source_version: sourceVersion }) },
      true,
    );
    return response.data;
  }

  /**
   * Load account catalog, required dimensions, correlative and FX in a single
   * authenticated request; journal history is deliberately loaded on demand.
   */
  public async fetchJournalEditorBootstrap(date: string): Promise<{
    accounts: readonly JournalEditorAccount[];
    cost_centers: readonly CostCenterItem[];
    company_areas: readonly CompanyAreaItem[];
    cash_flow_areas: readonly CashFlowAreaItem[];
    next_number: NextCorrelativeResponse;
    exchange_rates: CompanyExchangeRatesResponse;
    subdiaries: readonly { code: string; name: string }[];
  }> {
    const result = await this.request<{ data: {
      accounts: JournalEditorAccount[];
      cost_centers: CostCenterItem[];
      company_areas: CompanyAreaItem[];
      cash_flow_areas: CashFlowAreaItem[];
      next_number: NextCorrelativeResponse;
      exchange_rates: CompanyExchangeRatesResponse;
      subdiaries: { code: string; name: string }[];
    } }>(
      `/api/v1/accounting/journal-entries/editor-bootstrap?date=${encodeURIComponent(date)}`,
      { method: 'GET' }, true,
    );
    return result.data;
  }

  /** Parámetros de cuentas y subdiario exclusivos de cada registro por empresa. */
  public async fetchDocumentJournalSettings(module: DocumentJournalModule): Promise<DocumentJournalSettings> {
    const response = await this.request<{ data: DocumentJournalSettings }>(
      '/api/v1/accounting/document-journals/' + module + '/settings', { method: 'GET' }, true,
    );
    return response.data;
  }

  public async saveDocumentJournalSettings(module: DocumentJournalModule, payload: UpdateDocumentJournalSettings): Promise<DocumentJournalSettings> {
    const response = await this.request<{ data: DocumentJournalSettings }>(
      '/api/v1/accounting/document-journals/' + module + '/settings',
      { method: 'PUT', body: JSON.stringify(payload) }, true,
    );
    return response.data;
  }

  public async fetchDocumentJournalRecords(module: DocumentJournalModule, page = 1): Promise<DocumentJournalPage> {
    return this.request<DocumentJournalPage>(
      '/api/v1/accounting/document-journals/' + module + '/documents?page=' + page,
      { method: 'GET' }, true,
    );
  }

  public async postDocumentJournal(module: DocumentJournalModule, payload: DocumentJournalInput): Promise<DocumentJournalRecord> {
    const response = await this.request<{ data: DocumentJournalRecord }>(
      '/api/v1/accounting/document-journals/' + module + '/documents',
      { method: 'POST', body: JSON.stringify(payload) }, true,
    );
    return response.data;
  }

  public async fetchTaxRegister(module: DocumentJournalModule, period: string, page = 1): Promise<TaxRegisterPage> {
    const query = new URLSearchParams({ period, page: String(page) });
    return this.request<TaxRegisterPage>(
      '/api/v1/accounting/document-journals/' + module + '/tax-register?' + query,
      { method: 'GET' }, true,
    );
  }

  public async fetchTaxRegisterSummary(module: DocumentJournalModule, period: string): Promise<TaxRegisterSummary> {
    const result = await this.request<{ data: TaxRegisterSummary }>(
      '/api/v1/accounting/document-journals/' + module + '/tax-register/summary?period=' + encodeURIComponent(period),
      { method: 'GET' }, true,
    );
    return result.data;
  }

  public async findDocumentJournalEntities(module: DocumentJournalModule, search = ''): Promise<DocumentJournalEntityPage> {
    const query = buildDocumentJournalEntityQuery(module, search);
    return this.request<DocumentJournalEntityPage>('/api/v1/company/entities?' + query, { method: 'GET' }, true);
  }

  public async fetchCompanySubdiaries(activeOnly = false, signal?: AbortSignal): Promise<readonly CompanySubdiaryItem[]> {
    const response = await this.request<{ data: CompanySubdiaryItem[] }>(
      `/api/v1/company/subdiaries${activeOnly ? '?active_only=1' : ''}`, { method: 'GET', signal }, true,
    );
    return response.data;
  }

  public async createCompanySubdiary(payload: { code: string; name: string }): Promise<CompanySubdiaryItem> {
    const response = await this.request<{ data: CompanySubdiaryItem }>(
      '/api/v1/company/subdiaries', { method: 'POST', body: JSON.stringify(payload) }, true,
    );
    return response.data;
  }

  public async renameCompanySubdiary(id: number, name: string): Promise<CompanySubdiaryItem> {
    const response = await this.request<{ data: CompanySubdiaryItem }>(
      `/api/v1/company/subdiaries/${id}`, { method: 'PUT', body: JSON.stringify({ name }) }, true,
    );
    return response.data;
  }

  public async setCompanySubdiaryActive(id: number, isActive: boolean): Promise<CompanySubdiaryItem> {
    const response = await this.request<{ data: CompanySubdiaryItem }>(
      `/api/v1/company/subdiaries/${id}/status`,
      { method: 'PATCH', body: JSON.stringify({ is_active: isActive }) }, true,
    );
    return response.data;
  }

  /**
   * Catálogo plano de cuentas operativas para digitación en asientos contables.
   */
  public async fetchOperationalAccounts(signal?: AbortSignal): Promise<readonly OperationalAccount[]> {
    const rawPayload = await this.request<{ data: OperationalAccount[] }>(
      '/api/v1/accounting/accounts/operational',
      { method: 'GET', signal },
      true,
    );
    return rawPayload.data;
  }

  /**
   * Precalcula el siguiente correlativo contable para una fecha dada.
   */
  public async fetchNextJournalEntryNumber(date: string): Promise<NextCorrelativeResponse> {
    const rawPayload = await this.request<{ data: NextCorrelativeResponse }>(
      `/api/v1/accounting/journal-entries/next-number?date=${encodeURIComponent(date)}`,
      { method: 'GET' },
      true,
    );
    return rawPayload.data;
  }

  /**
   * Lista los asientos contables registrados en el libro diario.
   */
  public async fetchFinancialSnapshot(asOf: string): Promise<FinancialSnapshot> {
    const result = await this.request<{ data: FinancialSnapshot }>(
      `/api/v1/accounting/reports/financial-snapshot?as_of=${encodeURIComponent(asOf)}`,
      { method: 'GET' }, true,
    );
    return result.data;
  }

  public async fetchTrialBalance(from: string, to: string): Promise<TrialBalanceReport> {
    const query = new URLSearchParams({from,to});
    const response = await this.request<{data:TrialBalanceReport}>(
      `/api/v1/accounting/reports/trial-balance?${query}`, {method:'GET'}, true,
    );
    return response.data;
  }

  public async fetchEquityChanges(asOf: string): Promise<EquityChangesReport> {
    const response = await this.request<{data:EquityChangesReport}>(
      `/api/v1/accounting/reports/equity-changes?as_of=${encodeURIComponent(asOf)}`,
      {method:'GET'}, true,
    );
    return response.data;
  }

  public async fetchIndirectCashFlow(from: string, to: string): Promise<IndirectCashFlowReport> {
    const query = new URLSearchParams({from,to});
    const response = await this.request<{data:IndirectCashFlowReport}>(
      `/api/v1/accounting/reports/cash-flow/indirect?${query}`, {method:'GET'}, true,
    );
    return response.data;
  }

  public async fetchNiifNotes(year: number): Promise<NiifNotesResponse> {
    const response = await this.request<{data:NiifNotesResponse}>(
      `/api/v1/company/niif-notes?year=${year}`, {method:'GET'}, true,
    );
    return response.data;
  }

  public async saveNiifNote(year: number, code: string, narrative: string, expectedRevision: number): Promise<{
    note_code:string;year:number;revision:number;narrative:string;status:'DRAFT';
  }> {
    const response = await this.request<{data:{
      note_code:string;year:number;revision:number;narrative:string;status:'DRAFT';
    }}>(`/api/v1/company/niif-notes/${encodeURIComponent(code)}`, {
      method:'PUT',
      body:JSON.stringify({year,narrative,expected_revision:expectedRevision}),
    }, true);
    return response.data;
  }

  public async fetchGeneralLedger(accountId: number, from: string, to: string, page: number): Promise<GeneralLedgerPage> {
    const query = new URLSearchParams({ account_id: String(accountId), from, to, page: String(page) });
    const result = await this.request<{ data: GeneralLedgerPage }>(
      `/api/v1/accounting/reports/general-ledger?${query}`, { method: 'GET' }, true,
    );
    return result.data;
  }

  public async payrollRequest<T>(path: string, method = 'GET', body?: object): Promise<T> {
    return (await this.request<{ data: T }>(`/api/v1/payroll/${path}`, {
      method, body: body ? JSON.stringify(body) : undefined,
    })).data;
  }

  public async downloadPayroll(month: string, format: 'jor' | 'rem' | 'afp') {
    const response = await fetch(`${this.baseUrl}/api/v1/payroll/periods/${month}/exports/${format}`, {
      headers: this.buildHeaders(true, this.authContext.getAccessToken()),
    });
    if (!response.ok) {
      const detail = await response.json().catch(() => ({}));
      throw new ApiHttpError(response.status, detail.message ?? 'No se pudo generar el archivo de planillas.', detail.errors);
    }
    return { blob: await response.blob(), filename: /filename="?([^";]+)"?/.exec(response.headers.get('Content-Disposition') ?? '')?.[1] };
  }

  public async fetchDaot(year: string, page: number, scope: string): Promise<DaotReport> {
    return (await this.request<{ data: DaotReport }>(`/api/v1/accounting/daot/${year}?page=${page}&scope=${scope}`, { method: 'GET' })).data;
  }

  public reviewDaot(year: string, id: number, review: { included: boolean; reference: string; base_pen: string | null; expected_revision: number }) {
    return this.request<{ revision: number }>(`/api/v1/accounting/daot/${year}/documents/${id}`, { method: 'PUT', body: JSON.stringify(review) });
  }

  public async downloadDaot(year: string, report: 'resumen' | 'detalle'): Promise<Blob> {
    const response = await fetch(`${this.baseUrl}/api/v1/accounting/daot/${year}/${report}`, {
      headers: this.buildHeaders(true, this.authContext.getAccessToken()),
    });
    if (!response.ok) throw new ApiHttpError(response.status, 'No se pudo descargar el reporte del DAOT.');
    return response.blob();
  }

  public async downloadSunatPle(book: '050100' | '060100' | '080100' | '140100', month: string) {
    const response = await fetch(`${this.baseUrl}/api/v1/accounting/sunat-f6/ple/${book}/${month}`, {
      headers: this.buildHeaders(true, this.authContext.getAccessToken()),
    });
    if (!response.ok) {
      const detail = await response.json().catch(() => ({}));
      throw new ApiHttpError(response.status, detail.message ?? 'No se pudo generar el archivo PLE.', detail.errors);
    }
    return {
      blob: await response.blob(),
      filename: /filename="?([^";]+)"?/.exec(response.headers.get('Content-Disposition') ?? '')?.[1] ?? `PLE-${book}-${month}.txt`,
      rowCount: Number(response.headers.get('X-PLE-Row-Count') ?? '0'),
    };
  }

  public async reconcileSire(module: 'purchases' | 'sales', period: string, proposalText: string): Promise<any> {
    const result = await this.request<{ data: any }>('/api/v1/accounting/sunat-f6/sire-reconcile', {
      method: 'POST',
      body: JSON.stringify({ module, period, proposal_text: proposalText }),
    });
    return result.data;
  }

  public async fetchSfmb(month: string): Promise<any> {
    const result = await this.request<{ data: any }>(`/api/v1/accounting/sunat-f6/sfmb/${month}`, { method: 'GET' });
    return result.data;
  }

  public async saveSfmb(month: string, payload: Record<string, unknown>): Promise<any> {
    const result = await this.request<{ data: any }>(`/api/v1/accounting/sunat-f6/sfmb/${month}`, {
      method: 'PUT',
      body: JSON.stringify(payload),
    });
    return result.data;
  }

  public async fetchAccountingFramework(year: number, params?: { annual_revenue_uit?: string; has_public_accountability?: boolean; is_eligible_subsidiary?: boolean }): Promise<any> {
    const query = new URLSearchParams();
    if (params?.annual_revenue_uit) query.set('annual_revenue_uit', params.annual_revenue_uit);
    if (params?.has_public_accountability !== undefined) query.set('has_public_accountability', params.has_public_accountability ? '1' : '0');
    if (params?.is_eligible_subsidiary !== undefined) query.set('is_eligible_subsidiary', params.is_eligible_subsidiary ? '1' : '0');
    const qs = query.toString() ? `?${query.toString()}` : '';
    const result = await this.request<{ data: any }>(`/api/v1/company/accounting-frameworks/${year}${qs}`, { method: 'GET' });
    return result.data;
  }

  public async saveAccountingFramework(year: number, payload: Record<string, unknown>): Promise<any> {
    const result = await this.request<{ data: any }>(`/api/v1/company/accounting-frameworks/${year}`, {
      method: 'PUT',
      body: JSON.stringify(payload),
    });
    return result.data;
  }

  public async buildPdb(month: string, documents: PdbInput[], includeFiles: boolean): Promise<PdbReport> {
    return (await this.request<{ data: PdbReport }>(`/api/v1/accounting/pdb-exportadores/${month}`, {
      method: 'POST', body: JSON.stringify({ include_files: includeFiles, documents }),
    })).data;
  }

  public async fetchMonthlyAlerts() {
    return (await this.request<{ data: { needsConfirmation: boolean; count: number; target: string } }>(
      '/api/v1/accounting/monthly-work/alerts', { method: 'GET' },
    )).data;
  }

  public async fetchMonthlyWork(month: string): Promise<MonthlyWork> {
    return (await this.request<{ data: MonthlyWork }>(`/api/v1/accounting/monthly-work/${month}`, { method: 'GET' })).data;
  }

  public async confirmMonthlyWork(month: string, profile: MonthlyProfile, revision: number) {
    return (await this.request<{ data: MonthlyWork }>(`/api/v1/accounting/monthly-work/${month}/confirmation`, {
      method: 'PUT', body: JSON.stringify({ ...profile, expected_revision: revision }),
    })).data;
  }

  public async saveMonthlyTask(month: string, code: string, done: boolean, evidence: string, revision: number) {
    return (await this.request<{ data: MonthlyWork }>(`/api/v1/accounting/monthly-work/${month}/tasks/${code}`, {
      method: 'PUT', body: JSON.stringify({ done, evidence, expected_revision: revision }),
    })).data;
  }

  public fetchMonthlyPaper<T>(month: string, paper: 'depreciation' | 'payroll') {
    return this.request<MonthlyPaper<T>>(`/api/v1/accounting/monthly-work/${month}/${paper}`, { method: 'GET' });
  }

  public generateMonthlyDepreciation<T>(month: string, revision: number) {
    return this.request<MonthlyPaper<T>>(`/api/v1/accounting/monthly-work/${month}/depreciation`, {
      method: 'POST', body: JSON.stringify({ expected_revision: revision }),
    });
  }

  public saveMonthlyPayroll<T>(month: string, revision: number, rows: PayrollRow[], source: string) {
    return this.request<MonthlyPaper<T>>(`/api/v1/accounting/monthly-work/${month}/payroll`, {
      method: 'PUT', body: JSON.stringify({ expected_revision: revision, rows, source }),
    });
  }

  public async fetchSunatCalendar(year: string): Promise<SunatCalendarReport> {
    return (await this.request<{ data: SunatCalendarReport }>(
      `/api/v1/company/sunat-calendar/${year}`, { method: 'GET' },
    )).data;
  }

  public async saveSunatCalendar(year: string, profile: SunatCalendarProfile, expectedRevision: number): Promise<SunatCalendarReport> {
    return (await this.request<{ data: SunatCalendarReport }>(
      `/api/v1/company/sunat-calendar/${year}`, { method: 'PUT', body: JSON.stringify({ profile, expected_revision: expectedRevision }) },
    )).data;
  }

  public async listFinancialAuxiliaries(kind: 'loan' | 'asset', page: number) {
    return (await this.request<{ data: {
      data: { reference: string; label: string; revision: number }[]; next_page_url: string | null;
    } }>(`/api/v1/accounting/financial-auxiliaries/${kind}/records?page=${page}`, { method: 'GET' })).data;
  }

  public async fetchFinancialAuxiliary<T>(kind: 'loan' | 'asset', reference: string, revision?: number) {
    const query = new URLSearchParams({ reference });
    if (revision !== undefined) query.set('revision', String(revision));
    return (await this.request<{ data: {
      reference: string; label: string; source_reference: string; revision: number; inputs: Record<string, unknown>; result: T;
    } }>(`/api/v1/accounting/financial-auxiliaries/${kind}/records?${query}`, { method: 'GET' })).data;
  }

  public async saveFinancialAuxiliary<T>(kind: 'loan' | 'asset', body: string) {
    return this.request<{ data: T; revision: number }>(
      `/api/v1/accounting/financial-auxiliaries/${kind}/records`, { method: 'POST', body },
    );
  }

  public async calculateFinancialAuxiliary<T>(kind: 'loan' | 'asset', body: string): Promise<T> {
    const result = await this.request<{ data: T }>(
      `/api/v1/accounting/financial-auxiliaries/${kind}`, { method: 'POST', body },
    );
    return result.data;
  }

  public async fetchAnnualTaxClose(year: number, revision?: number): Promise<TaxClose> {
    const query = revision === undefined ? '' : `?revision=${revision}`;
    const result = await this.request<{ data: TaxClose }>(
      `/api/v1/accounting/annual-tax-close/${year}${query}`, { method: 'GET' },
    );
    return result.data;
  }

  public async fetchAnnualTaxTrialBalance(year: number, opening?: TaxOpeningSource): Promise<TaxCloseTrialBalance> {
    const query = opening === undefined ? '' : `?opening=${opening}`;
    const result = await this.request<{ data: TaxCloseTrialBalance }>(
      `/api/v1/accounting/annual-tax-close/${year}/trial-balance${query}`, { method: 'GET' },
    );
    return result.data;
  }

  public async downloadAnnualTaxTrialBalanceTxt(year: number, opening?: TaxOpeningSource) {
    const query = opening === undefined ? '' : `?opening=${opening}`;
    const response = await fetch(`${this.baseUrl}/api/v1/accounting/annual-tax-close/${year}/trial-balance/txt${query}`, {
      headers: this.buildHeaders(true, this.authContext.getAccessToken()),
    });
    if (!response.ok) {
      const detail = await response.json().catch(() => ({}));
      throw new ApiHttpError(response.status, detail.message ?? 'No se pudo generar el archivo TXT del FV 710.', detail.errors);
    }
    return {
      blob: await response.blob(),
      filename: /filename="?([^";]+)"?/.exec(response.headers.get('Content-Disposition') ?? '')?.[1],
    };
  }

  public async fetchAnnualTaxAuxiliaryAdjustments(year: number): Promise<{
    adjustments: TaxCloseInputs['adjustments'];
    deferred: TaxCloseInputs['deferred'];
    sources: number;
  }> {
    const result = await this.request<{
      data: { adjustments: TaxCloseInputs['adjustments']; deferred: TaxCloseInputs['deferred']; sources: number };
    }>(`/api/v1/accounting/annual-tax-close/${year}/auxiliary-adjustments`, { method: 'GET' });
    return result.data;
  }

  public async fetchBankReconciliationAccounts(): Promise<{ id: number; code: string; name: string; currency_mode: string }[]> {
    const result = await this.request<{ data: { id: number; code: string; name: string; currency_mode: string }[] }>(
      '/api/v1/accounting/bank-reconciliation/accounts', { method: 'GET' },
    );
    return result.data;
  }

  public async fetchBankReconciliation(accountId: number, month: string): Promise<any> {
    const result = await this.request<{ data: any }>(
      `/api/v1/accounting/bank-reconciliation/${accountId}/${month}`, { method: 'GET' },
    );
    return result.data;
  }

  public async saveBankReconciliation(accountId: number, month: string, payload: Record<string, unknown>): Promise<any> {
    const result = await this.request<{ data: any }>(
      `/api/v1/accounting/bank-reconciliation/${accountId}/${month}`, { method: 'PUT', body: JSON.stringify(payload) },
    );
    return result.data;
  }

  public async fetchOpenItems(kind: 'receivables' | 'payables', asOf: string, onlyOpen: boolean): Promise<any> {
    const qs = `?as_of=${encodeURIComponent(asOf)}&only_open=${onlyOpen ? '1' : '0'}`;
    const result = await this.request<{ data: any }>(`/api/v1/accounting/open-items/${kind}${qs}`, { method: 'GET' });
    return result.data;
  }

  public async fetchNiif18Income(asOf: string, mainActivity: 'STANDARD' | 'INVESTING' | 'FINANCING'): Promise<any> {
    const qs = `?as_of=${encodeURIComponent(asOf)}&main_activity=${mainActivity}`;
    const result = await this.request<{ data: any }>(`/api/v1/accounting/reports/niif18-income${qs}`, { method: 'GET' });
    return result.data;
  }

  public async downloadOpenItemsCsv(kind: 'receivables' | 'payables', asOf: string, onlyOpen: boolean) {
    const qs = `?as_of=${encodeURIComponent(asOf)}&only_open=${onlyOpen ? '1' : '0'}`;
    const response = await fetch(`${this.baseUrl}/api/v1/accounting/open-items/${kind}/csv${qs}`, {
      headers: this.buildHeaders(true, this.authContext.getAccessToken()),
    });
    if (!response.ok) throw new ApiHttpError(response.status, 'No se pudo descargar el reporte CxC/CxP.');
    return {
      blob: await response.blob(),
      filename: /filename="?([^";]+)"?/.exec(response.headers.get('Content-Disposition') ?? '')?.[1],
    };
  }

  public async saveAnnualTaxClose(year: number, inputs: TaxCloseInputs, expectedRevision: number): Promise<TaxCloseRevision> {
    const result = await this.request<{ data: TaxCloseRevision }>(
      `/api/v1/accounting/annual-tax-close/${year}`,
      { method: 'PUT', body: JSON.stringify({ inputs, expected_revision: expectedRevision }) },
    );
    return result.data;
  }

  public async transitionAnnualTaxClose(
    year: number, action: TaxCloseAction, expectedRevision: number, reason?: string,
  ): Promise<TaxCloseRevision> {
    const result = await this.request<{ data: TaxCloseRevision }>(
      `/api/v1/accounting/annual-tax-close/${year}/${action}`,
      { method: 'POST', body: JSON.stringify({ expected_revision: expectedRevision, reason }) },
    );
    return result.data;
  }

  public async fetchFinancialReportLayout(statement: FinancialReportCode): Promise<FinancialReportLayoutResponse> {
    return this.request<FinancialReportLayoutResponse>(
      `/api/v1/company/financial-layout/${encodeURIComponent(statement)}`,
      { method: 'GET' }, true,
    );
  }

  public async saveFinancialReportLayout(
    statement: FinancialReportCode, settings: FinancialReportLayoutSettings, expectedRevision: number,
  ): Promise<FinancialReportLayoutResponse['data']> {
    const response = await this.request<{data: FinancialReportLayoutResponse['data']}>(
      `/api/v1/company/financial-layout/${encodeURIComponent(statement)}`,
      { method: 'PUT', body: JSON.stringify({settings, expected_revision: expectedRevision}) }, true,
    );
    return response.data;
  }

  public async fetchCashFlowPresentation(): Promise<CashFlowPresentationResponse> {
    return this.request<CashFlowPresentationResponse>(
      '/api/v1/company/cash-flow-presentation', { method: 'GET' }, true,
    );
  }

  public async saveCashFlowPresentation(
    settings: CashFlowPresentationSettings, expectedRevision: number,
  ): Promise<CashFlowPresentationRevision> {
    const response = await this.request<{ data: CashFlowPresentationRevision }>(
      '/api/v1/company/cash-flow-presentation', {
        method: 'PUT',
        body: JSON.stringify({ settings, expected_revision: expectedRevision }),
      }, true,
    );
    return response.data;
  }

  public async fetchAnnualCashFlowReport(year: number, throughMonth = 12): Promise<AnnualCashFlowReport> {
    const params = new URLSearchParams({ year: String(year), through_month: String(throughMonth) });
    const result = await this.request<{ data: AnnualCashFlowReport }>(
      `/api/v1/accounting/reports/cash-flow/annual?${params}`,
      { method: 'GET' }, true,
    );
    return result.data;
  }

  public async fetchCashFlowReport(params: CashFlowQuery): Promise<CashFlowReport> {
    const query = new URLSearchParams({ from: params.from, to: params.to });
    if (params.section) query.set('section', params.section);
    if (params.area_id !== undefined) query.set('area_id', String(params.area_id));
    if (params.page !== undefined) query.set('page', String(params.page));
    const result = await this.request<{ data: CashFlowReport }>(
      `/api/v1/accounting/reports/cash-flow?${query}`, { method: 'GET' }, true,
    );
    return result.data;
  }

  public async fetchJournalEntries(params?: {
    readonly year?: number;
    readonly month?: number;
    readonly limit?: number;
  }): Promise<readonly JournalEntryResponse[]> {
    const searchParams = new URLSearchParams();
    if (params?.year) searchParams.set('year', String(params.year));
    if (params?.month) searchParams.set('month', String(params.month));
    if (params?.limit) searchParams.set('limit', String(params.limit));

    const query = searchParams.toString();
    const rawPayload = await this.request<{ data: JournalEntryResponse[] }>(
      `/api/v1/accounting/journal-entries${query ? `?${query}` : ''}`,
      { method: 'GET' },
      true,
    );
    return rawPayload.data;
  }

  /**
   * Registra y asienta un asiento contable validando partida doble bimoneda.
   */
  public async createJournalEntry(
    payload: CreateJournalEntryPayload,
    idempotencyKey: string = crypto.randomUUID(),
  ): Promise<JournalEntryResponse> {
    const rawPayload = await this.request<{ data: JournalEntryResponse }>(
      '/api/v1/accounting/journal-entries',
      {
        method: 'POST',
        headers: { 'Idempotency-Key': idempotencyKey },
        body: JSON.stringify(payload),
      },
      true,
    );
    return rawPayload.data;
  }

  /**
   * Lectura de períodos existentes en empresa activa.
   */
  public async fetchFiscalPeriods(year: number): Promise<readonly FiscalPeriodSummary[]> {
    const response = await this.request<{ data: FiscalPeriodSummary[] }>(
      `/api/v1/accounting/fiscal-periods?year=${encodeURIComponent(String(year))}`,
      { method: 'GET' },
      true,
    );
    return response.data;
  }

  /** Creates exactly one OPEN month within the selected company. */
  public async openFiscalPeriod(
    year: number,
    month: number,
    reason: string,
  ): Promise<FiscalPeriodTransitionResult> {
    return await this.request<FiscalPeriodTransitionResult>(
      '/api/v1/accounting/fiscal-periods',
      {
        method: 'POST',
        body: JSON.stringify({ year, month, reason }),
      },
      true,
    );
  }

  public async changeFiscalPeriodStatus(
    periodId: number,
    action: FiscalPeriodAction,
    reason: string,
  ): Promise<FiscalPeriodTransitionResult> {
    return await this.request<FiscalPeriodTransitionResult>(
      `/api/v1/accounting/fiscal-periods/${encodeURIComponent(String(periodId))}/${action}`,
      {
        method: 'POST',
        body: JSON.stringify({ reason }),
      },
      true,
    );
  }

  /**
   * Alta de empresas (no requiere un tenant NUEVO; sí exige Sanctum).
   * El servidor comprobará rol y migraciones pendientes antes de admitir la creación.
   */
  /** RUC Annex 2, independent of SUNAT PLE table 02. */
  public async fetchSunatContributorTypes(): Promise<readonly SunatContributorType[]> {
    const response = await this.request<{data: SunatContributorType[]}>(
      '/api/v1/catalogs/sunat-ruc/contributor-types', {method:'GET'}, false,
    );
    return response.data;
  }

  /** INEI/SUNAT CIIU Revision 4 snapshot, full official descriptions. */
  public async fetchSunatCiiuRev4(): Promise<readonly SunatCiiuClass[]> {
    const response = await this.request<{data: SunatCiiuClass[]}>(
      '/api/v1/catalogs/sunat-ruc/ciiu', {method:'GET'}, false,
    );
    return response.data;
  }

  /** RUC Annex 10 tax codes, not PLE electronic-document table 10. */
  public async fetchSunatRucTaxCodes(): Promise<readonly SunatTaxCode[]> {
    const response = await this.request<{data: SunatTaxCode[]}>(
      '/api/v1/catalogs/sunat-ruc/tax-codes', {method:'GET'}, false,
    );
    return response.data;
  }

  public async fetchCompanyOnboardingCapability(): Promise<{ can_create: boolean; reason: string | null }> {
    const response = await this.request<{
      data: { can_create: boolean; reason: string | null };
    }>('/api/v1/tenant/company-onboarding/capabilities', { method: 'GET' }, false);
    return response.data;
  }

  public async fetchPcgeTemplateSummaries(): Promise<readonly PcgeTemplateSummary[]> {
    const response = await this.request<{ data: PcgeTemplateSummary[] }>(
      '/api/v1/catalogs/chart-of-accounts-templates',
      { method: 'GET' }, false,
    );
    return response.data;
  }

  public async createCompanyFromWizard(
    payload: CreateCompanyOnboardingPayload,
  ): Promise<CompanyOnboardingResult> {
    const response = await this.request<{ data: CompanyOnboardingResult }>(
      '/api/v1/tenant/companies', {
        method: 'POST', body: JSON.stringify(payload),
      }, false,
    );
    return response.data;
  }

  /** Master entities: always scoped by Bearer and active company, never by a client-supplied tenant. */
  public async fetchEntities(params: {
    readonly search?: string;
    readonly role?: 'all' | 'is_client' | 'is_supplier' | 'is_employee' | 'is_shareholder' | 'is_financial_institution' | 'is_tax_authority';
    readonly page?: number;
    readonly signal?: AbortSignal;
  } = {}): Promise<EntityMasterPage> {
    const query = new URLSearchParams();
    if (params.search?.trim()) query.set('search', params.search.trim());
    if (params.role && params.role !== 'all') query.set(params.role, '1');
    query.set('per_page', '20');
    if (params.page && params.page > 1) query.set('page', String(params.page));
    return await this.request<EntityMasterPage>(
      '/api/v1/company/entities?' + query.toString(), { method: 'GET', signal: params.signal }, true,
    );
  }

  public async createEntity(payload: EntityMasterInput): Promise<EntityMaster> {
    const response = await this.request<{ data: EntityMaster }>(
      '/api/v1/company/entities', { method: 'POST', body: JSON.stringify(payload) }, true,
    );
    return response.data;
  }

  public async updateEntity(id: number, payload: EntityMasterInput): Promise<EntityMaster> {
    const response = await this.request<{ data: EntityMaster }>(
      '/api/v1/company/entities/' + encodeURIComponent(String(id)),
      { method: 'PUT', body: JSON.stringify(payload) }, true,
    );
    return response.data;
  }

  public async deactivateEntity(id: number): Promise<EntityMaster> {
    const response = await this.request<{ data: EntityMaster }>(
      '/api/v1/company/entities/' + encodeURIComponent(String(id)) + '/deactivate',
      { method: 'PATCH' }, true,
    );
    return response.data;
  }

  /** Read-only fiscal timeline for the active tenant. */
  public async fetchCompanyFiscalProfiles(year: number): Promise<readonly CompanyFiscalProfile[]> {
    const response = await this.request<{ data: CompanyFiscalProfile[] }>(
      '/api/v1/company/fiscal-profiles?year=' + encodeURIComponent(String(year)),
      { method: 'GET' }, true,
    );
    return response.data;
  }

  /** Append a new fiscal revision; the API owns tenant, sequence and author. */
  public async createCompanyFiscalProfile(
    payload: CreateCompanyFiscalProfilePayload,
  ): Promise<CompanyFiscalProfile> {
    const response = await this.request<{ data: CompanyFiscalProfile }>(
      '/api/v1/company/fiscal-profiles',
      { method: 'POST', body: JSON.stringify(payload) }, true,
    );
    return response.data;
  }

  /**
   * Obtiene la configuración general, perfil y régimen de divisas de la empresa activa.
   */
  public async fetchCompanySettings(): Promise<CompanySettingsData> {
    const rawPayload = await this.request<{ data: CompanySettingsData }>(
      '/api/v1/company/settings',
      { method: 'GET' },
      true,
    );
    return rawPayload.data;
  }

  /**
   * Actualiza el perfil de la empresa, su régimen de divisas (base y secundarias) y parámetros tributarios.
   */
  public async updateCompanySettings(
    payload: UpdateCompanySettingsPayload,
  ): Promise<{ message: string; data: CompanySettingsData }> {
    return await this.request<{ message: string; data: CompanySettingsData }>(
      '/api/v1/company/settings',
      {
        method: 'PUT',
        body: JSON.stringify(payload),
      },
      true,
    );
  }

  /**
   * Obtiene los tipos de cambio de las monedas secundarias configuradas para una fecha contable.
   */
  /** Importación explícita, segura e idempotente desde tipoCambio.txt de SUNAT. */
  public async importSunatExchangeRate(date: string): Promise<{
    status: 'imported' | 'existing' | 'date_mismatch' | 'unavailable' | 'unsupported';
    date: string;
    currency: 'USD';
    buy_rate?: string;
    sell_rate?: string;
    published_date?: string;
  }> {
    const response = await this.request<{ message: string; data: {
      status: 'imported' | 'existing' | 'date_mismatch' | 'unavailable' | 'unsupported';
      date: string;
      currency: 'USD';
      buy_rate?: string;
      sell_rate?: string;
      published_date?: string;
    } }>(
      '/api/v1/company/exchange-rates/import-sunat',
      { method: 'POST', body: JSON.stringify({ rate_date: date }) },
      true,
    );
    return response.data;
  }

  public async fetchCompanyExchangeRates(date: string, signal?: AbortSignal): Promise<CompanyExchangeRatesResponse> {
    const rawPayload = await this.request<{ data: CompanyExchangeRatesResponse }>(
      `/api/v1/company/exchange-rates?date=${encodeURIComponent(date)}`,
      { method: 'GET', signal },
      true,
    );
    return rawPayload.data;
  }

  /**
   * Registra o actualiza tipos de cambio diarios para la empresa activa.
   */
  public async saveCompanyExchangeRates(
    payload: SaveCompanyExchangeRatesPayload,
  ): Promise<{ message: string; data: unknown }> {
    return await this.request<{ message: string; data: unknown }>(
      '/api/v1/company/exchange-rates',
      {
        method: 'POST',
        body: JSON.stringify(payload),
      },
      true,
    );
  }
}
