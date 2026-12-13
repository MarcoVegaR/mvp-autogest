<?php

namespace App\Console\Commands;

use App\Enums\SigaDataset;
use App\Exceptions\SigaConnectionException;
use App\Services\SigaConnection;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('siga:check {dataset? : employees, receipts o arc}')]
#[Description('Comprueba el destino, permisos y contrato de las vistas de SIGA sin importar datos.')]
class CheckSigaConnection extends Command
{
    public function handle(SigaConnection $connection): int
    {
        $name = $this->argument('dataset');
        $dataset = $name === null ? null : SigaDataset::tryFrom($name);
        if ($name !== null && $dataset === null) {
            $this->error('Conjunto desconocido. Use employees, receipts o arc.');

            return self::INVALID;
        }

        $exit = self::SUCCESS;
        foreach ($dataset === null ? SigaDataset::cases() : [$dataset] as $item) {
            try {
                $result = $connection->read($item, static fn (): array => []);
                $this->info($item->value.($result === null ? ': omitido (deshabilitado).' : ': contrato SIGA v1 verificado.'));
            } catch (SigaConnectionException $exception) {
                $view = $exception->view === null ? '' : " ({$exception->view})";
                $this->error("{$item->value}: [{$exception->reason}] {$exception->getMessage()}{$view}");
                $exit = self::FAILURE;
            }
        }

        return $exit;
    }
}
