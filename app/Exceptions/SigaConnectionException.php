<?php

namespace App\Exceptions;

use PDOException;
use RuntimeException;

final class SigaConnectionException extends RuntimeException
{
    public function __construct(
        public readonly string $reason,
        public readonly ?string $view = null,
        public readonly ?string $sqlState = null,
    ) {
        parent::__construct(match ($reason) {
            'configuration' => 'Falta configuración explícita de SIGA o algún parámetro no es válido.',
            'destination' => 'El destino configurado de SIGA no existe o no coincide con la conexión.',
            'authentication' => 'SIGA no pudo autenticar la cuenta técnica.',
            'permissions' => 'Los permisos de la cuenta técnica no coinciden con el acceso de solo lectura autorizado.',
            'contract' => 'La vista SIGA o sus columnas no coinciden con el contrato v1.',
            'query_timeout' => 'La consulta SIGA excedió el tiempo límite o fue cancelada.',
            'unavailable' => 'No se pudo establecer o mantener la conexión a SIGA.',
            default => 'SIGA no pudo completar la lectura.',
        });
    }

    public static function fromDatabase(PDOException $exception, ?string $view): self
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
        $message = strtolower($exception->getPrevious()?->getMessage() ?? $exception->getMessage());

        $reason = match (true) {
            $sqlState === '57014' => 'query_timeout',
            $sqlState === '3D000', preg_match('/database .+ does not exist/', $message) === 1 => 'destination',
            str_starts_with($sqlState, '28'), str_contains($message, 'authentication failed'),
            str_contains($message, 'no pg_hba.conf entry'), str_contains($message, 'no password supplied') => 'authentication',
            in_array($sqlState, ['42501', '25006'], true) => 'permissions',
            in_array($sqlState, ['42P01', '42703', '42804', '3F000'], true) => 'contract',
            str_starts_with($sqlState, '08'), $sqlState === '57P01' => 'unavailable',
            default => 'query_failed',
        };

        return new self($reason, $view, preg_match('/^[0-9A-Z]{5}$/D', $sqlState) === 1 ? $sqlState : null);
    }
}
