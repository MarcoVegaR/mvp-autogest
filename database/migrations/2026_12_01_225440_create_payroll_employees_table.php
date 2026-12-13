<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('payroll_employees', function (Blueprint $table): void {
            $table->id();
            $table->string('entity_code', 10);
            $table->string('source_person_id');
            $table->string('national_id')->nullable();
            $table->string('name')->nullable();
            $table->string('employee_number')->nullable();
            $table->string('employment_status', 8)->nullable();
            $table->date('hire_date')->nullable();
            $table->jsonb('positions')->default('[]');
            $table->enum('presence_status', ['observed', 'unconfirmed_absence', 'transferred'])->default('observed');
            $table->boolean('historical_only')->default(false);
            $table->foreignId('last_seen_sync_run_id')->nullable()->constrained('payroll_sync_runs')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['entity_code', 'id']);
            $table->unique(['entity_code', 'source_person_id']);
            $table->unique(['entity_code', 'national_id']);
        });

        Schema::create('payroll_employee_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payroll_employee_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('access_enabled')->default(false);
            $table->foreignId('decision_event_id')->nullable()->constrained('security_audit_log')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('payroll_receipts', function (Blueprint $table): void {
            $table->id();
            $table->string('entity_code', 10);
            $table->string('source_id');
            $table->string('source_payroll_id')->index();
            $table->foreignId('payroll_employee_id')->nullable();
            $table->foreignId('sync_run_id')->nullable()->constrained('payroll_sync_runs')->restrictOnDelete();
            $table->string('source_person_id')->nullable();
            $table->string('national_id')->nullable();
            $table->string('position_code')->nullable();
            $table->unsignedSmallInteger('fiscal_year')->index();
            $table->string('payroll_code', 32);
            $table->string('payroll_name')->nullable();
            $table->string('period');
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->string('document_number')->nullable();
            $table->date('payment_date')->nullable();
            $table->unsignedSmallInteger('source_status');
            $table->unsignedInteger('item_count');
            $table->double('assignments_total')->nullable();
            $table->double('deductions_total')->nullable();
            $table->double('withholdings_total')->nullable();
            $table->double('employer_contributions_total')->nullable();
            $table->double('net_total')->nullable();
            $table->string('employee_name')->nullable();
            $table->string('job_code')->nullable();
            $table->string('job_title')->nullable();
            $table->string('assigned_unit_name')->nullable();
            $table->string('work_location_name')->nullable();
            $table->string('work_schedule_name')->nullable();
            $table->string('employment_condition_name')->nullable();
            $table->string('payroll_group_code')->nullable();
            $table->string('payroll_group_name')->nullable();
            $table->smallInteger('payment_method_code')->nullable();
            $table->string('payment_method')->nullable();
            $table->string('bank_account_masked', 20)->nullable();
            $table->enum('publication_status', ['pending', 'held', 'published', 'withdrawn'])->default('pending');
            $table->timestamps();

            $table->foreign(['entity_code', 'payroll_employee_id'])
                ->references(['entity_code', 'id'])->on('payroll_employees')->restrictOnDelete();
            $table->unique(['entity_code', 'id']);
            $table->unique(['entity_code', 'source_id']);
            $table->unique(['payroll_employee_id', 'id']);
            $table->index(['payroll_employee_id', 'fiscal_year', 'period']);
        });

        Schema::create('payroll_receipt_items', function (Blueprint $table): void {
            $table->id();
            $table->string('entity_code', 10);
            $table->string('source_id');
            $table->foreignId('payroll_receipt_id');
            $table->unsignedInteger('item_order');
            $table->string('concept_code', 64)->nullable();
            $table->string('description')->nullable();
            $table->smallInteger('concept_type')->nullable();
            $table->double('assignment_amount')->nullable();
            $table->double('deduction_amount')->nullable();
            $table->double('withholding_amount')->nullable();
            $table->double('employer_contribution_amount')->nullable();
            $table->timestamps();

            $table->foreign(['entity_code', 'payroll_receipt_id'])
                ->references(['entity_code', 'id'])->on('payroll_receipts')->restrictOnDelete();
            $table->unique(['entity_code', 'source_id']);
            $table->unique(['payroll_receipt_id', 'item_order']);
        });

        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            Schema::getConnection()->statement(<<<'SQL'
                ALTER TABLE payroll_receipts
                ADD CONSTRAINT payroll_receipts_bank_account_masked_check
                CHECK (bank_account_masked ~ '^.{4}[*]{12}.{4}$'),
                ADD CONSTRAINT payroll_receipts_published_check
                CHECK (
                    publication_status <> 'published' OR
                    (payroll_employee_id IS NOT NULL AND source_status = 3 AND fiscal_year >= 2026 AND payroll_code <> '1114')
                )
                SQL);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payroll_receipt_items');
        Schema::dropIfExists('payroll_receipts');
        Schema::dropIfExists('payroll_employee_links');
        Schema::dropIfExists('payroll_employees');
    }
};
