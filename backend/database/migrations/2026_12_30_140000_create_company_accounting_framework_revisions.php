<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_accounting_framework_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('fiscal_year');
            $table->unsignedInteger('revision');
            $table->string('framework_code', 32);
            $table->string('edition_code', 32);
            $table->boolean('early_adoption')->default(false);
            $table->boolean('niif_18_enabled')->default(false);
            $table->boolean('niif_19_enabled')->default(false);
            $table->jsonb('assessment');
            $table->string('approval_reference', 500);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['company_id', 'fiscal_year', 'revision'], 'uq_company_framework_year_rev');
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE public.company_accounting_framework_revisions
                ADD CHECK (
                    fiscal_year BETWEEN 2020 AND 2100
                    AND revision > 0
                    AND framework_code IN ('NIIF_COMPLETAS', 'NIIF_PYMES', 'NPIF_PERU')
                    AND (NOT niif_18_enabled OR framework_code = 'NIIF_COMPLETAS')
                    AND (NOT niif_19_enabled OR framework_code = 'NIIF_COMPLETAS')
                );
            ALTER TABLE public.company_accounting_framework_revisions ENABLE ROW LEVEL SECURITY;
            ALTER TABLE public.company_accounting_framework_revisions FORCE ROW LEVEL SECURITY;
            CREATE POLICY accounting_framework_company ON public.company_accounting_framework_revisions
                TO app_backend USING (company_id = (SELECT public.app_current_company_id()))
                WITH CHECK (company_id = (SELECT public.app_current_company_id()));
            REVOKE ALL ON TABLE public.company_accounting_framework_revisions FROM PUBLIC, app_backend;
            GRANT SELECT, INSERT ON TABLE public.company_accounting_framework_revisions TO app_backend;
            GRANT USAGE, SELECT ON SEQUENCE public.company_accounting_framework_revisions_id_seq TO app_backend;
            SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('El historial de marco contable financiero requiere migración compensatoria auditada.');
    }
};
