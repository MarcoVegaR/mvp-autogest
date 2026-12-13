<?php

use App\Enums\SigaDataset;
use App\Exceptions\SigaConnectionException;
use App\Services\SigaConnection;
use App\Support\SigaContract;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\PostgresConnection;
use Illuminate\Support\Facades\Log;

beforeEach(function (): void {
    config([
        'database.connections.siga.host' => 'siga.example.test',
        'database.connections.siga.port' => 5432,
        'database.connections.siga.database' => 'siga_fixture',
        'database.connections.siga.username' => 'siga_reader',
        'database.connections.siga.password' => 'fixture-only',
        'database.connections.siga.sslmode' => 'verify-full',
        'siga.schema' => 'source',
        'siga.query_timeout_ms' => 1250,
        'siga.enabled_datasets' => ['employees', 'receipts'],
        'siga.views' => [
            'employees' => 'autogest_empleados',
            'receipts' => 'autogest_recibos_enc',
            'receipt_items' => 'autogest_recibos_det',
            'payroll_runs' => 'autogest_nominas_estado',
            'arc_annual' => 'autogest_arc_anual',
            'arc_monthly' => 'autogest_arc_mensual',
        ],
    ]);
});

function mockSigaDatabase(PostgresConnection $source): SigaConnection
{
    $database = Mockery::mock(DatabaseManager::class);
    $database->expects('connection')->with('siga')->andReturn($source);
    $database->expects('purge')->with('siga');

    return new SigaConnection($database);
}

function mockSigaSnapshot(string $databaseName = 'siga_fixture'): PostgresConnection
{
    $source = Mockery::mock(PostgresConnection::class)->makePartial();
    $source->useDefaultQueryGrammar();
    $source->useDefaultPostProcessor();
    $source->expects('transaction')->andReturnUsing(fn (Closure $read): array => $read());
    $source->expects('statement')->with('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY')->andReturnTrue();
    $source->expects('selectOne')->with('SELECT set_config(?, ?, true)', ['statement_timeout', '1250'])->andReturn(new stdClass);
    $source->expects('selectOne')->with(Mockery::pattern('/current_database\(\) AS database_name/'))->andReturn((object) [
        'database_name' => $databaseName,
        'role_name' => 'siga_reader',
        'privileged' => false,
    ]);

    return $source;
}

/**
 * @param  array<string, string>|null  $columns
 */
function expectSigaProjection(PostgresConnection $source, string $key, ?array $columns = null): void
{
    $view = config("siga.views.{$key}");
    $columnTypes = $columns ?? SigaContract::columns($key);
    $metadata = [];
    foreach ($columnTypes as $column => $type) {
        $metadata[] = (object) ['column_name' => $column, 'column_type' => $type];
    }

    $source->expects('select')->with(Mockery::pattern('/JOIN pg_attribute a/'), ['source', $view])->andReturn($metadata);
}

it('skips a disabled dataset without opening a connection', function (): void {
    $database = Mockery::mock(DatabaseManager::class);
    $database->shouldNotReceive('connection', 'purge');

    expect((new SigaConnection($database))->read(SigaDataset::Arc, fn (): array => throw new LogicException('Must be skipped')))
        ->toBeNull();
});

it('rejects missing connection settings before touching PostgreSQL', function (): void {
    config(['database.connections.siga.database' => null]);
    $database = Mockery::mock(DatabaseManager::class);
    $database->shouldNotReceive('connection', 'purge');

    expect(fn () => (new SigaConnection($database))->read(SigaDataset::Employees, fn (): array => []))
        ->toThrow(SigaConnectionException::class, 'Falta configuración explícita');
});

it('limits the active snapshot to the approved receipt views and accepts empty results', function (): void {
    config(['siga.views.receipt_items' => 'detalle_v1']);
    $source = mockSigaSnapshot();
    expectSigaProjection($source, 'receipts');
    expectSigaProjection($source, 'receipt_items');
    expectSigaProjection($source, 'payroll_runs');

    foreach (['autogest_recibos_enc', 'detalle_v1', 'autogest_nominas_estado'] as $view) {
        $source->expects('select')
            ->with(Mockery::pattern('/from "source"\."'.$view.'" where "entity_code" = \? limit 0$/'), ['0000000001'], true, [])
            ->andReturn([]);
    }

    $source->expects('selectOne')->with(
        Mockery::pattern('/has_database_privilege/'),
        ['source', 'autogest_empleados', 'autogest_recibos_enc', 'detalle_v1', 'autogest_nominas_estado', 'autogest_arc_anual', 'autogest_arc_mensual'],
    )->andReturn((object) ['excess' => false]);
    $source->expects('select')
        ->with(Mockery::pattern('/from "source"\."detalle_v1" where "entity_code" = \?$/'), ['0000000001'], true, [])
        ->andReturn([]);

    $result = mockSigaDatabase($source)->read(SigaDataset::Receipts, function (array $views): array {
        expect(array_keys($views))->toBe(['receipts', 'receipt_items', 'payroll_runs']);

        return ['items' => $views['receipt_items']->get()->all()];
    });

    expect($result)->toBe(['items' => []]);
});

it('rejects an incompatible identifier type without passing a view to the consumer', function (): void {
    $source = mockSigaSnapshot();
    expectSigaProjection($source, 'employees', [...SigaContract::columns('employees'), 'national_id' => 'int4']);

    expect(fn () => mockSigaDatabase($source)->read(SigaDataset::Employees, fn (): array => throw new LogicException('Must not read')))
        ->toThrow(SigaConnectionException::class, 'no coinciden con el contrato');
});

it('distinguishes a mismatched destination from an incompatible view', function (): void {
    $source = mockSigaSnapshot('otra_base');

    expect(fn () => mockSigaDatabase($source)->read(SigaDataset::Employees, fn (): array => []))
        ->toThrow(SigaConnectionException::class, 'no existe o no coincide');
});

it('classifies database failures without returning SQL, credentials, or source data', function (
    string $state,
    string $databaseMessage,
    string $reason,
): void {
    $databaseError = new PDOException("$databaseMessage; password=secret-fixture; id=private-fixture");
    $databaseError->errorInfo = [$state, 7, $databaseMessage];
    $source = Mockery::mock(PostgresConnection::class);
    $source->expects('transaction')->andThrow($databaseError);
    Log::spy();

    try {
        mockSigaDatabase($source)->read(SigaDataset::Employees, fn (): array => []);
        test()->fail('Expected a safe connector exception.');
    } catch (SigaConnectionException $exception) {
        expect($exception->reason)->toBe($reason)
            ->and($exception->sqlState)->toBe($state)
            ->and($exception->getPrevious())->toBeNull()
            ->and($exception->getMessage())->not->toContain('secret-fixture', 'private-fixture');
    }

    Log::shouldHaveReceived('warning')->with('Lectura SIGA rechazada.', [
        'dataset' => 'employees', 'reason' => $reason, 'view' => null, 'sql_state' => $state,
    ])->once();
})->with([
    'unavailable' => ['08006', 'connection refused', 'unavailable'],
    'missing database' => ['08006', 'database "bad" does not exist', 'destination'],
    'authentication' => ['08006', 'password authentication failed', 'authentication'],
    'permission' => ['42501', 'permission denied', 'permissions'],
    'timeout' => ['57014', 'canceling statement due to statement timeout', 'query_timeout'],
]);

it('reports a disabled set as omitted in the diagnostic command', function (): void {
    $this->artisan('siga:check arc')
        ->expectsOutput('arc: omitido (deshabilitado).')
        ->assertSuccessful();
});
