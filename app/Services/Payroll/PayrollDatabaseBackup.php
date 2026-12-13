<?php

namespace App\Services\Payroll;

use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class PayrollDatabaseBackup
{
    public function __construct(private readonly DatabaseManager $database) {}

    /**
     * @return array{reference: string, cutoff_at: string, validated_at: string, size_bytes: int}
     */
    public function create(): array
    {
        $connection = $this->database->connection();
        $database = $connection->getConfig();
        $directory = config('siga.backup.directory');
        $dumpBinary = config('siga.backup.pg_dump');
        $restoreBinary = config('siga.backup.pg_restore');

        if ($connection->getDriverName() !== 'pgsql'
            || ! is_string($database['database'] ?? null)
            || ! is_string($database['host'] ?? null)
            || ! is_string($database['username'] ?? null)
            || ! is_string($directory) || trim($directory) === ''
            || ! is_string($dumpBinary) || trim($dumpBinary) === ''
            || ! is_string($restoreBinary) || trim($restoreBinary) === ''
            || config('siga.backup.timeout_seconds') < 1
            || config('siga.backup.connect_timeout_seconds') < 1) {
            throw new RuntimeException('backup_configuration');
        }

        $reference = now()->format('Ymd_His').'_'.Str::uuid().'.dump';
        $path = rtrim($directory, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$reference;
        $cutoffAt = now()->toIso8601String();
        $environment = [
            'PGHOST' => $database['host'],
            'PGPORT' => (string) ($database['port'] ?? 5432),
            'PGDATABASE' => $database['database'],
            'PGUSER' => $database['username'],
            'PGPASSWORD' => (string) ($database['password'] ?? ''),
            'PGSSLMODE' => (string) ($database['sslmode'] ?? 'prefer'),
            'PGSSLROOTCERT' => $database['sslrootcert'] ?? false,
            'PGSSLCERT' => $database['sslcert'] ?? false,
            'PGSSLKEY' => $database['sslkey'] ?? false,
            'PGCONNECT_TIMEOUT' => (string) config('siga.backup.connect_timeout_seconds'),
            'PGSERVICE' => false,
            'PGSERVICEFILE' => false,
            'PGPASSFILE' => false,
        ];

        try {
            File::ensureDirectoryExists($directory, 0700);
            if (! File::chmod($directory, 0700)) {
                throw new RuntimeException('backup_permissions_failed');
            }

            $dump = Process::env($environment)
                ->timeout((int) config('siga.backup.timeout_seconds'))
                ->run([$dumpBinary, '--format=custom', '--no-password', '--file', $path, '--dbname', $database['database']]);

            if (! $dump->successful() || ! is_file($path) || ($size = filesize($path)) === false || $size < 1) {
                throw new RuntimeException('backup_dump_failed');
            }

            if (! File::chmod($path, 0600)) {
                throw new RuntimeException('backup_permissions_failed');
            }
            $validation = Process::env($environment)
                ->timeout((int) config('siga.backup.timeout_seconds'))
                ->run([$restoreBinary, '--list', '--file', '/dev/null', $path]);

            if (! $validation->successful()) {
                throw new RuntimeException('backup_validation_failed');
            }

            return [
                'reference' => $reference,
                'cutoff_at' => $cutoffAt,
                'validated_at' => now()->toIso8601String(),
                'size_bytes' => $size,
            ];
        } catch (Throwable $exception) {
            File::delete($path);

            if ($exception instanceof RuntimeException
                && in_array($exception->getMessage(), [
                    'backup_configuration', 'backup_dump_failed', 'backup_permissions_failed', 'backup_validation_failed',
                ], true)) {
                throw $exception;
            }

            throw new RuntimeException('backup_failed', previous: $exception);
        }
    }
}
