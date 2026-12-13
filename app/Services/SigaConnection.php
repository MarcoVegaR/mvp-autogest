<?php

namespace App\Services;

use App\Enums\SigaDataset;
use App\Exceptions\SigaConnectionException;
use App\Support\SigaContract;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Log;
use PDO;
use PDOException;

final class SigaConnection
{
    public function __construct(private readonly DatabaseManager $database) {}

    public function isEnabled(SigaDataset $dataset): bool
    {
        return in_array($dataset->value, config('siga.enabled_datasets'), true);
    }

    /**
     * Materialize the results inside the callback so all views use the same snapshot.
     * A null result means the dataset was disabled and no connection was opened.
     *
     * @template TResult of array
     *
     * @param  Closure(array<string, Builder>): TResult  $read
     * @return TResult|null
     */
    public function read(SigaDataset $dataset, Closure $read): ?array
    {
        if (! $this->isEnabled($dataset)) {
            return null;
        }

        $view = null;
        try {
            $this->validateConfiguration($dataset);

            try {
                $connection = $this->database->connection('siga');

                return $connection->transaction(function () use ($connection, $dataset, $read, &$view): array {
                    $connection->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
                    $connection->selectOne('SELECT set_config(?, ?, true)', [
                        'statement_timeout', (string) config('siga.query_timeout_ms'),
                    ]);

                    $this->validateDestination($connection);

                    $views = [];
                    foreach ($dataset->views() as $view) {
                        $views[$view] = $this->validatedView($connection, $view);
                    }

                    $view = null;
                    $this->validatePrivileges($connection);

                    return $read($views);
                });
            } catch (PDOException $exception) {
                throw SigaConnectionException::fromDatabase($exception, $view);
            } finally {
                $this->database->purge('siga');
            }
        } catch (SigaConnectionException $exception) {
            Log::warning('Lectura SIGA rechazada.', [
                'dataset' => $dataset->value,
                'reason' => $exception->reason,
                'view' => $exception->view,
                'sql_state' => $exception->sqlState,
            ]);

            throw $exception;
        }
    }

    private function validateConfiguration(SigaDataset $dataset): void
    {
        $config = config('database.connections.siga');
        foreach (['host', 'database', 'username', 'password'] as $name) {
            if (! is_string($config[$name] ?? null) || trim($config[$name]) === '') {
                throw new SigaConnectionException('configuration');
            }
        }

        $port = filter_var($config['port'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        if ($port === false
            || ($config['options'][PDO::ATTR_TIMEOUT] ?? 0) < 1
            || config('siga.query_timeout_ms') < 1
            || config('siga.query_timeout_ms') > 2147483647
            || ! in_array($config['sslmode'] ?? null, ['disable', 'allow', 'prefer', 'require', 'verify-ca', 'verify-full'], true)
            || ! $this->isIdentifier(config('siga.schema'))) {
            throw new SigaConnectionException('configuration');
        }

        foreach ($dataset->views() as $view) {
            if (! $this->isIdentifier(config("siga.views.{$view}"))) {
                throw new SigaConnectionException('configuration', $view);
            }
        }
    }

    private function validateDestination(Connection $connection): void
    {
        $session = $connection->selectOne(<<<'SQL'
            SELECT current_database() AS database_name, current_user AS role_name,
                r.rolsuper OR r.rolcreatedb OR r.rolcreaterole OR r.rolreplication OR r.rolbypassrls
                    OR EXISTS (SELECT FROM pg_auth_members m WHERE m.member = r.oid) AS privileged
            FROM pg_roles r WHERE r.rolname = current_user
            SQL);

        if ($session->database_name !== config('database.connections.siga.database')) {
            throw new SigaConnectionException('destination');
        }

        if ($session->role_name !== config('database.connections.siga.username') || $session->privileged) {
            throw new SigaConnectionException('permissions');
        }
    }

    private function validatePrivileges(Connection $connection): void
    {
        $allowedViews = array_values(array_filter(config('siga.views'), $this->isIdentifier(...)));
        $placeholders = implode(', ', array_fill(0, count($allowedViews), '?'));
        $privileges = $connection->selectOne(<<<SQL
            SELECT
                has_database_privilege(current_database(), 'CREATE')
                OR EXISTS (SELECT FROM pg_namespace n WHERE has_schema_privilege(n.oid, 'CREATE'))
                OR EXISTS (
                    SELECT FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
                    WHERE n.nspname NOT IN ('pg_catalog', 'information_schema', 'pg_toast')
                        AND n.nspname NOT LIKE 'pg_temp_%' AND n.nspname NOT LIKE 'pg_toast_temp_%'
                        AND c.relkind IN ('r', 'p', 'v', 'm', 'f')
                        AND (
                            has_table_privilege(c.oid, 'INSERT,UPDATE,DELETE,TRUNCATE,REFERENCES,TRIGGER')
                            OR has_any_column_privilege(c.oid, 'INSERT,UPDATE,REFERENCES')
                            OR (
                                has_any_column_privilege(c.oid, 'SELECT')
                                AND NOT (c.relkind = 'v' AND n.nspname = ? AND c.relname IN ({$placeholders}))
                            )
                        )
                ) AS excess
            SQL, [config('siga.schema'), ...$allowedViews]);

        if ($privileges->excess) {
            throw new SigaConnectionException('permissions');
        }
    }

    private function validatedView(Connection $connection, string $view): Builder
    {
        $schema = config('siga.schema');
        $name = config("siga.views.{$view}");
        $columns = $connection->select(<<<'SQL'
            SELECT a.attname AS column_name, t.typname AS column_type
            FROM pg_namespace n
            JOIN pg_class c ON c.relnamespace = n.oid
            JOIN pg_attribute a ON a.attrelid = c.oid
            JOIN pg_type t ON t.oid = a.atttypid
            WHERE n.nspname = ? AND c.relname = ? AND c.relkind = 'v' AND a.attnum > 0 AND NOT a.attisdropped
            SQL, [$schema, $name]);
        $expected = SigaContract::columns($view);
        $actual = array_column($columns, 'column_type', 'column_name');
        if (array_diff_assoc($expected, $actual) !== []) {
            throw new SigaConnectionException('contract', $view);
        }

        $query = $connection->table("{$schema}.{$name}")
            ->select(array_keys($expected))
            ->where('entity_code', config('siga.entity'));
        (clone $query)->limit(0)->get();

        return $query;
    }

    private function isIdentifier(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-zA-Z_][a-zA-Z0-9_]{0,62}$/D', $value) === 1;
    }
}
