<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\PayrollEmployee;
use App\Models\PayrollEmployeeLink;
use App\Models\PayrollSyncRun;
use App\Models\Permission;
use App\Models\User;
use Database\Seeders\PayrollDirectoryPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withoutVite();
    $this->seed([RolesAndPermissionsSeeder::class, PayrollDirectoryPermissionsSeeder::class]);
    $this->operator = User::factory()->create()->givePermissionTo('payroll.employees.view');
    config(['payroll-directory.categories' => [
        'AC' => ['type' => 'fixed', 'operational' => true],
        'CT' => ['type' => 'contracted', 'operational' => true],
        'JU' => ['type' => 'retired', 'operational' => false],
        'PE' => ['type' => 'pensioner', 'operational' => false],
        'PS' => ['type' => 'survivor', 'operational' => false],
    ]]);
});

function employeeDirectoryReceipt(PayrollEmployee $employee, string $publication = 'published'): void
{
    $employee->receipts()->create([
        'entity_code' => $employee->entity_code,
        'source_id' => fake()->uuid(),
        'source_payroll_id' => 'pay-1',
        'source_person_id' => $employee->source_person_id,
        'national_id' => $employee->national_id,
        'fiscal_year' => 2026,
        'payroll_code' => '1001',
        'period' => '202601',
        'source_status' => 3,
        'item_count' => 1,
        'publication_status' => $publication,
    ]);
}

function employeeDirectoryPosition(bool $primary = true, string $unit = 'U01', string $job = 'C01'): array
{
    return [
        'position_source_id' => fake()->uuid(),
        'is_primary' => $primary,
        'organizational_unit_code' => $unit,
        'organizational_unit_name' => 'Unidad '.$unit,
        'work_location_code' => 'L'.$unit,
        'work_location_name' => 'Ubicación '.$unit,
        'work_location_path' => [
            ['code' => 'D-'.$unit, 'name' => 'Dirección '.$unit],
            ['code' => 'L'.$unit, 'name' => 'Ubicación '.$unit, 'parent_code' => 'D-'.$unit],
        ],
        'work_location_direction_code' => 'D-'.$unit,
        'work_location_direction_name' => 'Dirección '.$unit,
        'job_code' => $job,
        'job_title' => 'Cargo '.$job,
    ];
}

it('opens on all local personnel and keeps active and portal eligibility separate', function (): void {
    $eligible = PayrollEmployee::factory()->create(['name' => 'Ficha elegible']);
    $exited = PayrollEmployee::factory()->create(['employment_status' => 'EG']);
    $historical = PayrollEmployee::factory()->create(['historical_only' => true]);
    $missing = PayrollEmployee::factory()->create(['presence_status' => 'unconfirmed_absence']);
    $transferred = PayrollEmployee::factory()->create(['presence_status' => 'transferred']);
    $unapproved = PayrollEmployee::factory()->create(['employment_status' => 'PS']);
    $approvedForDisplayOnly = PayrollEmployee::factory()->create(['employment_status' => 'JU']);
    $identityConflict = PayrollEmployee::factory()->create();
    $withoutId = PayrollEmployee::factory()->create(['national_id' => null]);
    $held = PayrollEmployee::factory()->create(['name' => 'Ficha con recibo retenido']);
    $contracted = PayrollEmployee::factory()->create([
        'employment_status' => 'CT',
        'name' => 'Contratado sin recibos',
        'positions' => [employeeDirectoryPosition() + ['valid_until' => '2020-01-01']],
    ]);
    $otherEntity = PayrollEmployee::factory()->create(['entity_code' => '0000000002']);
    $link = PayrollEmployeeLink::factory()->for($exited, 'employee')->create(['access_enabled' => true]);

    foreach ([$eligible, $exited, $historical, $missing, $transferred, $unapproved, $approvedForDisplayOnly, $identityConflict, $withoutId, $otherEntity] as $employee) {
        employeeDirectoryReceipt($employee);
    }
    employeeDirectoryReceipt($held, 'held');
    $lastApplied = PayrollSyncRun::factory()->create([
        'status' => 'applied', 'finished_at' => now()->subDay(),
        'scope' => ['ambiguous_owners' => [$identityConflict->source_person_id]],
    ]);
    PayrollSyncRun::factory()->create(['status' => 'failed', 'finished_at' => now()]);
    config(['database.connections.siga.host' => '']);

    $this->actingAs($this->operator)->get(route('payroll.employees.index'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('payroll/directory/index')
        ->has('employees.data', 10));
    $this->get(route('payroll.employees.index', ['scope' => 'active']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('employees.data', 3)
        ->where('employees.data.0.id', $contracted->id)
        ->where('employees.data.0.contract_unconfirmed', true)
        ->where('employees.data.0.employee_type', 'Contratado')
        ->where('lastApplied', $lastApplied->finished_at->toIso8601String()));
    $this->get(route('payroll.employees.index', ['scope' => 'portal']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('employees.data', 1)
        ->where('employees.data.0.id', $eligible->id)
        ->where('employees.data.0.link', null));
    $this->get(route('payroll.employees.index', ['outside' => 1]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->has('employees.data', 10)
        ->where('filters.scope', 'all')->has('options.type'));
    $this->get(route('payroll.employees.index', ['outside' => 1, 'status' => 'PS']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('employees.data', 1)
        ->where('employees.data.0.employment_status', 'PS')
        ->where('employees.data.0.employee_type', 'Sobreviviente'));
    $this->get(route('payroll.employees.show', $otherEntity->id))->assertNotFound();
    expect($link->fresh()->access_enabled)->toBeTrue();
});

it('uses configured categories and preserves zeroes in cédulas', function (): void {
    $employee = PayrollEmployee::factory()->create(['national_id' => '00123', 'employee_number' => 'EXP-88']);
    PayrollEmployee::factory()->create(['national_id' => '123', 'employee_number' => 'EXP-89']);
    employeeDirectoryReceipt($employee);
    config(['payroll-directory.categories' => [
        'AC' => ['type' => 'fixed', 'operational' => false],
    ]]);
    $this->actingAs($this->operator)->get(route('payroll.employees.index', ['scope' => 'portal']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->has('employees.data', 0)
        ->has('options.unit', 0)->has('options.type', 1));
    foreach (['00123', 'EXP-88'] as $search) {
        $this->get(route('payroll.employees.index', ['outside' => 1, 'search' => $search]))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('employees.data', 1)
            ->has('options.unit', 0)
            ->where('employees.data.0.national_id', '00123')
            ->where('employees.data.0.employee_type', 'Personal Fijo'));
    }
    $this->get(route('payroll.employees.index', ['outside' => 1, 'search' => '%']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->has('employees.data', 0));
});

it('limits the directory to configured employment statuses and excludes unknown codes', function (): void {
    config(['payroll-directory.categories' => [
        'AC' => ['type' => 'fixed', 'operational' => true],
        'CT' => ['type' => 'contracted', 'operational' => true],
        'JU' => ['type' => 'retired', 'operational' => false],
        'PE' => ['type' => 'pensioner', 'operational' => false],
        'PS' => ['type' => 'survivor', 'operational' => false],
    ]]);
    foreach (['AC', 'CT', 'JU', 'PE', 'PS'] as $status) {
        PayrollEmployee::factory()->create(['employment_status' => $status]);
    }
    $unsupportedStatus = PayrollEmployee::factory()->create(['employment_status' => 'FA']);

    $this->actingAs($this->operator)
        ->get(route('payroll.employees.index', [
            'type' => ['fixed', 'contracted'],
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('employees.total', 2)
            ->where('summary', [
                'total' => 5,
                'fixed' => 1,
                'contracted' => 1,
                'other' => 3,
            ])
            ->has('options.type', 5));

    $this->get(route('payroll.employees.index', ['status' => 'FA']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('employees.total', 0)
            ->where('summary.total', 5));

    $this->get(route('payroll.employees.show', $unsupportedStatus))
        ->assertNotFound();
});

it('skips rebuilding filter options during partial list reloads', function (): void {
    PayrollEmployee::factory()->create([
        'name' => 'Personal para filtrar',
        'positions' => [employeeDirectoryPosition()],
    ]);

    $this->actingAs($this->operator)
        ->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
            'X-Inertia-Partial-Component' => 'payroll/directory/index',
            'X-Inertia-Partial-Data' => 'employees,filters,summary',
        ])
        ->get(route('payroll.employees.index', ['scope' => 'all', 'page' => 2]))
        ->assertOk()
        ->assertJsonMissingPath('props.options')
        ->assertJsonPath('props.filters.scope', 'all')
        ->assertJsonPath('props.summary.total', 1);
});

it('combines filters on one unambiguous primary position and retains filters on pagination', function (): void {
    $position = employeeDirectoryPosition();
    $employees = PayrollEmployee::factory()->count(27)->sequence(fn ($sequence) => [
        'name' => sprintf('Coincidencia %02d', $sequence->index),
        'positions' => [$position, employeeDirectoryPosition(false, 'U02', 'C02')],
    ])->create();
    foreach ($employees as $employee) {
        employeeDirectoryReceipt($employee);
    }
    PayrollEmployee::factory()->create(['name' => 'Coincidencia ambigua', 'positions' => [$position, employeeDirectoryPosition()]]);
    PayrollEmployee::factory()->create(['name' => 'Coincidencia secundaria', 'positions' => [employeeDirectoryPosition(false), employeeDirectoryPosition(true, 'U03', 'C03')]]);
    PayrollEmployee::factory()->create(['name' => 'Coincidencia otro tipo', 'employment_status' => 'CT', 'positions' => [$position]]);
    PayrollEmployee::factory()->create(['name' => 'Coincidencia otra adscripción', 'positions' => [employeeDirectoryPosition(true, 'U04', 'C04')]]);
    $filters = [
        'search' => 'coincidencia',
        'unit' => ['code:U01', 'code:U04'],
        'type' => ['fixed', 'contracted'],
        'status' => ['AC', 'PS'],
        'scope' => 'active',
    ];

    $first = $this->actingAs($this->operator)->get(route('payroll.employees.index', $filters))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('employees.total', 28)
        ->has('employees.data', 25)
        ->where('employees.data.0.unit', 'Unidad U01')
        ->where('employees.data.0.location', 'Ubicación U01')
        ->where('employees.data.0.job', 'Cargo C01'));
    $next = $first->viewData('page')['props']['employees']['next_page_url'];
    parse_str(parse_url($next, PHP_URL_QUERY), $query);
    expect($query)->toMatchArray($filters + ['page' => '2']);
    $this->get($next)->assertOk()->assertInertia(fn (Assert $page) => $page->has('employees.data', 3)
        ->where('employees.data.2.unit', 'Unidad U04'));

});

it('filters the directory by a direction and includes positions in its descendants', function (): void {
    PayrollEmployee::factory()->create([
        'name' => 'Personal de gerencia',
        'positions' => [employeeDirectoryPosition(true, 'U01', 'C01')],
    ]);
    PayrollEmployee::factory()->create([
        'name' => 'Personal de otra dirección',
        'positions' => [employeeDirectoryPosition(true, 'U02', 'C02')],
    ]);

    $this->actingAs($this->operator)
        ->get(route('payroll.employees.index', [
            'scope' => 'active',
            'location_node' => 'D-U01',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('employees.total', 1)
            ->where('employees.data.0.name', 'Personal de gerencia'));
});

it('filters dashboard direction links by the exact direction, not a shared ancestor path', function (): void {
    PayrollEmployee::factory()->create([
        'name' => 'Personal de la dirección',
        'positions' => [employeeDirectoryPosition(true, 'U01', 'C01')],
    ]);
    PayrollEmployee::factory()->create([
        'name' => 'Personal de otra dirección',
        'positions' => [[
            ...employeeDirectoryPosition(true, 'U02', 'C02'),
            'work_location_direction_code' => 'D-U02',
            'work_location_path' => [
                ['code' => 'D-PARENT', 'name' => 'Dirección general'],
                ['code' => 'D-U02', 'name' => 'Dirección U02'],
                ['code' => 'L-U02', 'name' => 'Ubicación U02'],
            ],
        ]],
    ]);

    $this->actingAs($this->operator)
        ->get(route('payroll.employees.index', [
            'scope' => 'active',
            'location_direction' => 'D-U01',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('employees.total', 1)
            ->where('employees.data.0.name', 'Personal de la dirección'));
});

it('uses only unsuspended primary positions for dashboard direction filters when available', function (): void {
    $directionOne = [
        ...employeeDirectoryPosition(true, 'U01', 'C01'),
        'work_location_direction_code' => 'D-U01',
        'work_location_path' => [
            ['code' => 'D-U01', 'name' => 'Dirección U01'],
            ['code' => 'L-U01', 'name' => 'Ubicación U01'],
        ],
    ];
    $directionTwo = [
        ...employeeDirectoryPosition(true, 'U02', 'C02'),
        'work_location_direction_code' => 'D-U02',
        'work_location_path' => [
            ['code' => 'D-U02', 'name' => 'Dirección U02'],
            ['code' => 'L-U02', 'name' => 'Ubicación U02'],
        ],
    ];
    PayrollEmployee::factory()->create([
        'name' => 'Dirección vigente',
        'positions' => [$directionOne, $directionTwo + ['is_suspended' => true]],
    ]);
    PayrollEmployee::factory()->create([
        'name' => 'Solo asignación suspendida',
        'positions' => [$directionOne + ['is_suspended' => true]],
    ]);
    PayrollEmployee::factory()->create([
        'name' => 'Otra dirección vigente',
        'positions' => [$directionOne + ['is_suspended' => true], $directionTwo],
    ]);

    $this->actingAs($this->operator)
        ->get(route('payroll.employees.index', [
            'scope' => 'active',
            'location_direction' => 'D-U01',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('employees.total', 2)
            ->where('employees.data.0.name', 'Dirección vigente')
            ->where('employees.data.1.name', 'Solo asignación suspendida'));
});

it('opens observed status totals and filters employees without a confirmed direction', function (): void {
    PayrollEmployee::factory()->create([
        'name' => 'Ficha jubilada sin identidad',
        'employment_status' => 'JU',
        'national_id' => null,
    ]);
    PayrollEmployee::factory()->create([
        'name' => 'Personal activo sin dirección',
        'employment_status' => 'AC',
        'positions' => [],
    ]);
    PayrollEmployee::factory()->create([
        'name' => 'Personal activo ubicado',
        'employment_status' => 'AC',
        'positions' => [employeeDirectoryPosition()],
    ]);

    $this->actingAs($this->operator)
        ->get(route('payroll.employees.index', [
            'scope' => 'observed',
            'status' => 'JU',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('employees.total', 1)
            ->where('employees.data.0.name', 'Ficha jubilada sin identidad'));

    $this->get(route('payroll.employees.index', [
        'scope' => 'active',
        'location_unconfirmed' => 1,
    ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('employees.total', 1)
            ->where('employees.data.0.name', 'Personal activo sin dirección'));
});

it('shows the institutional date, ambiguous positions and account status without disclosing accounts or documents', function (): void {
    $lastSeen = PayrollSyncRun::factory()->create(['status' => 'applied', 'finished_at' => now()->subDays(2)]);
    $employee = PayrollEmployee::factory()->create([
        'employee_number' => 'EXP-40',
        'hire_date' => '2017-08-12',
        'presence_status' => 'unconfirmed_absence',
        'last_seen_sync_run_id' => $lastSeen->id,
        'positions' => [employeeDirectoryPosition(), employeeDirectoryPosition(true, 'U02', 'C02')],
    ]);
    $account = User::factory()->create(['is_active' => false]);
    PayrollEmployeeLink::factory()->for($employee, 'employee')->for($account, 'user')->create(['access_enabled' => true]);
    $withoutData = PayrollEmployee::factory()->create();
    Permission::findOrCreate('payroll.receipts.view-any');
    Route::middleware(['web', 'auth', 'can:payroll.receipts.view-any'])
        ->get('test/directory/{employee}/receipts', fn () => 'Receipts test route')
        ->name('test.directory.receipts');
    Route::getRoutes()->refreshNameLookups();
    config(['payroll-directory.routes.receipts' => 'test.directory.receipts']);

    $this->actingAs($this->operator)->get(route('payroll.employees.show', $employee->id))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('payroll/directory/show')
        ->where('employee.employee_number', 'EXP-40')
        ->where('employee.hire_date', '2017-08-12')
        ->where('employee.employment_status', 'AC')
        ->where('employee.presence', 'unconfirmed_absence')
        ->where('employee.last_seen', $lastSeen->finished_at->toIso8601String())
        ->where('employee.ambiguous_position', true)
        ->where('employee.job', null)
        ->where('employee.unit', null)
        ->where('employee.link.active_account', false)
        ->where('employee.link.access_enabled', true)
        ->has('employee.positions', 2)
        ->has('employee.actions', 0)
        ->missing('employee.link.user')
        ->missing('employee.receipts')
        ->missing('users'));
    $this->get(route('test.directory.receipts', $employee->id))->assertForbidden();
    $this->get(route('payroll.employees.show', $withoutData->id))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('employee.hire_date', null)
        ->where('employee.ambiguous_position', false)
        ->where('employee.job', null));

    $this->operator->givePermissionTo('payroll.receipts.view-any');
    $this->get(route('payroll.employees.show', $employee->id))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('employee.actions', 1)->where(
            'employee.actions.0.href',
            route('test.directory.receipts', $employee->id, absolute: false),
        ));
});

it('requires directory permission on both read routes and does not offer account management', function (): void {
    $employee = PayrollEmployee::factory()->create();
    $this->actingAs(User::factory()->create())->get(route('payroll.employees.index'))->assertForbidden();
    $this->get(route('payroll.employees.show', $employee->id))->assertForbidden();
    $this->actingAs($this->operator)->get(route('payroll.employees.index', ['outside' => 1, 'receipt_search' => 'anything']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->has('employees.data', 1)
        ->has('employees.data.0.actions', 0)->missing('users')->missing('receiptEmployees')
        ->missing('employees.data.0.published_receipts_count')->missing('employees.data.0.user'));
    $this->get(route('payroll.employees.index', ['type' => 'invalid']))->assertSessionHasErrors('type.0');
    $this->operator->update(['is_active' => false]);
    $this->get(route('payroll.employees.show', $employee->id))->assertForbidden();
});

it('shows approved category labels without adding them to the portal roster', function (): void {
    config(['payroll-directory.categories' => (require config_path('payroll-directory.php'))['categories']]);
    foreach (['AC', 'CT', 'JU', 'PE', 'PS'] as $status) {
        $employee = PayrollEmployee::factory()->create(['employment_status' => $status, 'name' => $status]);
        employeeDirectoryReceipt($employee);
    }

    $this->actingAs($this->operator)->get(route('payroll.employees.index', ['scope' => 'all']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('employees.data.0.employee_type', 'Personal Fijo')
        ->where('employees.data.1.employee_type', 'Contratado')
        ->where('employees.data.2.employee_type', 'Jubilado')
        ->where('employees.data.3.employee_type', 'Pensionado')
        ->where('employees.data.4.employee_type', 'Sobreviviente'));
    $this->get(route('payroll.employees.index', ['scope' => 'portal']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->has('employees.data', 0));
});
