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
        Schema::create('company_bank_reconciliation_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('accounting_account_id');
            $table->date('period');
            $table->unsignedInteger('revision');
            $table->string('status', 16);
            $table->jsonb('payload');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['company_id', 'accounting_account_id', 'period', 'revision'], 'uq_bank_reconciliation_revision');
            $table->foreign(['company_id', 'accounting_account_id'], 'fk_bank_reconciliation_account')
                ->references(['company_id', 'id'])->on('accounting_accounts')->restrictOnDelete();
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE public.company_bank_reconciliation_revisions
                ADD CHECK (EXTRACT(DAY FROM period) = 1 AND revision > 0 AND status IN ('DRAFT', 'RECONCILED'));
            ALTER TABLE public.company_bank_reconciliation_revisions ENABLE ROW LEVEL SECURITY;
            ALTER TABLE public.company_bank_reconciliation_revisions FORCE ROW LEVEL SECURITY;
            CREATE POLICY bank_reconciliation_company ON public.company_bank_reconciliation_revisions
                TO app_backend USING (company_id = (SELECT public.app_current_company_id()))
                WITH CHECK (company_id = (SELECT public.app_current_company_id()));
            REVOKE ALL ON TABLE public.company_bank_reconciliation_revisions FROM PUBLIC, app_backend;
            GRANT SELECT, INSERT ON TABLE public.company_bank_reconciliation_revisions TO app_backend;
            GRANT USAGE, SELECT ON SEQUENCE public.company_bank_reconciliation_revisions_id_seq TO app_backend;
            SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('La conciliación bancaria requiere migración compensatoria auditada.');
    }
};
