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
        Schema::create('payroll_arc_certificates', function (Blueprint $table): void {
            $table->id();
            $table->string('entity_code', 10);
            $table->foreignId('payroll_employee_id');
            $table->foreignId('sync_run_id')->nullable()->constrained('payroll_sync_runs')->restrictOnDelete();
            $table->string('source_person_id');
            $table->string('national_id');
            $table->unsignedSmallInteger('tax_year');
            $table->string('data_status', 64);
            $table->decimal('annual_listed_remuneration', 16, 2)->nullable();
            $table->decimal('annual_income_tax_withheld', 16, 2)->nullable();
            $table->jsonb('source_data');
            $table->timestamps();

            $table->foreign(['entity_code', 'payroll_employee_id'])
                ->references(['entity_code', 'id'])->on('payroll_employees')->restrictOnDelete();
            $table->unique(['entity_code', 'tax_year', 'national_id'], 'payroll_arc_certificates_source_unique');
            $table->unique(['payroll_employee_id', 'tax_year'], 'payroll_arc_certificates_holder_year_unique');
            $table->unique(['payroll_employee_id', 'id'], 'payroll_arc_certificates_holder_id_unique');
        });

        Schema::create('payroll_arc_monthlies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payroll_arc_certificate_id')->constrained('payroll_arc_certificates')->restrictOnDelete();
            $table->unsignedTinyInteger('payment_month');
            $table->date('first_payment_date')->nullable();
            $table->date('last_payment_date')->nullable();
            $table->decimal('listed_remuneration', 16, 2)->nullable();
            $table->decimal('income_tax_withheld', 16, 2)->nullable();
            $table->jsonb('source_data');
            $table->timestamps();

            $table->unique(['payroll_arc_certificate_id', 'payment_month']);
        });

        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            Schema::getConnection()->statement(
                'ALTER TABLE payroll_arc_monthlies ADD CONSTRAINT payroll_arc_monthlies_month_check CHECK (payment_month BETWEEN 1 AND 12)',
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payroll_arc_monthlies');
        Schema::dropIfExists('payroll_arc_certificates');
    }
};
