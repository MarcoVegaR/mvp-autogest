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
        Schema::create('payroll_document_issuance_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('payroll_document_issuance_id')
                ->constrained('payroll_document_issuances')
                ->restrictOnDelete();
            $table->string('event_type', 20);
            $table->foreignUuid('replacement_issuance_id')
                ->nullable()
                ->constrained('payroll_document_issuances')
                ->restrictOnDelete();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->text('reason')->nullable();
            $table->string('evidence_reference', 255)->nullable();
            $table->string('source_event_reference', 255)->nullable();
            $table->timestampTz('occurred_at');
            $table->timestamps();

            $table->unique(['payroll_document_issuance_id', 'source_event_reference']);
            $table->index(['payroll_document_issuance_id', 'occurred_at']);
            $table->index(['replacement_issuance_id']);
        });

        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            Schema::getConnection()->statement(<<<'SQL'
                ALTER TABLE payroll_document_issuance_events
                ADD CONSTRAINT payroll_issuance_events_type_check
                CHECK (
                    (event_type = 'superseded' AND replacement_issuance_id IS NOT NULL)
                    OR (event_type = 'annulled' AND replacement_issuance_id IS NULL
                        AND NULLIF(BTRIM(reason), '') IS NOT NULL
                        AND NULLIF(BTRIM(evidence_reference), '') IS NOT NULL
                        AND NULLIF(BTRIM(source_event_reference), '') IS NOT NULL)
                )
                SQL);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payroll_document_issuance_events');
    }
};
