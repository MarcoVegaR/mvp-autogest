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
        Schema::create('payroll_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sync_run_id')->constrained('payroll_sync_runs')->restrictOnDelete();
            $table->foreignId('payroll_employee_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('payroll_receipt_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('payroll_arc_certificate_id')->nullable()->constrained()->restrictOnDelete();
            $table->enum('kind', ['change', 'incident', 'movement']);
            $table->string('code', 80);
            $table->string('event_key', 64)->unique();
            $table->jsonb('source_reference')->nullable();
            $table->jsonb('before_values')->nullable();
            $table->jsonb('after_values')->nullable();
            $table->date('effective_on')->nullable();
            $table->timestampTz('detected_at');
            $table->timestamps();

            $table->index(['payroll_employee_id', 'kind', 'detected_at'], 'payroll_changes_employee_kind_index');
            $table->index('sync_run_id');
        });

        Schema::create('payroll_change_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payroll_change_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('reviewed_by');
            $table->string('result', 80);
            $table->text('reason');
            $table->timestampTz('reviewed_at');
            $table->timestamps();

            $table->index(['payroll_change_id', 'reviewed_at']);
        });

        Schema::create('payroll_historical_admissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payroll_employee_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('fiscal_year');
            $table->text('reason');
            $table->unsignedBigInteger('authorized_by');
            $table->unsignedBigInteger('executed_by');
            $table->timestampTz('authorized_at');
            $table->timestampTz('executed_at');
            $table->timestamps();

            $table->unique(['payroll_employee_id', 'fiscal_year'], 'payroll_historical_admissions_holder_year_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payroll_historical_admissions');
        Schema::dropIfExists('payroll_change_reviews');
        Schema::dropIfExists('payroll_changes');
    }
};
