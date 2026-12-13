<?php

namespace App\Services\Payroll;

use App\Enums\SigaDataset;
use App\Exceptions\SigaConnectionException;
use App\Jobs\RunSigaSync;
use App\Models\PayrollSyncRun;
use App\Services\SigaConnection;
use Closure;
use DomainException;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PDOException;
use RuntimeException;
use Throwable;

final class SigaSync
{
    public function __construct(
        private readonly SigaConnection $source,
        private readonly SigaPayrollImport $employees,
        private readonly SigaDocumentImport $documents,
        private readonly PayrollDatabaseBackup $backup,
    ) {}

    public function request(?SigaDataset $dataset, ?int $actor = null, string $trigger = 'manual'): string
    {
        $operation = (string) Str::uuid();
        $create = function (bool $overlap) use ($operation, $dataset, $actor, $trigger): void {
            $this->connection()->transaction(function () use ($operation, $dataset, $actor, $trigger, $overlap): void {
                foreach ($dataset === null ? SigaDataset::cases() : [$dataset] as $step) {
                    $reason = match (true) {
                        ! $this->source->isEnabled($step) => 'disabled',
                        $overlap => 'overlap',
                        default => null,
                    };
                    PayrollSyncRun::query()->create([
                        'entity_code' => config('siga.entity'),
                        'dataset' => $step->value,
                        'status' => $reason === null ? 'pending' : 'skipped',
                        'contract_version' => 'v1',
                        'operation_id' => $operation,
                        'requested_by' => $actor,
                        'finished_at' => $reason === null ? null : now(),
                        'scope' => ['trigger' => $trigger, 'selection' => $dataset?->value ?? 'all'],
                        'failure_code' => $reason,
                    ]);
                }
                if ($actor !== null && $this->waiting($operation)->exists()) {
                    RunSigaSync::dispatch($operation);
                }
            });
        };
        $this->withLock(fn () => $create(false), fn () => $create(true));

        return $operation;
    }

    /** @return Collection<int, PayrollSyncRun> */
    public function run(string $operation): Collection
    {
        if ($this->waiting($operation)->doesntExist()) {
            return PayrollSyncRun::query()->where('operation_id', $operation)->orderBy('id')->get();
        }
        $this->withLock(function () use ($operation): void {
            $this->recoverInterrupted();
            $steps = $this->waiting($operation)->orderBy('id')->get();
            if ($steps->isEmpty()) {
                return;
            }

            try {
                $backup = $this->backup->create();
            } catch (Throwable $exception) {
                $failureCode = in_array($exception->getMessage(), [
                    'backup_configuration', 'backup_dump_failed', 'backup_permissions_failed', 'backup_validation_failed',
                ], true) ? $exception->getMessage() : 'backup_failed';

                foreach ($steps as $run) {
                    $this->fail($run, $failureCode, $exception::class);
                }

                return;
            }

            foreach ($steps as $run) {
                $run->update([
                    'scope' => $run->scope + [
                        'backup' => [
                            'reference' => $backup['reference'],
                            'cutoff_at' => $backup['cutoff_at'],
                            'validated_at' => $backup['validated_at'],
                            'size_bytes' => $backup['size_bytes'],
                        ],
                    ],
                ]);
            }

            $roster = PayrollSyncRun::latestApplied(config('siga.entity'), SigaDataset::Employees->value)->first();
            foreach ($steps as $run) {
                $dataset = SigaDataset::from($run->dataset);
                if (! $this->source->isEnabled($dataset)) {
                    $run->update(['status' => 'skipped', 'failure_code' => 'disabled', 'finished_at' => now()]);

                    continue;
                }
                if ($dataset !== SigaDataset::Employees && $roster === null) {
                    $run->update(['failure_code' => 'employees_required', 'finished_at' => now()]);

                    continue;
                }
                $this->apply($run, $dataset, $roster);
                if ($dataset === SigaDataset::Employees) {
                    $roster = $run->status === 'applied' ? $run : null;
                }
            }
        }, function () use ($operation): void {
            $this->waiting($operation)->update(['status' => 'skipped', 'failure_code' => 'overlap', 'finished_at' => now()]);
        });

        return PayrollSyncRun::query()->where('operation_id', $operation)->orderBy('id')->get();
    }

    public function queueFailed(string $operation): void
    {
        $this->withLock(function () use ($operation): void {
            $this->recoverInterrupted();
            foreach ($this->waiting($operation)->get() as $run) {
                $this->fail($run, 'worker_interrupted');
            }
        }, fn () => null);
    }

    private function apply(PayrollSyncRun $run, SigaDataset $dataset, ?PayrollSyncRun $roster): void
    {
        $run->update(['status' => 'running', 'started_at' => now()]);
        try {
            $this->connection()->transaction(function () use ($run, $dataset, $roster): void {
                $changes = new SyncChanges($run);
                $scope = $this->source->read($dataset, function (array $views) use ($run, $dataset, $roster, $changes): array {
                    try {
                        if ($dataset === SigaDataset::Employees) {
                            return $this->employees->employees($run, $changes, SigaRows::read($views['employees'], 'employees'));
                        }
                        $scope = $this->documents->apply($run, $changes, $roster, $views);
                    } catch (PDOException $exception) {
                        throw new RuntimeException('local_application_failed', previous: $exception);
                    }

                    return $scope ?? [];
                });
                if ($scope !== null) {
                    $changes->observe('operation-failure', [], null);
                }
                $run->update([
                    'status' => $scope === null ? 'skipped' : 'applied',
                    'failure_code' => $scope === null ? 'disabled' : null,
                    'counts' => $changes->counts,
                    'scope' => $run->scope + ($scope ?? []),
                    'finished_at' => now(),
                ]);
            });
        } catch (Throwable $exception) {
            $code = match (true) {
                $exception instanceof SigaConnectionException => 'siga_'.$exception->reason,
                $exception instanceof DomainException => $exception->getMessage(),
                default => 'local_application_failed',
            };
            $this->fail($run->refresh(), $code, $exception::class);
        }
    }

    private function fail(PayrollSyncRun $run, string $code, ?string $exception = null): void
    {
        $last = PayrollSyncRun::latestApplied($run->entity_code, $run->dataset)->first(['id']);
        $this->connection()->transaction(function () use ($run, $code, $last): void {
            $run->update(['status' => 'failed', 'failure_code' => $code, 'finished_at' => now()]);
            (new SyncChanges($run))->observe('operation-failure', [
                'dataset' => $run->dataset, 'reason' => $code, 'last_applied_run_id' => $last?->id,
            ], 'sync_failed');
        });
        Log::warning('No se aplicó la sincronización SIGA.', [
            'run_id' => $run->id, 'dataset' => $run->dataset, 'reason' => $code,
            'last_applied_run_id' => $last?->id, 'exception' => $exception,
        ]);
    }

    private function recoverInterrupted(): void
    {
        $interrupted = PayrollSyncRun::query()->where('entity_code', config('siga.entity'))->where('status', 'running')->get();
        foreach ($interrupted as $run) {
            $this->fail($run, 'worker_interrupted');
            if ($run->operation_id !== null) {
                $this->waiting($run->operation_id)->update([
                    'failure_code' => $run->dataset === SigaDataset::Employees->value ? 'employees_required' : 'operation_interrupted',
                    'finished_at' => now(),
                ]);
            }
        }
    }

    private function waiting(string $operation): Builder
    {
        return PayrollSyncRun::query()->where('operation_id', $operation)->where('status', 'pending')->whereNull('finished_at');
    }

    private function connection(): Connection
    {
        return (new PayrollSyncRun)->getConnection();
    }

    private function withLock(Closure $acquired, Closure $busy): void
    {
        $connection = $this->connection();
        if ($connection->getDriverName() !== 'pgsql') {
            $lock = Cache::lock('payroll-siga-sync', 3600);
            if (! $lock->get()) {
                $busy();

                return;
            }
            try {
                $acquired();
            } finally {
                $lock->release();
            }

            return;
        }

        $key = ['autogest:payroll:siga:'.config('siga.entity')];
        if (! $connection->selectOne('SELECT pg_try_advisory_lock(hashtextextended(?, 0)) AS acquired', $key, false)->acquired) {
            $busy();

            return;
        }
        try {
            $acquired();
        } finally {
            $connection->selectOne('SELECT pg_advisory_unlock(hashtextextended(?, 0))', $key, false);
        }
    }
}
