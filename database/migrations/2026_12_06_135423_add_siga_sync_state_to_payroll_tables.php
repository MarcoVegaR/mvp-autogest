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
        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            Schema::getConnection()->statement("ALTER TABLE payroll_sync_runs DROP CONSTRAINT payroll_sync_runs_status_check, ADD CHECK (status IN ('pending', 'running', 'applied', 'failed', 'skipped'))");
        } else {
            Schema::table('payroll_sync_runs', fn (Blueprint $table) => $table->string('status', 16)->default('pending')->change());
        }
        Schema::table('payroll_changes', function (Blueprint $table): void {
            $table->string('subject_key', 64)->nullable()->index();
            $table->timestampTz('resolved_at')->nullable();
        });
        Schema::table('payroll_arc_certificates', function (Blueprint $table): void {
            $table->boolean('held')->default(false);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payroll_arc_certificates', fn (Blueprint $table) => $table->dropColumn('held'));
        Schema::table('payroll_changes', function (Blueprint $table): void {
            $table->dropIndex(['subject_key']);
            $table->dropColumn(['subject_key', 'resolved_at']);
        });
        Schema::getConnection()->table('payroll_sync_runs')->where('status', 'skipped')->update(['status' => 'pending']);
        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            Schema::getConnection()->statement("ALTER TABLE payroll_sync_runs DROP CONSTRAINT payroll_sync_runs_status_check, ADD CHECK (status IN ('pending', 'running', 'applied', 'failed'))");
        } else {
            Schema::table('payroll_sync_runs', fn (Blueprint $table) => $table->enum('status', ['pending', 'running', 'applied', 'failed'])->default('pending')->change());
        }
    }
};
