<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Accounting\CreateAccountingAccountController;
use App\Http\Controllers\Api\V1\Accounting\AnnualTaxCloseController;
use App\Http\Controllers\Api\V1\Accounting\CalculateFinancialAuxiliariesController;
use App\Http\Controllers\Api\V1\Accounting\ChangeFiscalPeriodStatusController;
use App\Http\Controllers\Api\V1\Accounting\ListFiscalPeriodsController;
use App\Http\Controllers\Api\V1\Accounting\OpenFiscalPeriodController;
use App\Http\Controllers\Api\V1\Accounting\CreateJournalEntryController;
use App\Http\Controllers\Api\V1\Accounting\DocumentJournalSettingsController;
use App\Http\Controllers\Api\V1\Accounting\DocumentJournalController;
use App\Http\Controllers\Api\V1\Accounting\TaxRegisterController;
use App\Http\Controllers\Api\V1\Accounting\DeactivateAccountingAccountController;
use App\Http\Controllers\Api\V1\Accounting\GetFinancialSnapshotController;
use App\Http\Controllers\Api\V1\Accounting\GetCashFlowStatementController;
use App\Http\Controllers\Api\V1\Accounting\GetAnnualCashFlowStatementController;
use App\Http\Controllers\Api\V1\Accounting\GetGeneralLedgerController;
use App\Http\Controllers\Api\V1\Accounting\GetTrialBalanceController;
use App\Http\Controllers\Api\V1\Accounting\GetEquityChangesController;
use App\Http\Controllers\Api\V1\Accounting\GetIndirectCashFlowController;
use App\Http\Controllers\Api\V1\Accounting\GetNextJournalEntryNumberController;
use App\Http\Controllers\Api\V1\Accounting\GetJournalEditorBootstrapController;
use App\Http\Controllers\Api\V1\Accounting\ListAccountingAccountTreeController;
use App\Http\Controllers\Api\V1\Accounting\ListJournalEntriesController;
use App\Http\Controllers\Api\V1\Accounting\ReverseJournalEntryController;
use App\Http\Controllers\Api\V1\Accounting\ListOperationalAccountsController;
use App\Http\Controllers\Api\V1\Accounting\UpdateAccountingAccountController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Catalogs\ListAccountingStandardsController;
use App\Http\Controllers\Api\V1\Catalogs\ListChartOfAccountsTemplatesController;
use App\Http\Controllers\Api\V1\Catalogs\ListCurrenciesController;
use App\Http\Controllers\Api\V1\Catalogs\ListFinancialStatementRubricsController;
use App\Http\Controllers\Api\V1\Catalogs\ListSunatCatalogController;
use App\Http\Controllers\Api\V1\Catalogs\ListSeeCatalogController;
use App\Http\Controllers\Api\V1\Catalogs\ListSeeCatalogsController;
use App\Http\Controllers\Api\V1\Catalogs\ListSeeUbigeosController;
use App\Http\Controllers\Api\V1\Catalogs\ListSunatRucReferenceController;
use App\Http\Controllers\Api\V1\Catalogs\ListTaxCalendarDeadlinesController;
use App\Http\Controllers\Api\V1\Company\GetCompanyExchangeRatesController;
use App\Http\Controllers\Api\V1\Company\GetCompanySettingsController;
use App\Http\Controllers\Api\V1\Company\CompanySeeVisibilityController;
use App\Http\Controllers\Api\V1\Company\InitializeCompanyChartOfAccountsController;
use App\Http\Controllers\Api\V1\Company\ListCashFlowAreasController;
use App\Http\Controllers\Api\V1\Company\CompanyCashFlowPresentationController;
use App\Http\Controllers\Api\V1\Company\CompanyFinancialReportLayoutController;
use App\Http\Controllers\Api\V1\Company\CompanyNiifNotesController;
use App\Http\Controllers\Api\V1\Company\CompanySunatCalendarController;
use App\Http\Controllers\Api\V1\Company\ListCompanyAreasController;
use App\Http\Controllers\Api\V1\Company\ListCostCentersController;
use App\Http\Controllers\Api\V1\Company\CostCenterMasterController;
use App\Http\Controllers\Api\V1\Company\CompanySubdiaryMasterController;
use App\Http\Controllers\Api\V1\Company\ListEntitiesController;
use App\Http\Controllers\Api\V1\Company\EntityMasterController;
use App\Http\Controllers\Api\V1\Company\CompanyFiscalProfileController;
use App\Http\Controllers\Api\V1\Company\SaveCompanyExchangeRatesController;
use App\Http\Controllers\Api\V1\Company\ImportSunatExchangeRateController;
use App\Http\Controllers\Api\V1\Company\UpdateCompanySettingsController;
use App\Http\Controllers\Api\V1\Tenant\CompanyOnboardingCapabilityController;
use App\Http\Controllers\Api\V1\Tenant\CreateCompanyFromWizardController;
use App\Http\Controllers\Api\V1\Tenant\SwitchActiveCompanyController;
use App\Http\Middleware\JournalAuthenticatedTiming;
use App\Http\Middleware\JournalAuthenticationStartTiming;
use App\Http\Middleware\SetTenantContext;
use App\Http\Middleware\RequireCompanyRole;
use App\Http\Middleware\RequirePayrollSchema;
use App\Http\Middleware\RequireMonthlyAccountingConfirmation;
use App\Http\Controllers\Api\V1\Accounting\MonthlyAccountingWorkController;
use App\Http\Controllers\Api\V1\Accounting\DaotReportController;
use App\Http\Controllers\Api\V1\Accounting\PdbExportController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    // Autenticación pública stateless (Sanctum) protegida contra fuerza bruta (ISO/IEC 27001 Control 8.5)
    Route::post('/auth/login', LoginController::class)
        ->middleware('throttle:10,1')
        ->name('login');

    Route::middleware([JournalAuthenticationStartTiming::class, 'auth:sanctum'])->group(function (): void {
        Route::post('/auth/logout', LogoutController::class)
            ->name('api.v1.auth.logout');

        // Empresas y cambio de empresa predeterminada del usuario autenticado
        Route::get('/tenant/companies', \App\Http\Controllers\Api\V1\Tenant\ListUserCompaniesController::class)
            ->name('api.v1.tenant.companies');
        Route::get('/tenant/company-onboarding/capabilities', CompanyOnboardingCapabilityController::class)
            ->name('api.v1.tenant.company-onboarding.capabilities');
        Route::post('/tenant/companies', CreateCompanyFromWizardController::class)
            ->middleware('throttle:5,1')
            ->name('api.v1.tenant.companies.store');
        Route::post('/tenant/switch-company', SwitchActiveCompanyController::class)
            ->middleware(JournalAuthenticatedTiming::class)
            ->name('api.v1.tenant.switch-company');

        // Catálogos Globales y Normativos Oficiales
        Route::prefix('catalogs')->group(function (): void {
            Route::get('/currencies', ListCurrenciesController::class)
                ->name('api.v1.catalogs.currencies');

            Route::get('/sunat/{tableNumber}', ListSunatCatalogController::class)
                ->name('api.v1.catalogs.sunat');

            Route::get('/sunat-see', ListSeeCatalogsController::class)
                ->name('api.v1.catalogs.sunat-see.index');

            Route::get('/sunat-see/ubigeos', ListSeeUbigeosController::class)
                ->name('api.v1.catalogs.sunat-see.ubigeos');
            Route::get('/sunat-see/{number}', ListSeeCatalogController::class)
                ->where('number', '[0-9]{2}')
                ->name('api.v1.catalogs.sunat-see');

            // Anexos SUNAT del RUC e INEI CIIU Rev.4: no son códigos PLE.
            Route::get('/sunat-ruc/{dataset}', ListSunatRucReferenceController::class)
                ->whereIn('dataset',['contributor-types','ciiu','tax-codes'])
                ->name('api.v1.catalogs.sunat-ruc');

            Route::get('/accounting-standards', ListAccountingStandardsController::class)
                ->name('api.v1.catalogs.accounting-standards');

            Route::get('/financial-statement-rubrics', ListFinancialStatementRubricsController::class)
                ->name('api.v1.catalogs.financial-statement-rubrics');

            Route::get('/tax-calendar-deadlines/{year?}', ListTaxCalendarDeadlinesController::class)
                ->whereNumber('year')
                ->name('api.v1.catalogs.tax-calendar-deadlines');

            Route::get('/chart-of-accounts-templates', ListChartOfAccountsTemplatesController::class)
                ->name('api.v1.catalogs.chart-of-accounts-templates');
        });

        // Rutas protegidas por contexto Multi-Tenant (SetTenantContext + PostgreSQL RLS)
        Route::middleware([JournalAuthenticatedTiming::class, SetTenantContext::class])->group(function (): void {
            // Plan de Cuentas Contables (PCGE 2026)
            Route::prefix('accounting/accounts')->group(function (): void {
                Route::get('/tree', ListAccountingAccountTreeController::class)
                    ->name('api.v1.accounting.accounts.tree');

                Route::get('/operational', ListOperationalAccountsController::class)
                    ->name('api.v1.accounting.accounts.operational');

                Route::post('/', CreateAccountingAccountController::class)
                    ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT')
                    ->name('api.v1.accounting.accounts.store');

                Route::put('/{accountId}', UpdateAccountingAccountController::class)
                    ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT')
                    ->whereNumber('accountId')
                    ->name('api.v1.accounting.accounts.update');

                Route::patch('/{accountId}/deactivate', DeactivateAccountingAccountController::class)
                    ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT')
                    ->whereNumber('accountId')
                    ->name('api.v1.accounting.accounts.deactivate');
            });

            // Estado real de períodos (sin generar meses ficticios).
            Route::get('/accounting/fiscal-periods', ListFiscalPeriodsController::class)
                ->name('api.v1.accounting.fiscal-periods.index');

            // Explicit opening is never performed by GET or a bulk seeder.
            Route::post('/accounting/fiscal-periods', OpenFiscalPeriodController::class)
                ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT')
                ->name('api.v1.accounting.fiscal-periods.open');

            // Cierre / bloqueo / reapertura de períodos contables F2.3.
            // Solo ADMIN o CHIEF_ACCOUNTANT de la empresa activa. RLS applies.
            Route::post('/accounting/fiscal-periods/{periodId}/{action}', ChangeFiscalPeriodStatusController::class)
                ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT')
                ->whereNumber('periodId')
                ->whereIn('action',['close','lock','reopen'])
                ->name('api.v1.accounting.fiscal-periods.transition');

            Route::post('/accounting/financial-auxiliaries/loan', [CalculateFinancialAuxiliariesController::class, 'loan'])
                ->name('api.v1.accounting.financial-auxiliaries.loan');
            Route::post('/accounting/financial-auxiliaries/asset', [CalculateFinancialAuxiliariesController::class, 'asset'])
                ->name('api.v1.accounting.financial-auxiliaries.asset');

            Route::get('/accounting/financial-auxiliaries/{kind}/records', [CalculateFinancialAuxiliariesController::class, 'records'])
                ->whereIn('kind', ['loan', 'asset'])->name('api.v1.accounting.financial-auxiliaries.records');
            Route::post('/accounting/financial-auxiliaries/loan/records', [CalculateFinancialAuxiliariesController::class, 'loan'])
                ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT,ACCOUNTANT')
                ->name('api.v1.accounting.financial-auxiliaries.loan.save');
            Route::post('/accounting/financial-auxiliaries/asset/records', [CalculateFinancialAuxiliariesController::class, 'asset'])
                ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT,ACCOUNTANT')
                ->name('api.v1.accounting.financial-auxiliaries.asset.save');

            Route::post('/accounting/pdb-exportadores/{month}', PdbExportController::class)
                ->where('month', '20[0-9]{2}-(0[1-9]|1[0-2])')
                ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT,ACCOUNTANT,AUDITOR');

            Route::get('/accounting/sunat-f6/ple/{book}/{month}', [\App\Http\Controllers\Api\V1\Accounting\SunatPleController::class, 'exportPle'])
                ->whereIn('book', ['050100', '060100', '080100', '140100'])
                ->where('month', '20[0-9]{2}-(0[1-9]|1[0-2])')
                ->name('api.v1.accounting.sunat-f6.ple');
            Route::post('/accounting/sunat-f6/sire-reconcile', [\App\Http\Controllers\Api\V1\Accounting\SunatPleController::class, 'reconcileSire'])
                ->name('api.v1.accounting.sunat-f6.sire-reconcile');
            Route::get('/accounting/sunat-f6/sfmb/{month}', [\App\Http\Controllers\Api\V1\Accounting\SfmbDeterminationController::class, 'show'])
                ->where('month', '20[0-9]{2}-(0[1-9]|1[0-2])')
                ->name('api.v1.accounting.sunat-f6.sfmb.show');
            Route::put('/accounting/sunat-f6/sfmb/{month}', [\App\Http\Controllers\Api\V1\Accounting\SfmbDeterminationController::class, 'save'])
                ->where('month', '20[0-9]{2}-(0[1-9]|1[0-2])')
                ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT,ACCOUNTANT')
                ->name('api.v1.accounting.sunat-f6.sfmb.save');

            Route::prefix('/accounting/daot/{year}')->where(['year' => '[0-9]{4}'])->group(function (): void {
                Route::get('/', [DaotReportController::class, 'show']);
                Route::put('/documents/{document}', [DaotReportController::class, 'review'])->whereNumber('document')
                    ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT,ACCOUNTANT');
                Route::get('/{format}', [DaotReportController::class, 'csv'])->whereIn('format', ['resumen', 'detalle']);
            });

            Route::prefix('payroll')
                ->where(['worker' => '[A-Z0-9][A-Z0-9-]{0,19}'])
                ->middleware([
                    RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT',
                    RequirePayrollSchema::class,
                ])
                ->controller(\App\Http\Controllers\Api\V1\Payroll\PayrollController::class)
                ->group(function (): void {
                    Route::get('/parameters', 'parameterHistory');
                    Route::put('/parameters/{kind}/{period}', 'parameter')->whereIn('kind', ['rmv', 'uit', 'afp']);
                    Route::put('/workers/{worker}', 'worker');
                    Route::post('/workers/{worker}/vacations', 'vacation');
                    Route::prefix('periods/{month}')->where(['month' => '20[0-9]{2}-(0[1-9]|1[0-2])'])->group(function (): void {
                        Route::get('/', 'show');
                        Route::put('/attendance/{worker}', 'attendance');
                        Route::put('/attendance/{worker}/days/{date}', 'day')->where('date', '[0-9]{4}-[0-9]{2}-[0-9]{2}');
                        Route::put('/inputs/{worker}', 'payrollInput');
                        Route::put('/calculation', 'run');
                        Route::post('/approval', 'approve');
                        Route::get('/benefits/{benefit}/batch', 'benefitBatchPreview')->whereIn('benefit', ['CTS', 'GRATIFICATION']);
                        Route::post('/benefits/{benefit}/batch', 'saveBenefitBatch')->whereIn('benefit', ['CTS', 'GRATIFICATION']);
                        Route::post('/posting', 'linkPosting');
                        Route::post('/rectification', 'rectify');
                        Route::put('/benefits/{worker}/{benefit}', 'benefit')->whereIn('benefit', ['CTS', 'GRATIFICATION']);
                        Route::put('/settlements/{worker}', 'settlement');
                        Route::get('/exports/{format}', 'download')->whereIn('format', ['jor', 'rem', 'afp']);
                    });
                });

            Route::get('/accounting/monthly-work/alerts', [MonthlyAccountingWorkController::class, 'alerts']);
            Route::prefix('/accounting/monthly-work/{month}')->where(['month' => '20[0-9]{2}-[0-9]{2}'])->group(function (): void {
                Route::get('/', [MonthlyAccountingWorkController::class, 'show']);
                Route::put('/confirmation', [MonthlyAccountingWorkController::class, 'confirm'])
                    ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT');
                Route::put('/tasks/{code}', [MonthlyAccountingWorkController::class, 'task'])
                    ->where('code', '[a-z0-9_-]+')->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT,ACCOUNTANT');
                Route::get('/depreciation', [MonthlyAccountingWorkController::class, 'paper'])->defaults('code', 'depreciation');
                Route::post('/depreciation', [MonthlyAccountingWorkController::class, 'depreciation'])
                    ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT,ACCOUNTANT');
                Route::get('/payroll', [MonthlyAccountingWorkController::class, 'paper'])->defaults('code', 'payroll')
                    ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT');
                Route::put('/payroll', [MonthlyAccountingWorkController::class, 'payroll'])
                    ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT');
            });

            Route::get('/accounting/bank-reconciliation/accounts', [\App\Http\Controllers\Api\V1\Accounting\BankReconciliationController::class, 'accounts'])
                ->name('api.v1.accounting.bank-reconciliation.accounts');
            Route::get('/accounting/bank-reconciliation/{accountId}/{month}', [\App\Http\Controllers\Api\V1\Accounting\BankReconciliationController::class, 'show'])
                ->whereNumber('accountId')->where('month', '20[0-9]{2}-(0[1-9]|1[0-2])')
                ->name('api.v1.accounting.bank-reconciliation.show');
            Route::put('/accounting/bank-reconciliation/{accountId}/{month}', [\App\Http\Controllers\Api\V1\Accounting\BankReconciliationController::class, 'save'])
                ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT,ACCOUNTANT')
                ->whereNumber('accountId')->where('month', '20[0-9]{2}-(0[1-9]|1[0-2])')
                ->name('api.v1.accounting.bank-reconciliation.save');

            Route::get('/accounting/open-items/{kind}', [\App\Http\Controllers\Api\V1\Accounting\ReceivablesPayablesController::class, 'index'])
                ->whereIn('kind', ['receivables', 'payables'])
                ->name('api.v1.accounting.open-items.index');
            Route::get('/accounting/open-items/{kind}/csv', [\App\Http\Controllers\Api\V1\Accounting\ReceivablesPayablesController::class, 'csv'])
                ->whereIn('kind', ['receivables', 'payables'])
                ->name('api.v1.accounting.open-items.csv');

            Route::get('/accounting/annual-tax-close/{year}', [AnnualTaxCloseController::class, 'show'])
                ->whereNumber('year')->name('api.v1.accounting.annual-tax-close.show');
            Route::get('/accounting/annual-tax-close/{year}/trial-balance', [AnnualTaxCloseController::class, 'trialBalance'])
                ->whereNumber('year')->name('api.v1.accounting.annual-tax-close.trial-balance');
            Route::get('/accounting/annual-tax-close/{year}/trial-balance/txt', [AnnualTaxCloseController::class, 'trialBalanceTxt'])
                ->whereNumber('year')->name('api.v1.accounting.annual-tax-close.trial-balance.txt');
            Route::get('/accounting/annual-tax-close/{year}/auxiliary-adjustments', [AnnualTaxCloseController::class, 'auxiliaryAdjustments'])
                ->whereNumber('year')->name('api.v1.accounting.annual-tax-close.auxiliary-adjustments');
            Route::put('/accounting/annual-tax-close/{year}', [AnnualTaxCloseController::class, 'save'])
                ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT,ACCOUNTANT')
                ->whereNumber('year')->name('api.v1.accounting.annual-tax-close.save');
            Route::post('/accounting/annual-tax-close/{year}/submit', [AnnualTaxCloseController::class, 'transition'])
                ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT,ACCOUNTANT')
                ->defaults('action', 'submit')->whereNumber('year')->name('api.v1.accounting.annual-tax-close.submit');
            Route::post('/accounting/annual-tax-close/{year}/{action}', [AnnualTaxCloseController::class, 'transition'])
                ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT')
                ->whereNumber('year')->whereIn('action', ['approve', 'return', 'rectify'])
                ->name('api.v1.accounting.annual-tax-close.transition');

            Route::get('/accounting/reports/financial-snapshot', GetFinancialSnapshotController::class)
                ->name('api.v1.accounting.reports.financial-snapshot');
            Route::get('/accounting/reports/niif18-income', [\App\Http\Controllers\Api\V1\Accounting\Niif18IncomeStatementController::class, '__invoke'])
                ->name('api.v1.accounting.reports.niif18-income');
            Route::get('/accounting/reports/cash-flow', GetCashFlowStatementController::class)
                ->name('api.v1.accounting.reports.cash-flow');
            Route::get('/accounting/reports/cash-flow/annual', GetAnnualCashFlowStatementController::class)
                ->name('api.v1.accounting.reports.cash-flow-annual');
            Route::get('/accounting/reports/general-ledger', GetGeneralLedgerController::class)
                ->name('api.v1.accounting.reports.general-ledger');
            Route::get('/accounting/reports/trial-balance', GetTrialBalanceController::class)
                ->name('api.v1.accounting.reports.trial-balance');
            Route::get('/accounting/reports/equity-changes', GetEquityChangesController::class)
                ->name('api.v1.accounting.reports.equity-changes');
            Route::get('/accounting/reports/cash-flow/indirect', GetIndirectCashFlowController::class)
                ->name('api.v1.accounting.reports.cash-flow-indirect');

            // Asientos Contables / Libro Diario Bimoneda (Voucher)
            Route::prefix('accounting/journal-entries')->group(function (): void {
                Route::get('/editor-bootstrap', GetJournalEditorBootstrapController::class)
                    ->name('api.v1.accounting.journal-entries.editor-bootstrap');

                Route::get('/', ListJournalEntriesController::class)
                    ->name('api.v1.accounting.journal-entries.index');

                Route::get('/next-number', GetNextJournalEntryNumberController::class)
                    ->name('api.v1.accounting.journal-entries.next-number');

                Route::post('/', CreateJournalEntryController::class)
                    ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT,ACCOUNTANT')
                    ->middleware(RequireMonthlyAccountingConfirmation::class.':entry_date')
                    ->name('api.v1.accounting.journal-entries.store');

                Route::post('/{entryId}/reverse', ReverseJournalEntryController::class)
                    ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT,ACCOUNTANT')
                    ->whereNumber('entryId')
                    ->middleware(RequireMonthlyAccountingConfirmation::class.':reversal_date')
                    ->name('api.v1.accounting.journal-entries.reverse');
            });

            // Registros de compras y ventas: configuraciones separadas, asientos en diario único.
            Route::get('/accounting/document-journals/{module}/settings', [DocumentJournalSettingsController::class, 'show'])
                ->whereIn('module', ['purchases', 'sales']);
            Route::put('/accounting/document-journals/{module}/settings', [DocumentJournalSettingsController::class, 'update'])
                ->whereIn('module', ['purchases', 'sales'])
                ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT');
            // RCE y RVIE internos: registro tributario separado del Libro Diario, aún sin presentación a SUNAT.
            Route::get('/accounting/document-journals/{module}/tax-register', [TaxRegisterController::class, 'index'])
                ->whereIn('module', ['purchases', 'sales']);
            Route::get('/accounting/document-journals/{module}/tax-register/summary', [TaxRegisterController::class, 'summary'])
                ->whereIn('module', ['purchases', 'sales']);
            Route::get('/accounting/document-journals/{module}/documents', [DocumentJournalController::class, 'index'])
                ->whereIn('module', ['purchases', 'sales']);
            Route::post('/accounting/document-journals/{module}/documents', [DocumentJournalController::class, 'store'])
                ->whereIn('module', ['purchases', 'sales'])
                ->middleware(RequireMonthlyAccountingConfirmation::class.':entry_date')
                ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT,ACCOUNTANT');

            Route::get('/company/subdiaries', [CompanySubdiaryMasterController::class, 'index'])
                ->name('api.v1.company.subdiaries.index');
            Route::post('/company/subdiaries', [CompanySubdiaryMasterController::class, 'store'])
                ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT')
                ->name('api.v1.company.subdiaries.store');
            Route::put('/company/subdiaries/{subdiaryId}', [CompanySubdiaryMasterController::class, 'update'])
                ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT')
                ->whereNumber('subdiaryId');
            Route::patch('/company/subdiaries/{subdiaryId}/status', [CompanySubdiaryMasterController::class, 'setStatus'])
                ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT')
                ->whereNumber('subdiaryId');

            // Configuración, Áreas, Centros de Costos y Terceros de la Empresa
            Route::prefix('company')->group(function (): void {
                Route::get('/see-visibility', [CompanySeeVisibilityController::class, 'index'])
                    ->name('api.v1.company.see-visibility.index');
                Route::put('/see-visibility/{number}', [CompanySeeVisibilityController::class, 'update'])
                    ->whereIn('number', ['03', '04'])
                    ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT')
                    ->name('api.v1.company.see-visibility.update');
                Route::get('/settings', GetCompanySettingsController::class)
                    ->name('api.v1.company.settings.show');

                Route::put('/settings', UpdateCompanySettingsController::class)
                    ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT')
                    ->name('api.v1.company.settings.update');

                Route::get('/exchange-rates', GetCompanyExchangeRatesController::class)
                    ->name('api.v1.company.exchange-rates.show');

                Route::post('/exchange-rates/import-sunat', ImportSunatExchangeRateController::class)
                    ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT,ACCOUNTANT')
                    ->name('api.v1.company.exchange-rates.import-sunat');

                Route::post('/exchange-rates', SaveCompanyExchangeRatesController::class)
                    ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT,ACCOUNTANT')
                    ->name('api.v1.company.exchange-rates.store');

                Route::get('/areas', ListCompanyAreasController::class)
                    ->name('api.v1.company.areas.index');

                Route::get('/cost-centers', ListCostCentersController::class)
                    ->name('api.v1.company.cost-centers.index');

                Route::get('/cost-centers/manage', [CostCenterMasterController::class, 'index'])
                    ->name('api.v1.company.cost-centers.manage');
                Route::get('/cost-centers/{costCenterId}', [CostCenterMasterController::class, 'show'])
                    ->whereNumber('costCenterId')
                    ->name('api.v1.company.cost-centers.show');
                Route::post('/cost-centers', [CostCenterMasterController::class, 'store'])
                    ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT')
                    ->name('api.v1.company.cost-centers.store');
                Route::put('/cost-centers/{costCenterId}', [CostCenterMasterController::class, 'update'])
                    ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT')
                    ->whereNumber('costCenterId')
                    ->name('api.v1.company.cost-centers.update');
                Route::patch('/cost-centers/{costCenterId}/deactivate', [CostCenterMasterController::class, 'deactivate'])
                    ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT')
                    ->whereNumber('costCenterId')
                    ->name('api.v1.company.cost-centers.deactivate');

                Route::get('/cash-flow-areas', ListCashFlowAreasController::class)
                    ->name('api.v1.company.cash-flow-areas.index');
                Route::get('/cash-flow-presentation', [CompanyCashFlowPresentationController::class, 'show'])
                    ->name('api.v1.company.cash-flow-presentation.show');
                Route::put('/cash-flow-presentation', [CompanyCashFlowPresentationController::class, 'update'])
                    ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT')
                    ->name('api.v1.company.cash-flow-presentation.update');
                Route::get('/financial-layout/{statement}', [CompanyFinancialReportLayoutController::class, 'show'])
                    ->where('statement', 'ESF|ERI|EFE|ECP')
                    ->name('api.v1.company.financial-layout.show');
                Route::put('/financial-layout/{statement}', [CompanyFinancialReportLayoutController::class, 'update'])
                    ->where('statement', 'ESF|ERI|EFE|ECP')
                    ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT')
                    ->name('api.v1.company.financial-layout.update');
                Route::get('/niif-notes', [CompanyNiifNotesController::class, 'index'])
                    ->name('api.v1.company.niif-notes.index');
                Route::put('/niif-notes/{code}', [CompanyNiifNotesController::class, 'save'])
                    ->where('code', 'N(0[1-9]|1[0-6])')
                    ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT')
                    ->name('api.v1.company.niif-notes.save');

                // Historial tributario por ejercicio: sólo revisiones inmutables.
                Route::get('/sunat-calendar/{year}', [CompanySunatCalendarController::class, 'show'])
                    ->whereNumber('year')->name('api.v1.company.sunat-calendar.show');
                Route::put('/sunat-calendar/{year}', [CompanySunatCalendarController::class, 'save'])
                    ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT')
                    ->whereNumber('year')->name('api.v1.company.sunat-calendar.save');
                Route::get('/fiscal-profiles', [CompanyFiscalProfileController::class, 'index'])
                    ->name('api.v1.company.fiscal-profiles.index');

                Route::post('/fiscal-profiles', [CompanyFiscalProfileController::class, 'store'])
                    ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT')
                    ->name('api.v1.company.fiscal-profiles.store');

                Route::get('/accounting-frameworks/{year}', [\App\Http\Controllers\Api\V1\Company\CompanyAccountingFrameworkController::class, 'show'])
                    ->whereNumber('year')
                    ->name('api.v1.company.accounting-frameworks.show');
                Route::put('/accounting-frameworks/{year}', [\App\Http\Controllers\Api\V1\Company\CompanyAccountingFrameworkController::class, 'save'])
                    ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT')
                    ->whereNumber('year')
                    ->name('api.v1.company.accounting-frameworks.save');

                Route::get('/entities', ListEntitiesController::class)
                    ->name('api.v1.company.entities.index');
                Route::get('/entities/{entityId}', [EntityMasterController::class, 'show'])
                    ->whereNumber('entityId')
                    ->name('api.v1.company.entities.show');

                Route::post('/entities', [EntityMasterController::class, 'store'])
                    ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT,ACCOUNTANT')
                    ->name('api.v1.company.entities.store');

                Route::put('/entities/{entityId}', [EntityMasterController::class, 'update'])
                    ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT,ACCOUNTANT')
                    ->whereNumber('entityId')
                    ->name('api.v1.company.entities.update');

                Route::patch('/entities/{entityId}/deactivate', [EntityMasterController::class, 'deactivate'])
                    ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT')
                    ->whereNumber('entityId')
                    ->name('api.v1.company.entities.deactivate');

                Route::post('/chart-of-accounts/initialize', InitializeCompanyChartOfAccountsController::class)
                    ->middleware(RequireCompanyRole::class.':ADMIN,CHIEF_ACCOUNTANT')
                    ->name('api.v1.company.chart-of-accounts.initialize');
            });
        });
    });
});


