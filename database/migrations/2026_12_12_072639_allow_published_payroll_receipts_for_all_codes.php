<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql') {
            return;
        }

        Schema::getConnection()->statement(<<<'SQL'
            ALTER TABLE payroll_receipts
            DROP CONSTRAINT payroll_receipts_published_check,
            ADD CONSTRAINT payroll_receipts_published_check
            CHECK (
                publication_status <> 'published' OR
                (payroll_employee_id IS NOT NULL AND source_status = 3 AND fiscal_year >= 2026)
            )
            SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql') {
            return;
        }

        Schema::getConnection()->statement(<<<'SQL'
            ALTER TABLE payroll_receipts
            DROP CONSTRAINT payroll_receipts_published_check,
            ADD CONSTRAINT payroll_receipts_published_check
            CHECK (
                publication_status <> 'published' OR
                (payroll_employee_id IS NOT NULL AND source_status = 3 AND fiscal_year >= 2026 AND payroll_code <> '1114')
            )
            SQL);
    }
};
