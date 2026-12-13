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
        Schema::create('payroll_sync_runs', function (Blueprint $table): void {
            $table->id();
            $table->string('entity_code', 10);
            $table->enum('dataset', ['employees', 'receipts', 'arc']);
            $table->enum('status', ['pending', 'running', 'applied', 'failed'])->default('pending');
            $table->string('contract_version', 32);
            $table->uuid('operation_id')->nullable()->index();
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->jsonb('scope')->nullable();
            $table->jsonb('counts')->nullable();
            $table->string('failure_code', 80)->nullable();
            $table->timestamps();

            $table->index(['entity_code', 'dataset', 'status', 'finished_at', 'id'], 'payroll_sync_runs_latest_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payroll_sync_runs');
    }
};
