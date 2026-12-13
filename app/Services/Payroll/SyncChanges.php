<?php

namespace App\Services\Payroll;

use App\Models\PayrollChange;
use App\Models\PayrollSyncRun;
use Illuminate\Support\Str;

final class SyncChanges
{
    private array $open;

    public array $counts = [
        'read' => 0, 'details_read' => 0, 'accepted' => 0, 'excluded' => 0,
        'pending' => 0, 'held' => 0, 'changed' => 0, 'incidents' => 0,
        'not_visible_to_workers' => 0,
    ];

    public function __construct(private readonly PayrollSyncRun $run)
    {
        $this->open = PayrollChange::query()->whereNotNull('subject_key')->whereNull('resolved_at')
            ->whereHas('syncRun', fn ($query) => $query->where('entity_code', $run->entity_code)->where('dataset', $run->dataset))
            ->get(['id', 'subject_key', 'code', 'source_reference', 'payroll_employee_id'])->keyBy('subject_key')->all();
    }

    public function observe(string $subject, array $reference, ?string $code, array $links = []): void
    {
        $key = hash('sha256', $this->run->entity_code.':'.$this->run->dataset.':'.$subject);
        $open = $this->open[$key] ?? null;
        if ($code !== null) {
            $this->counts['incidents']++;
        }
        if ($open?->code === $code && ($code !== 'sync_failed' || $open->source_reference['reason'] === $reference['reason'])) {
            if ($open !== null && ! empty($reference['receipt_context']) && empty($open->source_reference['receipt_context'])
                && $open->payroll_employee_id === ($links['payroll_employee_id'] ?? null)) {
                $open->newQuery()->whereKey($open->id)->whereNull('resolved_at')->whereNull('source_reference->receipt_context')
                    ->update(['source_reference->receipt_context' => $reference['receipt_context']]);
            }

            return;
        }
        if ($open !== null) {
            $open->forceFill(['resolved_at' => now()])->save();
            unset($this->open[$key]);
        }
        if ($code !== null) {
            $this->open[$key] = $this->record('incident', $code, $reference, $links + ['subject_key' => $key]);
        }
    }

    public function record(string $kind, string $code, array $reference, array $attributes = []): PayrollChange
    {
        return $this->run->changes()->create($attributes + [
            'kind' => $kind,
            'code' => $code,
            'event_key' => hash('sha256', (string) Str::uuid()),
            'source_reference' => $reference,
            'detected_at' => now(),
        ]);
    }
}
