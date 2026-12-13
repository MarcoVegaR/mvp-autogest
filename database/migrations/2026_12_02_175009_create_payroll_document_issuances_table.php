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
        Schema::create('payroll_document_issuances', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->enum('document_type', ['receipt', 'arc', 'certificate']);
            $table->foreignId('payroll_employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('payroll_receipt_id')->nullable();
            $table->foreignId('payroll_arc_certificate_id')->nullable();
            $table->unsignedBigInteger('issued_by');
            $table->string('template_version', 40);
            $table->jsonb('snapshot');
            $table->string('content_hash', 64);
            $table->timestampTz('issued_at');
            $table->timestamps();

            $table->foreign(['payroll_employee_id', 'payroll_receipt_id'], 'payroll_issuances_receipt_owner_fk')
                ->references(['payroll_employee_id', 'id'])->on('payroll_receipts')->restrictOnDelete();
            $table->foreign(['payroll_employee_id', 'payroll_arc_certificate_id'], 'payroll_issuances_arc_owner_fk')
                ->references(['payroll_employee_id', 'id'])->on('payroll_arc_certificates')->restrictOnDelete();
            $table->index(['document_type', 'issued_at']);
        });

        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            Schema::getConnection()->statement(<<<'SQL'
                ALTER TABLE payroll_document_issuances
                ADD CONSTRAINT payroll_document_issuances_document_check
                CHECK (
                    (document_type = 'receipt' AND payroll_receipt_id IS NOT NULL AND payroll_arc_certificate_id IS NULL)
                    OR (document_type = 'arc' AND payroll_arc_certificate_id IS NOT NULL AND payroll_receipt_id IS NULL)
                    OR (document_type = 'certificate' AND payroll_receipt_id IS NULL AND payroll_arc_certificate_id IS NULL)
                )
                SQL);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payroll_document_issuances');
    }
};
