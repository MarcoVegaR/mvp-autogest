<?php

namespace App\Console\Commands;

use App\Enums\SigaDataset;
use App\Models\PayrollSyncRun;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

#[Signature('siga:monitor')]
#[Description('Detecta cargas SIGA fallidas, pendientes o que no iniciaron.')]
class MonitorSigaSync extends Command
{
    public function handle(): int
    {
        $threshold = config('siga.sync_max_staleness_minutes');
        if (! is_int($threshold) || $threshold < 1) {
            Log::critical('Alerta operativa SIGA: falta configurar el umbral de desfase.', [
                'event' => 'siga_sync_monitor_configuration_missing',
            ]);
            $this->error('Configure SIGA_SYNC_MAX_STALENESS_MINUTES antes de habilitar el monitoreo SIGA.');

            return self::FAILURE;
        }

        $cutoff = now()->subMinutes($threshold);
        $alerts = 0;
        $rows = [];

        foreach (SigaDataset::cases() as $dataset) {
            if (! in_array($dataset->value, config('siga.enabled_datasets'), true)) {
                continue;
            }

            $latestScheduled = PayrollSyncRun::query()
                ->where('entity_code', config('siga.entity'))
                ->where('dataset', $dataset->value)
                ->where('scope->trigger', 'scheduled')
                ->latest('id')
                ->first();
            $lastApplied = PayrollSyncRun::latestApplied(config('siga.entity'), $dataset->value)
                ->first(['finished_at']);
            $pendingCount = $latestScheduled === null
                ? 0
                : PayrollSyncRun::query()
                    ->where('operation_id', $latestScheduled->operation_id)
                    ->where('status', 'pending')
                    ->count();
            $stale = $lastApplied?->finished_at === null || $lastApplied->finished_at->lt($cutoff);
            $didNotStart = $latestScheduled === null || $latestScheduled->created_at->lt($cutoff);
            $failed = $latestScheduled?->status === 'failed';
            $alert = $stale || $didNotStart || $failed || $pendingCount > 0;
            $rows[] = [
                $dataset->value,
                $lastApplied?->finished_at?->toIso8601String() ?? 'sin carga válida',
                $latestScheduled?->status ?? 'sin ejecución programada',
                $pendingCount,
                $alert ? 'ALERTA' : 'OK',
            ];

            if ($alert) {
                $alerts++;
                Log::warning('Alerta operativa de sincronización SIGA.', [
                    'event' => 'siga_sync_monitor_alert',
                    'dataset' => $dataset->value,
                    'last_applied_at' => $lastApplied?->finished_at?->toIso8601String(),
                    'scheduled_run_at' => $latestScheduled?->created_at?->toIso8601String(),
                    'scheduled_status' => $latestScheduled?->status,
                    'failure_code' => $latestScheduled?->failure_code,
                    'pending_count' => $pendingCount,
                    'staleness_threshold_minutes' => $threshold,
                    'scheduled_run_missing_or_stale' => $didNotStart,
                    'last_applied_stale' => $stale,
                ]);
            }
        }

        $this->table(['Conjunto', 'Última carga válida', 'Último intento diario', 'Pendientes', 'Estado'], $rows);

        return $alerts === 0 ? self::SUCCESS : self::FAILURE;
    }
}
