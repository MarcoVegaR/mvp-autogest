<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('payroll_arc_certificates', function (Blueprint $table): void {
            $table->string('source_document_key')->nullable();
        });

        DB::table('payroll_arc_certificates')
            ->orderBy('id')
            ->chunkById(500, function ($certificates): void {
                foreach ($certificates as $certificate) {
                    DB::table('payroll_arc_certificates')
                        ->where('id', $certificate->id)
                        ->update(['source_document_key' => 'legacy:'.$certificate->id, 'held' => true]);
                }
            });

        Schema::table('payroll_arc_certificates', function (Blueprint $table): void {
            $table->string('source_document_key')->nullable(false)->change();
            $table->dropUnique('payroll_arc_certificates_source_unique');
            $table->dropUnique('payroll_arc_certificates_holder_year_unique');
            $table->unique(['entity_code', 'source_document_key'], 'payroll_arc_source_document_unique');
        });

        Schema::table('payroll_arc_monthlies', function (Blueprint $table): void {
            $table->unsignedSmallInteger('source_order')->default(0);
            $table->dropUnique('payroll_arc_monthlies_payroll_arc_certificate_id_payment_month_unique');
            $table->index(['payroll_arc_certificate_id', 'payment_month', 'source_order'], 'payroll_arc_month_order_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $hasMultipleDocumentsPerYear = DB::table('payroll_arc_certificates')
            ->select('payroll_employee_id', 'tax_year')
            ->groupBy('payroll_employee_id', 'tax_year')
            ->havingRaw('count(*) > 1')
            ->exists();

        if ($hasMultipleDocumentsPerYear) {
            throw new RuntimeException('Cannot restore one-AR-C-per-year uniqueness while multiple SIGA reports exist.');
        }

        Schema::table('payroll_arc_monthlies', function (Blueprint $table): void {
            $table->dropIndex('payroll_arc_month_order_index');
            $table->dropColumn('source_order');
            $table->unique(['payroll_arc_certificate_id', 'payment_month']);
        });

        Schema::table('payroll_arc_certificates', function (Blueprint $table): void {
            $table->dropUnique('payroll_arc_source_document_unique');
            $table->dropColumn('source_document_key');
            $table->unique(['entity_code', 'tax_year', 'national_id'], 'payroll_arc_certificates_source_unique');
            $table->unique(['payroll_employee_id', 'tax_year'], 'payroll_arc_certificates_holder_year_unique');
        });
    }
};
