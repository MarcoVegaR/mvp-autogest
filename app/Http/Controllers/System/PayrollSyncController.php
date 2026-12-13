<?php

namespace App\Http\Controllers\System;

use App\Enums\SigaDataset;
use App\Http\Controllers\Controller;
use App\Http\Requests\System\PayrollSyncIncidentsRequest;
use App\Http\Requests\System\StartPayrollSyncRequest;
use App\Models\PayrollChange;
use App\Models\PayrollEmployee;
use App\Models\PayrollSyncRun;
use App\Services\Payroll\SigaRows;
use App\Services\Payroll\SigaSync;
use App\Services\SigaConnection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class PayrollSyncController extends Controller
{
    public function index(Request $request, SigaConnection $source): Response
    {
        abort_unless($request->user()->is_active, 403);
        $entity = config('siga.entity');
        $query = PayrollSyncRun::query()->where('entity_code', $entity)->whereNotNull('operation_id');
        $operations = (clone $query)->select('operation_id')->groupBy('operation_id')->orderByRaw('MAX(id) DESC')->limit(12)->pluck('operation_id')
            ->merge((clone $query)->where('status', 'running')->distinct()->pluck('operation_id'))->unique();
        $selected = $request->query('operation');
        if (is_string($selected) && Str::isUuid($selected)) {
            $operations->prepend($selected);
        }

        return Inertia::render('system/payroll-sync/index', [
            'datasets' => array_map(fn (SigaDataset $dataset): array => [
                'dataset' => $dataset->value,
                'enabled' => $source->isEnabled($dataset),
                'lastApplied' => PayrollSyncRun::latestApplied($entity, $dataset->value)->first(['finished_at'])?->finished_at?->toIso8601String(),
            ], SigaDataset::cases()),
            'operations' => $query->whereIn('operation_id', $operations)->orderByDesc('id')->get()
                ->groupBy('operation_id')->sortByDesc(fn ($runs) => $runs->max('id'))->map(fn ($runs, string $id): array => [
                    'id' => $id,
                    'trigger' => $runs->first()->scope['trigger'] ?? 'manual',
                    'requestedBy' => $runs->first()->requested_by,
                    'requestedAt' => $runs->first()->created_at->toIso8601String(),
                    'runs' => $runs->sortBy('id')->values()->map(fn (PayrollSyncRun $run): array => [
                        'dataset' => $run->dataset,
                        'status' => $run->status,
                        'startedAt' => $run->started_at?->toIso8601String(),
                        'finishedAt' => $run->finished_at?->toIso8601String(),
                        'failureCode' => $run->failure_code,
                        'counts' => $run->counts,
                        'notVisibleToWorkers' => $run->scope['not_visible_to_workers'] ?? [],
                        'backup' => isset($run->scope['backup']) ? [
                            'reference' => $run->scope['backup']['reference'],
                            'cutoffAt' => $run->scope['backup']['cutoff_at'],
                            'validatedAt' => $run->scope['backup']['validated_at'],
                            'sizeBytes' => $run->scope['backup']['size_bytes'],
                        ] : null,
                    ]),
                ])->values(),
            'selectedOperation' => is_string($selected) ? $selected : null,
            'canViewIncidents' => $request->user()->can('payroll.alerts.view'),
        ]);
    }

    public function incidents(PayrollSyncIncidentsRequest $request): Response
    {
        $filters = array_filter($request->validated(), filled(...));
        $entity = config('siga.entity');
        $dataset = $filters['dataset'] ?? null;
        $scope = PayrollChange::query()->where('kind', 'incident')
            ->whereHas('syncRun', fn ($query) => $query->where('entity_code', $entity)
                ->when($dataset, fn ($query, $dataset) => $query->where('dataset', $dataset)));
        $filtered = (clone $scope)
            ->when(($filters['resolution'] ?? null) === 'open', fn ($query) => $query->whereNull('resolved_at'))
            ->when(($filters['resolution'] ?? null) === 'resolved', fn ($query) => $query->whereNotNull('resolved_at'));
        $causes = (clone $filtered)->select('code')
            ->selectRaw("CASE WHEN code = 'sync_failed' THEN source_reference ->> 'reason' END AS reason")->distinct();
        $lastApplied = PayrollSyncRun::latestApplied($entity, $dataset)->first(['dataset', 'finished_at']);
        $changes = $filtered->with([
            'syncRun:id,dataset',
            'employee' => fn ($query) => $query->where('entity_code', $entity)->select('id', 'name'),
        ])->orderByDesc('detected_at')->orderByDesc('id')->paginate(25)->appends($filters);
        $personIds = $changes->getCollection()->where('syncRun.dataset', SigaDataset::Employees->value)
            ->pluck('source_reference.person_source_id')->filter()->unique();
        $employees = $personIds->isEmpty() ? collect() : PayrollEmployee::query()
            ->where('entity_code', $entity)->whereIn('source_person_id', $personIds)
            ->get(['source_person_id', 'name', 'positions'])->keyBy('source_person_id');

        $changes->through(function (PayrollChange $change) use ($employees): array {
            $reference = $change->source_reference ?? [];
            $dataset = $change->syncRun->dataset;
            $employee = match (true) {
                $dataset === SigaDataset::Employees->value => $employees->get($reference['person_source_id'] ?? ''),
                $dataset === SigaDataset::Receipts->value && str_starts_with($change->code, 'receipt_') => $change->employee,
                default => null,
            };
            $positions = [];
            if ($change->code === 'employee_primary_position_ambiguous' && $employee !== null) {
                $originalId = $employee->originalPrimaryPosition()['position_source_id'] ?? null;
                $positions = array_map(fn (array $position): array => Arr::only($position, [
                    'position_source_id', 'position_code', 'job_title', 'organizational_unit_name', 'first_assignment_date', 'first_assignment_position_code',
                ]) + ['is_original' => $originalId !== null && ($position['position_source_id'] ?? null) === $originalId], $employee->primaryPositions());
            }

            return [
                'id' => $change->id,
                'runId' => $change->sync_run_id,
                'dataset' => $dataset,
                'code' => $change->code,
                'reason' => $change->code === 'sync_failed' ? ($change->source_reference['reason'] ?? null) : null,
                'reference' => Arr::only($reference, ['person_source_id', 'receipt_source_id', 'tax_year']),
                'employeeName' => $employee?->name,
                'receiptContext' => $dataset === SigaDataset::Receipts->value && str_starts_with($change->code, 'receipt_') && isset($reference['receipt_context'])
                    ? SigaRows::receiptContext($reference['receipt_context'])
                    : null,
                'primaryPositions' => $positions,
                'detectedAt' => $change->detected_at->toIso8601String(),
                'resolvedAt' => $change->resolved_at?->toIso8601String(),
            ];
        });

        return Inertia::render('system/payroll-sync/incidents', [
            'incidents' => $changes,
            'filters' => $filters,
            'summary' => [
                'open' => (clone $scope)->whereNull('resolved_at')->count(),
                'causes' => (new PayrollChange)->getConnection()->query()->fromSub($causes->toBase(), 'causes')->count(),
                'lastApplied' => $lastApplied?->finished_at?->toIso8601String(),
                'lastAppliedDataset' => $lastApplied?->dataset,
                'hasIncidents' => $changes->total() > 0 || PayrollChange::query()->where('kind', 'incident')
                    ->whereHas('syncRun', fn ($query) => $query->where('entity_code', $entity))->exists(),
            ],
            'canRun' => $request->user()->can('payroll.sync.run'),
        ]);
    }

    public function store(StartPayrollSyncRequest $request, SigaSync $sync): RedirectResponse
    {
        $selection = $request->validated('dataset');
        $operation = $sync->request($selection === 'all' ? null : SigaDataset::from($selection), $request->user()->id);

        return to_route('system.payroll-sync.index', ['operation' => $operation]);
    }
}
