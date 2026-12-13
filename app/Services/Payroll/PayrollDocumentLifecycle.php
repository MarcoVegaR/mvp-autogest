<?php

namespace App\Services\Payroll;

use App\Models\PayrollDocumentIssuance;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PayrollDocumentLifecycle
{
    public function status(PayrollDocumentIssuance $issuance): string
    {
        if ($issuance->events()->where('event_type', 'annulled')->exists()) {
            return 'annulled';
        }

        if ($issuance->events()->where('event_type', 'superseded')->exists()) {
            return 'superseded';
        }

        return 'issued';
    }

    public function recordReplacement(PayrollDocumentIssuance $replacement): void
    {
        $previousIssuances = PayrollDocumentIssuance::query()
            ->where('document_type', $replacement->document_type)
            ->where('payroll_employee_id', $replacement->payroll_employee_id)
            ->where('id', '<>', $replacement->id)
            ->when($replacement->payroll_receipt_id !== null, fn (Builder $query) => $query
                ->where('payroll_receipt_id', $replacement->payroll_receipt_id))
            ->when($replacement->payroll_arc_certificate_id !== null, fn (Builder $query) => $query
                ->where('payroll_arc_certificate_id', $replacement->payroll_arc_certificate_id))
            ->whereDoesntHave('events', fn (Builder $query) => $query
                ->whereIn('event_type', ['superseded', 'annulled']))
            ->get();

        foreach ($previousIssuances as $previous) {
            $previous->events()->create([
                'event_type' => 'superseded',
                'replacement_issuance_id' => $replacement->id,
                'actor_user_id' => $replacement->issued_by,
                'occurred_at' => $replacement->issued_at,
            ]);
        }
    }

    public function recordConfirmedAnnulment(
        PayrollDocumentIssuance $issuance,
        string $reason,
        string $evidenceReference,
        string $sourceEventReference,
        ?int $actorUserId = null,
    ): void {
        if (blank($reason) || blank($evidenceReference) || blank($sourceEventReference)) {
            throw new InvalidArgumentException('La anulación requiere motivo, evidencia y referencia de SIGA.');
        }

        DB::transaction(function () use ($issuance, $reason, $evidenceReference, $sourceEventReference, $actorUserId): void {
            $issuance->events()->firstOrCreate(
                [
                    'payroll_document_issuance_id' => $issuance->id,
                    'source_event_reference' => $sourceEventReference,
                ],
                [
                    'event_type' => 'annulled',
                    'actor_user_id' => $actorUserId,
                    'reason' => $reason,
                    'evidence_reference' => $evidenceReference,
                    'occurred_at' => now(),
                ],
            );
        });
    }
}
