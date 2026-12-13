<?php

namespace App\Console\Commands;

use App\Enums\SigaDataset;
use App\Exceptions\SigaConnectionException;
use App\Models\PayrollChange;
use App\Services\Payroll\SigaRows;
use App\Services\SigaConnection;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('siga:backfill-receipt-incident-context')]
#[Description('Completa la referencia de recibos con incidencias abiertas de aporte patronal, sin volver a importarlos')]
class BackfillSigaReceiptIncidentContext extends Command
{
    public function handle(SigaConnection $source): int
    {
        if (! $source->isEnabled(SigaDataset::Receipts)) {
            $this->error('La lectura de recibos SIGA está deshabilitada.');

            return self::FAILURE;
        }

        $entity = config('siga.entity');
        $updated = 0;
        $skipped = 0;
        $incidents = PayrollChange::query()->where('kind', 'incident')
            ->where('code', 'receipt_employer_contribution_mismatch')
            ->whereNull('resolved_at')->whereNull('source_reference->receipt_context')
            ->whereHas('syncRun', fn ($query) => $query->where('entity_code', $entity)->where('dataset', SigaDataset::Receipts->value))
            ->with(['employee' => fn ($query) => $query->where('entity_code', $entity)->select('id', 'source_person_id', 'national_id')]);

        try {
            foreach ($incidents->lazyById(100)->chunk(100) as $batch) {
                $ids = $batch->pluck('source_reference.receipt_source_id')->filter()->unique()->values()->all();
                $headers = $ids === [] ? [] : $source->read(SigaDataset::Receipts, fn (array $views): array => $views['receipts']
                    ->whereIn('receipt_source_id', $ids)
                    ->select('receipt_source_id', 'person_source_id', 'national_id', ...SigaRows::RECEIPT_CONTEXT_FIELDS)->get()
                    ->all());
                $byId = collect($headers)->groupBy('receipt_source_id');

                foreach ($batch as $incident) {
                    $matches = $byId->get($incident->source_reference['receipt_source_id'] ?? '');
                    $header = $matches?->count() === 1 ? $matches->first() : null;
                    $employee = $incident->employee;
                    if ($header === null || $employee === null || blank($employee->national_id)
                        || $header->person_source_id !== $employee->source_person_id || $header->national_id !== $employee->national_id) {
                        $skipped++;

                        continue;
                    }

                    $updated += (clone $incidents)->whereKey($incident->id)
                        ->update(['source_reference->receipt_context' => SigaRows::receiptContext((array) $header)]);
                }
            }
        } catch (SigaConnectionException $exception) {
            $this->error("Lectura SIGA interrumpida ({$exception->reason}). Referencias completadas: {$updated}.");

            return self::FAILURE;
        }

        $this->info("Referencias completadas: {$updated}. Sin coincidencia verificable: {$skipped}.");

        return self::SUCCESS;
    }
}
