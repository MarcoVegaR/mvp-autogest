<?php

use App\Enums\SigaDataset;
use App\Jobs\RunSigaSync;
use App\Models\PayrollArcCertificate;
use App\Models\PayrollChange;
use App\Models\PayrollEmployee;
use App\Models\PayrollEmployeeLink;
use App\Models\PayrollHistoricalAdmission;
use App\Models\PayrollReceipt;
use App\Models\PayrollSyncRun;
use App\Models\User;
use App\Services\Payroll\PayrollDatabaseBackup;
use App\Services\Payroll\SigaSync;
use App\Services\SigaConnection;
use App\Support\SigaContract;
use Database\Seeders\PayrollSyncPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\PostgresConnection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config([
        'database.connections.siga.host' => 'siga.test',
        'database.connections.siga.port' => 5432,
        'database.connections.siga.database' => 'siga_fixture',
        'database.connections.siga.username' => 'siga_reader',
        'database.connections.siga.password' => 'test-fixture',
        'database.connections.siga.sslmode' => 'require',
        'siga.enabled_datasets' => ['employees', 'receipts', 'arc'],
    ]);
    $backup = Mockery::mock(PayrollDatabaseBackup::class);
    $backup->shouldReceive('create')->andReturnUsing(fn (): array => [
        'reference' => 'fixture-'.str()->uuid().'.dump',
        'cutoff_at' => now()->toIso8601String(),
        'validated_at' => now()->toIso8601String(),
        'size_bytes' => 1024,
    ]);
    app()->instance(PayrollDatabaseBackup::class, $backup);
});

function runSigaFixture(array $rows, ?SigaDataset $dataset = null, ?string $failingView = null): Collection
{
    $source = Mockery::mock(PostgresConnection::class)->makePartial();
    $source->useDefaultQueryGrammar();
    $source->useDefaultPostProcessor();
    $source->shouldReceive('transaction')->andReturnUsing(fn (Closure $callback) => $callback());
    $source->shouldReceive('statement')->with(Mockery::pattern('/^(SET TRANSACTION|DECLARE|CLOSE)/'), Mockery::any())->andReturnTrue();
    $source->shouldReceive('statement')->with(Mockery::pattern('/^(SET TRANSACTION|CLOSE)/'))->andReturnTrue();
    $source->shouldReceive('selectOne')->with(Mockery::pattern('/^SELECT set_config/'), Mockery::any())->andReturn(new stdClass);
    $source->shouldReceive('selectOne')->with(Mockery::pattern('/current_database\(\) AS database_name/'))->andReturn((object) [
        'database_name' => 'siga_fixture', 'role_name' => 'siga_reader', 'privileged' => false,
    ]);
    $source->shouldReceive('selectOne')->with(Mockery::pattern('/has_database_privilege/'), Mockery::any())->andReturn((object) ['excess' => false]);

    foreach (['employees', 'receipts', 'receipt_items', 'payroll_runs', 'arc_report'] as $view) {
        $columns = [];
        foreach (SigaContract::columns($view) as $column => $type) {
            $columns[] = (object) ['column_name' => $column, 'column_type' => $type];
        }
        $source->shouldReceive('select')->with(Mockery::pattern('/JOIN pg_attribute a/'), [config('siga.schema'), config("siga.views.{$view}")])->andReturn($columns);
        $source->shouldReceive('select')->with("FETCH FORWARD 1000 FROM payroll_{$view}")->andReturnUsing(
            function () use (&$rows, $view, $failingView): array {
                if ($view === $failingView) {
                    $error = new PDOException('fixture read failed');
                    $error->errorInfo = ['57014'];
                    throw $error;
                }
                $result = $rows[$view] ?? [];
                $rows[$view] = [];

                return array_map(fn ($row) => (object) $row, $result);
            },
        );
    }
    $source->shouldReceive('select')->with(Mockery::pattern('/ limit 0$/'), ['0000000001'], true, [])->andReturn([]);
    $headers = collect($rows['receipts'] ?? []);
    $source->shouldReceive('select')->with(Mockery::pattern('/"receipt_source_id" in \(/'), Mockery::type('array'), true, [])
        ->andReturnUsing(fn ($sql, array $bindings) => $headers->whereInStrict('receipt_source_id', array_slice($bindings, 1))
            ->map(fn (array $row) => (object) $row)->values()->all());
    $manager = Mockery::mock(DatabaseManager::class);
    $manager->shouldReceive('connection')->with('siga')->andReturn($source);
    $manager->shouldReceive('purge')->with('siga');
    app()->instance(SigaConnection::class, new SigaConnection($manager));

    $sync = app(SigaSync::class);

    return $sync->run($sync->request($dataset))->keyBy('dataset');
}

function sigaPerson(string $person = 'employee1', string $national = '00123', string $status = 'AC'): array
{
    return ['entity_code' => '0000000001', 'person_source_id' => $person, 'national_id' => $national, 'name' => 'Persona',
        'employee_number' => null, 'employment_status' => $status, 'hire_date' => '2018-01-01', 'positions_json' => '[]'];
}

function sigaReceipt(string $id = 'receipt1', string $person = 'employee1', string $national = '00123', int $year = 2026): array
{
    $identity = ['entity_code' => '0000000001', 'receipt_source_id' => $id, 'payroll_source_id' => 'payroll1',
        'person_source_id' => $person, 'national_id' => $national, 'position_code' => '0001', 'exercise' => (string) $year,
        'payroll_code' => '1001', 'period' => '202601', 'payroll_status' => 3, 'item_count' => 1];

    return [
        $identity + ['period_start' => '2026-01-01', 'period_end' => '2026-01-15', 'total_assignments' => 10.12345,
            'total_deductions' => 1.01, 'total_employee_withholdings' => 2.0, 'total_employer_contributions' => null,
            'bank_account_masked' => '0001************2222', 'net_pay' => 7.11345]
            + array_fill_keys(array_keys(SigaContract::columns('receipts')), null),
        $identity + ['item_source_id' => 'line-'.$id, 'item_order' => 1, 'concept_code' => '01', 'concept_name' => 'Concepto',
            'concept_type' => 1, 'assignment_amount' => 10.12345, 'deduction_amount' => 1.01,
            'employee_withholding_amount' => 2.0, 'employer_contribution_amount' => null],
    ];
}

function sigaPayrollRun(int $status = 3, string $id = 'payroll1', int $receiptCount = 1): array
{
    return [
        'payroll_source_id' => $id,
        'entity_code' => '0000000001',
        'exercise' => '2026',
        'payroll_code' => '1001',
        'period' => '202601',
        'payroll_status' => $status,
        'receipt_count' => $receiptCount,
    ];
}

function sigaArc(string $national = '00123', string $person = 'employee1', int $year = 2026, string $payroll = '1001'): array
{
    return [
        'source_document_key' => "{$year}:{$payroll}:{$national}", 'entity_code' => '0000000001',
        'administrative_unit_code' => '0000001800', 'tax_year' => (string) $year,
        'source_exercise' => (string) $year, 'national_id' => $national, 'person_source_id' => $person,
        'beneficiary_name' => 'Persona', 'beneficiary_rif' => null, 'payroll_code' => $payroll,
        'payroll_name' => "Nómina {$payroll}", 'payment_month' => 1, 'month_name' => 'ENE',
        'listed_remuneration' => '10.12', 'income_tax_withheld' => '0.56',
        'annual_listed_remuneration' => '10.12', 'annual_income_tax_withheld' => '0.56',
        'withholding_rate_or_quantity' => '1', 'withholding_agent_name' => 'Alcaldía',
        'withholding_agent_rif' => null, 'withholding_agent_address' => null, 'withholding_agent_phone' => null,
        'withholding_agent_city' => null, 'withholding_agent_postal_code' => null, 'withholding_agent_state' => null,
        'authorized_official_name' => 'Firmante', 'authorized_official_national_id' => '00001',
        'authorized_official_rif' => null, 'signatory_title' => 'Directora', 'signatory_authority' => 'Decreto',
        'position_source_id' => '1', 'execution_unit_name' => 'Unidad', 'distribution_code' => '01',
        'work_location_name' => 'Sede', 'id_dp' => '01', 'id_uel' => '02', 'id_ue' => '03',
        'source_row_order' => 1,
    ];
}

it('defers first document loads and isolates paired read failures from other datasets', function (): void {
    foreach ([SigaDataset::Receipts, SigaDataset::Arc] as $dataset) {
        expect(runSigaFixture([], $dataset)->first()->failure_code)->toBe('employees_required');
    }
    [$receipt, $line] = sigaReceipt();
    $arcRow = sigaArc();
    $source = ['employees' => [sigaPerson()], 'receipts' => [$receipt], 'receipt_items' => [$line], 'arc_report' => [$arcRow]];
    $appliedRuns = runSigaFixture($source);
    expect($appliedRuns->pluck('status')->all())->toBe(['applied', 'applied', 'applied'])
        ->and($appliedRuns->every(fn (PayrollSyncRun $run): bool => isset($run->scope['backup']['reference'])))->toBeTrue();
    $receiptRun = PayrollSyncRun::latestApplied('0000000001', 'receipts')->first();
    $arcRun = PayrollSyncRun::latestApplied('0000000001', 'arc')->first();
    $failedReceipt = runSigaFixture($source, failingView: 'receipt_items');
    expect($failedReceipt->pluck('status')->all())->toBe(['applied', 'failed', 'applied'])
        ->and($failedReceipt['receipts']->failure_code)->toBe('siga_query_timeout')
        ->and(PayrollSyncRun::latestApplied('0000000001', 'receipts')->first()->id)->toBe($receiptRun->id);
    $failedArc = runSigaFixture($source, failingView: 'arc_report');
    expect($failedArc->pluck('status')->all())->toBe(['applied', 'applied', 'failed'])
        ->and(PayrollArcCertificate::first()->sync_run_id)->toBe($arcRun->id)
        ->and(PayrollReceipt::published()->first()->items()->first()->assignment_amount)->toBe(10.12345);

    $emptyEmployees = runSigaFixture([]);
    expect($emptyEmployees->pluck('status')->all())->toBe(['failed', 'pending', 'pending'])
        ->and($emptyEmployees['employees']->failure_code)->toBe('empty_employee_roster')
        ->and(PayrollEmployee::first()->presence_status)->toBe('observed');
});

it('imports authorized receipts from payroll code 1114 for permission-controlled transversal access', function (): void {
    [$receipt, $line] = sigaReceipt();
    $receipt['payroll_code'] = '1114';
    $receipt['payroll_name'] = 'NOMINA ESPECIAL DIRECTIVOS';
    $line['payroll_code'] = '1114';
    $source = [
        'employees' => [sigaPerson()],
        'receipts' => [$receipt],
        'receipt_items' => [$line],
    ];

    $runs = runSigaFixture($source);

    expect($runs['receipts']->status)->toBe('applied')
        ->and(PayrollReceipt::query()->published()->sole()->payroll_code)->toBe('1114');
});

it('imports status 2 receipts as internal-only and reports their payroll run in sync history', function (): void {
    [$header, $line] = sigaReceipt();
    $header['payroll_status'] = 2;
    $line['payroll_status'] = 2;

    $runs = runSigaFixture([
        'employees' => [sigaPerson()],
        'receipts' => [$header],
        'receipt_items' => [$line],
        'payroll_runs' => [sigaPayrollRun(status: 2)],
    ]);
    $receipt = PayrollReceipt::query()->sole();

    expect($runs['receipts']->status)->toBe('applied')
        ->and($receipt->source_status)->toBe(2)
        ->and($receipt->publication_status)->toBe('pending')
        ->and($receipt->items)->toHaveCount(1)
        ->and($runs['receipts']->scope['not_visible_to_workers'][0])->toMatchArray([
            'payroll_status' => 2,
            'receipt_count' => 1,
        ])
        ->and($runs['receipts']->counts['incidents'])->toBe(0);
});

it('hides previously authorized receipts and creates one incident when their payroll regresses to status 1', function (): void {
    [$header, $line] = sigaReceipt();
    runSigaFixture([
        'employees' => [sigaPerson()],
        'receipts' => [$header],
        'receipt_items' => [$line],
        'payroll_runs' => [sigaPayrollRun(status: 3)],
    ]);

    $regression = runSigaFixture([
        'receipts' => [],
        'receipt_items' => [],
        'payroll_runs' => [sigaPayrollRun(status: 1)],
    ], SigaDataset::Receipts)['receipts'];

    expect(PayrollReceipt::query()->sole()->fresh())
        ->source_status->toBe(1)
        ->publication_status->toBe('held')
        ->and($regression->changes()->where('kind', 'incident')->where('code', 'receipt_payroll_regressed')->count())->toBe(1)
        ->and($regression->counts['incidents'])->toBe(1);
});

it('records a validated local database backup before applying each SIGA operation', function (): void {
    $directory = sys_get_temp_dir().'/autogest-siga-'.str()->uuid();
    config([
        'database.connections.pgsql' => [
            'driver' => 'pgsql',
            'host' => 'database.test',
            'port' => 5432,
            'database' => 'autogest_test',
            'username' => 'autogest',
            'password' => 'hidden-test-password',
            'sslmode' => 'require',
        ],
        'siga.backup.directory' => $directory,
        'siga.backup.pg_dump' => 'pg_dump',
        'siga.backup.pg_restore' => 'pg_restore',
        'siga.backup.timeout_seconds' => 30,
        'siga.backup.connect_timeout_seconds' => 5,
    ]);
    $connection = Mockery::mock(Connection::class);
    $connection->shouldReceive('getDriverName')->andReturn('pgsql');
    $connection->shouldReceive('getConfig')->andReturn(config('database.connections.pgsql'));
    $databaseManager = Mockery::mock(DatabaseManager::class);
    $databaseManager->shouldReceive('connection')->once()->andReturn($connection);
    Process::fake(function (PendingProcess $process) {
        if ($process->command[0] === 'pg_dump') {
            file_put_contents($process->command[4], 'validated archive');
        }

        return Process::result();
    });

    try {
        $backup = (new PayrollDatabaseBackup($databaseManager))->create();
        clearstatcache(true, $directory.'/'.$backup['reference']);

        expect($backup['reference'])->toEndWith('.dump')
            ->and($backup['size_bytes'])->toBe(strlen('validated archive'))
            ->and(File::get($directory.'/'.$backup['reference']))->toBe('validated archive')
            ->and(fileperms($directory.'/'.$backup['reference']) & 0777)->toBe(0600);
    } finally {
        File::deleteDirectory($directory);
    }
});

it('defaults pre-sync backups to private local storage and supports an environment-specific override', function (): void {
    expect(config('siga.backup.directory'))->not->toBeEmpty();

    config(['siga.backup.directory' => '/mnt/autogest-backups/siga']);

    expect(config('siga.backup.directory'))
        ->toBe('/mnt/autogest-backups/siga');
});

it('refuses to apply a SIGA operation when its pre-sync backup fails', function (): void {
    $initial = runSigaFixture(['employees' => [sigaPerson()]], SigaDataset::Employees)->sole();
    $backup = Mockery::mock(PayrollDatabaseBackup::class);
    $backup->shouldReceive('create')->once()->andThrow(new RuntimeException('backup_configuration'));
    app()->instance(PayrollDatabaseBackup::class, $backup);

    $failed = runSigaFixture(['employees' => [sigaPerson(national: '00999')]], SigaDataset::Employees)->sole();

    expect($failed->status)->toBe('failed')
        ->and($failed->failure_code)->toBe('backup_configuration')
        ->and(PayrollSyncRun::latestApplied('0000000001', 'employees')->first()->id)->toBe($initial->id)
        ->and(PayrollEmployee::sole()->national_id)->toBe('00123');
});

it('preserves work location from each SIGA position during employee sync', function (): void {
    $person = sigaPerson();
    $person['positions_json'] = json_encode([[
        'position_source_id' => 'position1',
        'is_primary' => true,
        'organizational_unit_name' => 'Unidad administrativa',
        'work_location_code' => 'LOC1',
        'work_location_name' => 'Sede',
    ]], JSON_THROW_ON_ERROR);

    runSigaFixture(['employees' => [$person]], SigaDataset::Employees);

    expect(PayrollEmployee::sole()->positions[0])
        ->toMatchArray([
            'organizational_unit_name' => 'Unidad administrativa',
            'work_location_code' => 'LOC1',
            'work_location_name' => 'Sede',
        ]);
});

it('retains conflicting documents, accepts a corrected identity and records only new transitions', function (): void {
    [$receipt, $line] = sigaReceipt(national: '00999');
    $arcRow = sigaArc(national: '00999');
    $documents = ['receipts' => [$receipt], 'receipt_items' => [$line], 'arc_report' => [$arcRow]];
    runSigaFixture(['employees' => [sigaPerson()]]);
    $employee = PayrollEmployee::first();
    $link = PayrollEmployeeLink::factory()->create(['payroll_employee_id' => $employee->id, 'access_enabled' => true]);
    runSigaFixture($documents, SigaDataset::Receipts);
    runSigaFixture($documents, SigaDataset::Receipts);
    expect(PayrollChange::where('code', 'document_employee_pending')->count())->toBe(1)
        ->and(PayrollReceipt::count())->toBe(0);
    runSigaFixture(['employees' => [sigaPerson(national: '00999')]], SigaDataset::Employees);
    runSigaFixture($documents, SigaDataset::Receipts);
    runSigaFixture($documents, SigaDataset::Arc);
    $stored = PayrollReceipt::published()->sole();
    $arc = PayrollArcCertificate::available()->sole();
    expect($stored->payroll_employee_id)->toBe($employee->id)
        ->and($arc->data_status)->toBe('SIGA_OPCION_40')
        ->and($link->fresh()->access_enabled)->toBeTrue()
        ->and(PayrollChange::where('code', 'document_employee_pending')->first()->resolved_at)->not->toBeNull();

    $documents['receipt_items'][0]['concept_name'] = 'Concepto corregido';
    $corrected = runSigaFixture($documents, SigaDataset::Receipts)['receipts'];
    $identical = runSigaFixture($documents, SigaDataset::Receipts)['receipts'];
    $change = PayrollChange::where('code', 'published_receipt_corrected')->sole();
    expect($corrected->counts['changed'])->toBe(1)
        ->and($identical->counts['changed'])->toBe(0)
        ->and($stored->fresh()->sync_run_id)->toBe($corrected->id)
        ->and($change->before_values['items'][0]['description'])->toBe('Concepto')
        ->and($change->after_values['items'][0]['description'])->toBe('Concepto corregido');

    $documents['receipts'][0]['total_employer_contributions'] = 0.02;
    $documents['arc_report'][0]['income_tax_withheld'] = '0.55';
    $documents['arc_report'][0]['annual_income_tax_withheld'] = '0.55';
    runSigaFixture($documents, SigaDataset::Receipts);
    runSigaFixture($documents, SigaDataset::Arc);
    expect($stored->fresh()->publication_status)->toBe('held')
        ->and($arc->fresh()->held)->toBeFalse()
        ->and($arc->fresh()->annual_income_tax_withheld)->toBe('0.55')
        ->and($arc->monthlies()->sole()->source_data['income_tax_withheld'])->toBe('0.55')
        ->and($employee->arcCertificates()->exists())->toBeTrue()
        ->and(PayrollChange::where('code', 'receipt_employer_contribution_mismatch')->count())->toBe(1);
});

it('identifies held receipts and ambiguous primary positions without publishing documents', function (): void {
    $this->withoutVite();
    $this->seed([RolesAndPermissionsSeeder::class, PayrollSyncPermissionsSeeder::class]);
    $reviewer = User::factory()->create()->givePermissionTo('payroll.alerts.view');
    [$header, $line] = sigaReceipt();
    $header['total_employer_contributions'] = 0.02;
    $header['payroll_name'] = 'Nómina de prueba';
    $header['document_number'] = '00042';
    $person = sigaPerson();
    $person['positions_json'] = json_encode([
        ['position_source_id' => '1', 'position_code' => '0001', 'job_title' => 'Analista', 'is_primary' => true, 'first_assignment_date' => '2021-01-01', 'first_assignment_position_code' => '0004'],
        ['position_source_id' => '2', 'position_code' => '0002', 'organizational_unit_name' => 'Nómina', 'is_primary' => true, 'first_assignment_date' => '2020-12-01', 'first_assignment_position_code' => '0005'],
        ['position_code' => '0003', 'is_primary' => false],
    ]);
    $rows = ['employees' => [$person], 'receipts' => [$header], 'receipt_items' => [$line]];
    runSigaFixture($rows);
    $incident = PayrollChange::where('code', 'receipt_employer_contribution_mismatch')->sole();
    expect($incident->source_reference['receipt_context']['document_number'])->toBe('00042');
    expect(PayrollReceipt::count())->toBe(0);

    $incident->update(['source_reference' => ['receipt_source_id' => 'receipt1']]);
    $this->artisan('siga:backfill-receipt-incident-context')->assertSuccessful();
    expect($incident->fresh()->source_reference['receipt_context']['document_number'])->toBe('00042');
    $this->artisan('siga:backfill-receipt-incident-context')->expectsOutput('Referencias completadas: 0. Sin coincidencia verificable: 0.')->assertSuccessful();

    $incident->update(['source_reference' => ['receipt_source_id' => 'receipt1']]);
    runSigaFixture($rows, SigaDataset::Receipts);
    expect(PayrollChange::where('code', $incident->code)->sole()->id)->toBe($incident->id)
        ->and($incident->fresh()->source_reference['receipt_context']['document_number'])->toBe('00042');

    $this->actingAs($reviewer)->get(route('system.payroll-sync.incidents', ['dataset' => 'receipts']))
        ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('incidents.data.0.employeeName', 'Persona')
        ->where('incidents.data.0.receiptContext.payroll_name', 'Nómina de prueba')
        ->where('incidents.data.0.receiptContext.document_number', '00042')
        ->missing('incidents.data.0.receiptContext.bank_account_masked')
        ->missing('incidents.data.0.receiptContext.total_employer_contributions'));
    $this->get(route('system.payroll-sync.incidents', ['dataset' => 'employees']))
        ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('incidents.data.0.employeeName', 'Persona')->has('incidents.data.0.primaryPositions', 2)
        ->where('incidents.data.0.primaryPositions.0.job_title', 'Analista')
        ->where('incidents.data.0.primaryPositions.0.is_original', false)
        ->where('incidents.data.0.primaryPositions.1.is_original', true)
        ->where('incidents.data.0.primaryPositions.1.first_assignment_position_code', '0005')
        ->where('incidents.data.0.primaryPositions.1.organizational_unit_name', 'Nómina'));
});

it('publishes an isolated employer contribution cent without changing amounts or duplicating its incident', function (): void {
    [$header, $line] = sigaReceipt();
    $line['employer_contribution_amount'] = 1.2345;
    $header['total_employer_contributions'] = 1.2545;
    $source = ['employees' => [sigaPerson()], 'receipts' => [$header], 'receipt_items' => [$line]];
    runSigaFixture($source);
    $incident = PayrollChange::where('code', 'receipt_employer_contribution_mismatch')->sole();
    expect(PayrollReceipt::count())->toBe(0);

    $source['receipts'][0]['total_employer_contributions'] = 1.2445;
    $run = runSigaFixture($source, SigaDataset::Receipts)->sole();
    $receipt = PayrollReceipt::published()->sole();
    expect($run->counts['accepted'])->toBe(1)
        ->and($run->counts['held'])->toBe(0)
        ->and($run->counts['incidents'])->toBe(1)
        ->and($receipt->employer_contributions_total)->toBe(1.2445)
        ->and($receipt->items()->sole()->employer_contribution_amount)->toBe(1.2345);
    runSigaFixture($source, SigaDataset::Receipts);
    expect(PayrollChange::where('code', $incident->code)->sole()->id)->toBe($incident->id);

    $source['receipts'][0]['net_pay'] = 8.0;
    runSigaFixture($source, SigaDataset::Receipts);
    expect($receipt->fresh()->publication_status)->toBe('held')
        ->and(PayrollChange::where('code', 'receipt_net_mismatch')->whereNull('resolved_at')->exists())->toBeTrue();
});

it('rolls back a batch already written when a later document key is duplicated', function (): void {
    [$firstHeader, $firstLine] = sigaReceipt('a');
    runSigaFixture(['employees' => [sigaPerson()], 'receipts' => [$firstHeader], 'receipt_items' => [$firstLine]]);
    $lastValid = PayrollSyncRun::latestApplied('0000000001', 'receipts')->first()->id;
    $pairs = array_map(fn ($index): array => sigaReceipt(sprintf('b-%03d', $index)), range(1, 351));
    [$duplicate] = end($pairs);
    $firstLine['concept_name'] = 'Cambio que debe revertirse';
    $source = [
        'receipts' => [$firstHeader, ...array_column($pairs, 0), $duplicate],
        'receipt_items' => [$firstLine, ...array_column($pairs, 1)],
    ];
    $run = runSigaFixture($source, SigaDataset::Receipts)->first();
    expect($run->failure_code)->toBe('duplicate_document_key')
        ->and(PayrollReceipt::count())->toBe(1)
        ->and(PayrollReceipt::sole()->items()->sole()->description)->toBe('Concepto')
        ->and(PayrollSyncRun::latestApplied('0000000001', 'receipts')->first()->id)->toBe($lastValid)
        ->and(PayrollChange::where('code', 'published_receipt_corrected')->count())->toBe(0);
});

it('keeps the same AR-C on a cédula correction and replaces its months as one candidate', function (): void {
    $row = sigaArc();
    $repeatedMonthRow = array_replace($row, [
        'source_row_order' => 2,
        'withholding_rate_or_quantity' => '0.05',
    ]);
    $second = array_replace($row, ['source_document_key' => '2026:1002:00123', 'payroll_code' => '1002', 'source_row_order' => 1]);
    runSigaFixture([
        'employees' => [sigaPerson()], 'arc_report' => [$row, $repeatedMonthRow, $second],
    ]);
    $certificates = PayrollArcCertificate::available()->with('monthlies')->orderBy('source_document_key')->get();
    expect($certificates)->toHaveCount(2)
        ->and($certificates[0]->monthlies)->toHaveCount(2)
        ->and($certificates[0]->monthlies[0]->payment_month)->toBe($certificates[0]->monthlies[1]->payment_month)
        ->and($certificates[1]->monthlies)->toHaveCount(1)
        ->and($certificates[0]->tax_year)->toBe($certificates[1]->tax_year);
});

it('distinguishes exclusions, observed exit and recurring absence without touching access', function (): void {
    runSigaFixture(['employees' => [sigaPerson(), sigaPerson('present', '00555')]]);
    $holder = PayrollEmployee::where('source_person_id', 'employee1')->sole();
    $link = PayrollEmployeeLink::factory()->create(['payroll_employee_id' => $holder->id, 'access_enabled' => true]);
    $historical = PayrollEmployee::factory()->create(['source_person_id' => 'historical', 'national_id' => '00333', 'historical_only' => true]);
    PayrollHistoricalAdmission::factory()->create(['payroll_employee_id' => $historical->id, 'fiscal_year' => 2026]);
    $roster = ['employees' => [sigaPerson(status: 'EG'), sigaPerson('historical', '00333', 'EG'), sigaPerson('excluded', '00444', 'EG')]];
    $receipts = [
        sigaReceipt('a'), sigaReceipt('b', 'excluded', '00444'),
        sigaReceipt('c', 'historical', '00333'), sigaReceipt('d', 'historical', '00333', 2027),
        sigaReceipt('e', 'unknown', '00666'),
    ];
    $documents = ['receipts' => array_column($receipts, 0), 'receipt_items' => array_column($receipts, 1)];
    $first = runSigaFixture($roster + $documents);
    runSigaFixture($roster + $documents);
    expect($first['receipts']->counts)->toMatchArray(['accepted' => 2, 'excluded' => 2, 'pending' => 1])
        ->and(PayrollReceipt::published()->pluck('source_id')->all())->toBe(['a', 'c'])
        ->and(PayrollEmployee::where('source_person_id', 'excluded')->exists())->toBeFalse()
        ->and(PayrollChange::where('code', 'employee_exit')->count())->toBe(1)
        ->and(PayrollChange::where('code', 'employee_absence_unconfirmed')->count())->toBe(1)
        ->and($link->fresh()->access_enabled)->toBeTrue();

    runSigaFixture(['employees' => [sigaPerson('present', '00555')]], SigaDataset::Employees);
    expect(PayrollChange::where('code', 'employee_absence_unconfirmed')->whereNotNull('resolved_at')->count())->toBe(1);
    runSigaFixture($roster, SigaDataset::Employees);
    expect(PayrollChange::where('code', 'employee_absence_unconfirmed')->whereNull('resolved_at')->count())->toBe(1)
        ->and(PayrollReceipt::published()->count())->toBe(2);
});

it('authorizes the manual panel and records overlap and disabled datasets', function (): void {
    $this->withoutVite();
    Queue::fake();
    $this->seed([RolesAndPermissionsSeeder::class, PayrollSyncPermissionsSeeder::class]);
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('system.payroll-sync.index'))->assertForbidden();
    $this->post(route('system.payroll-sync.store'), ['dataset' => 'all'])->assertForbidden();
    $user->givePermissionTo('payroll.sync.run');
    $this->get(route('system.payroll-sync.index'))->assertInertia(fn (AssertableInertia $page) => $page
        ->component('system/payroll-sync/index')->has('datasets', 3)->has('operations', 0));
    $this->post(route('system.payroll-sync.store'), ['dataset' => 'invalid'])->assertSessionHasErrors('dataset');
    $this->post(route('system.payroll-sync.store'), ['dataset' => 'receipts'])->assertRedirect();
    Queue::assertPushed(RunSigaSync::class);
    expect(PayrollSyncRun::sole()->requested_by)->toBe($user->id);

    config(['siga.enabled_datasets' => ['employees', 'receipts']]);
    $postgres = DB::connection()->getDriverName() === 'pgsql';
    $lock = null;
    if ($postgres) {
        config(['database.connections.payroll_lock_fixture' => config('database.connections.'.config('database.default'))]);
        DB::connection('payroll_lock_fixture')->selectOne("SELECT pg_advisory_lock(hashtextextended('autogest:payroll:siga:0000000001', 0))");
    } else {
        $lock = Cache::lock('payroll-siga-sync', 60);
        expect($lock->get())->toBeTrue();
    }
    try {
        $sync = app(SigaSync::class);
        $operation = $sync->request(null, trigger: 'scheduled');
        expect($sync->run($operation)->pluck('failure_code')->all())->toBe(['overlap', 'overlap', 'disabled']);
    } finally {
        $lock?->release();
        if ($postgres) {
            DB::purge('payroll_lock_fixture');
        }
    }
});

it('reports a scheduled SIGA operation that did not start without logging payroll data', function (): void {
    config(['siga.sync_max_staleness_minutes' => 60]);
    Log::spy();

    $this->artisan('siga:monitor')->assertExitCode(1);

    Log::shouldHaveReceived('warning')
        ->with('Alerta operativa de sincronización SIGA.', Mockery::on(
            fn (array $context): bool => $context['event'] === 'siga_sync_monitor_alert'
                && $context['scheduled_run_missing_or_stale'] === true
                && ! array_key_exists('national_id', $context)
                && ! array_key_exists('amount', $context),
        ))
        ->times(3);
});

it('requires an explicit staleness threshold for SIGA monitoring', function (): void {
    config(['siga.sync_max_staleness_minutes' => null]);
    Log::spy();

    $this->artisan('siga:monitor')->assertExitCode(1);

    Log::shouldHaveReceived('critical')
        ->with('Alerta operativa SIGA: falta configurar el umbral de desfase.', [
            'event' => 'siga_sync_monitor_configuration_missing',
        ])
        ->once();
});

it('shows persisted progress and restricts incident details to the separate alert permission', function (): void {
    $this->withoutVite();
    $this->seed([RolesAndPermissionsSeeder::class, PayrollSyncPermissionsSeeder::class]);
    $operator = User::factory()->create()->givePermissionTo('payroll.sync.run');
    $reviewer = User::factory()->create()->givePermissionTo('payroll.alerts.view');
    $operation = (string) str()->uuid();
    $done = PayrollSyncRun::factory()->create([
        'operation_id' => $operation,
        'status' => 'applied',
        'finished_at' => now(),
        'scope' => ['trigger' => 'scheduled', 'backup' => [
            'reference' => '20261210_fixture.dump',
            'cutoff_at' => now()->toIso8601String(),
            'validated_at' => now()->toIso8601String(),
            'size_bytes' => 1024,
        ]],
    ]);
    $active = PayrollSyncRun::factory()->create(['operation_id' => $operation, 'dataset' => 'receipts', 'status' => 'running', 'started_at' => now()]);
    PayrollChange::factory()->create([
        'sync_run_id' => $active->id, 'code' => 'receipt_employer_contribution_mismatch',
        'source_reference' => ['receipt_source_id' => 'R-123', 'amount' => 200],
    ]);
    PayrollChange::factory()->create(['sync_run_id' => $active->id, 'resolved_at' => now()]);
    PayrollChange::factory()->create(['sync_run_id' => $done->id]);
    PayrollChange::factory()->create(['sync_run_id' => $active->id, 'kind' => 'change']);
    $foreign = PayrollSyncRun::factory()->create(['entity_code' => '0000000002', 'dataset' => 'receipts']);
    PayrollChange::factory()->create(['sync_run_id' => $foreign->id]);

    $this->actingAs($operator)->get(route('system.payroll-sync.index'))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('operations.0.runs.0.finishedAt', $done->finished_at->toIso8601String())
        ->where('operations.0.runs.0.backup.reference', '20261210_fixture.dump')
        ->where('operations.0.runs.1.status', 'running')
        ->where('operations.0.runs.1.startedAt', $active->started_at->toIso8601String())
        ->where('operations.0.runs.1.finishedAt', null)
        ->where('canViewIncidents', false));
    $path = route('system.payroll-sync.incidents', ['dataset' => 'receipts', 'resolution' => 'open']);
    $this->get($path)->assertForbidden();
    $this->actingAs($reviewer)->get($path)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('system/payroll-sync/incidents')
        ->where('canRun', false)
        ->has('incidents.data', 1)
        ->where('incidents.data.0.code', 'receipt_employer_contribution_mismatch')
        ->where('incidents.data.0.reference', ['receipt_source_id' => 'R-123']));
});

it('summarizes incidents across pages and keeps scope and resolution distinct', function (): void {
    $this->withoutVite();
    $this->seed([RolesAndPermissionsSeeder::class, PayrollSyncPermissionsSeeder::class]);
    $reviewer = User::factory()->create()->givePermissionTo('payroll.alerts.view');
    $this->actingAs($reviewer)->get(route('system.payroll-sync.incidents'))
        ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('incidents.total', 0)->where('summary.open', 0)
        ->where('summary.causes', 0)->where('summary.hasIncidents', false));
    $receipts = PayrollSyncRun::factory()->create(['dataset' => 'receipts', 'status' => 'applied', 'finished_at' => now()->subDay()]);
    $employees = PayrollSyncRun::factory()->create(['status' => 'applied', 'finished_at' => now()]);
    PayrollChange::factory()->count(26)->create(['sync_run_id' => $receipts->id, 'code' => 'receipt_employer_contribution_mismatch']);
    foreach (['siga_permissions', 'siga_query_timeout', 'siga_query_timeout'] as $reason) {
        PayrollChange::factory()->create([
            'sync_run_id' => $receipts->id, 'code' => 'sync_failed',
            'source_reference' => ['reason' => $reason], 'resolved_at' => now(),
        ]);
    }
    PayrollChange::factory()->create(['sync_run_id' => $employees->id]);
    $this->actingAs($reviewer)->get(route('system.payroll-sync.incidents', ['dataset' => 'receipts', 'page' => 2]))
        ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('incidents.total', 29)->has('incidents.data', 4)->where('filters.dataset', 'receipts')
        ->where('summary.open', 26)->where('summary.causes', 3)
        ->where('summary.lastApplied', $receipts->finished_at->toIso8601String()));
    $this->get(route('system.payroll-sync.incidents', ['dataset' => 'receipts', 'resolution' => 'resolved']))
        ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('incidents.total', 3)->where('summary.open', 26)->where('summary.causes', 2));
    $this->get(route('system.payroll-sync.incidents'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('summary.open', 27)->where('summary.causes', 4)->where('summary.lastAppliedDataset', 'employees'));
    $this->get(route('system.payroll-sync.incidents', ['dataset' => 'arc']))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('incidents.total', 0)->where('summary.hasIncidents', true)->where('summary.lastApplied', null));
});
