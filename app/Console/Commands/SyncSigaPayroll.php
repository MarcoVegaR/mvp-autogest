<?php

namespace App\Console\Commands;

use App\Services\Payroll\SigaSync;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('siga:sync')]
#[Description('Ejecuta la carga programada de los conjuntos habilitados de SIGA.')]
class SyncSigaPayroll extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(SigaSync $sync): int
    {
        $runs = $sync->run($sync->request(null, trigger: 'scheduled'));
        $this->table(['Conjunto', 'Resultado', 'Motivo', 'Pendientes'], $runs->map(fn ($run): array => [
            $run->dataset, $run->status, $run->failure_code, $run->counts['pending'] ?? 0,
        ]));

        return $runs->contains(fn ($run): bool => in_array($run->status, ['pending', 'failed'], true)
            || ($run->counts['pending'] ?? 0) > 0) ? self::FAILURE : self::SUCCESS;
    }
}
