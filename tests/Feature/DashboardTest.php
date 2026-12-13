<?php

use App\Models\PayrollEmployee;
use App\Models\PayrollReceipt;
use App\Models\User;
use App\Services\Payroll\HumanResourcesDashboard;
use Database\Seeders\PayrollDemoPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk();
});

test('dashboard uses spanish corporate copy and shared layout metadata', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('ui.locale', 'es')
            ->where('ui.branding.application', 'Autogestión')
            ->where('ui.branding.company', 'Alcaldía de Chacao')
            ->where('ui.navigation.label', 'Navegación')
            ->where('ui.navigation.items.0.title', 'Panel')
            ->where('ui.navigation.items', fn ($items) => collect($items)->doesntContain(
                fn (array $item) => $item['title'] === 'Ayuda'
            ))
            ->where('ui.navigation.starterPromoLinksRemoved', true)
            ->missing('dashboardContent'),
        );
});

test('dashboard selects the worker experience by role and shows an unlinked ficha state', function () {
    $this->seed([RolesAndPermissionsSeeder::class, PayrollDemoPermissionsSeeder::class]);
    $worker = User::factory()->create()->assignRole('trabajador');

    $this->actingAs($worker)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('audience', 'worker')
            ->where('employee', null)
            ->has('monthlyNet', 0)
            ->has('deductionConcepts', 0));
});

test('dashboard selects the human resources experience from its effective permission', function () {
    $this->seed([RolesAndPermissionsSeeder::class, PayrollDemoPermissionsSeeder::class]);
    $user = User::factory()->create()->givePermissionTo('payroll.employees.view');

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('audience', 'human-resources')
            ->where('humanResourcesView', 'people')
            ->where('canViewPayroll', false)
            ->where('peopleDashboard.activeTotal', 0)
            ->where('payrollDashboard', null));
});

test('human resources dashboard summarizes observed employees and separates payroll access', function () {
    $this->seed([RolesAndPermissionsSeeder::class, PayrollDemoPermissionsSeeder::class]);
    $this->travelTo(now()->setDate(2026, 12, 13));
    $user = User::factory()->create()->givePermissionTo('payroll.employees.view');
    $fixed = PayrollEmployee::factory()->create([
        'name' => 'Persona Fija',
        'employment_status' => 'AC',
        'hire_date' => '2000-01-01',
        'positions' => [[
            'is_primary' => true,
            'organizational_unit_code' => 'D-1',
            'organizational_unit_name' => 'Dirección Central',
            'work_location_code' => 'L-1',
            'work_location_name' => 'Chacao',
            'work_location_path' => [
                ['code' => 'D-1', 'name' => 'Dirección Central'],
                ['code' => 'L-1', 'name' => 'Chacao', 'parent_code' => 'D-1'],
            ],
            'work_location_direction_code' => 'D-1',
            'work_location_direction_name' => 'Dirección Central',
        ]],
    ]);
    PayrollEmployee::factory()->create([
        'employment_status' => 'CT',
        'hire_date' => '2025-01-01',
        'positions' => [],
    ]);
    PayrollEmployee::factory()->create(['employment_status' => 'JU']);
    PayrollEmployee::factory()->create(['national_id' => null]);
    PayrollEmployee::factory()->create(['presence_status' => 'unconfirmed_absence']);

    $this->actingAs($user)
        ->get(route('dashboard', ['view' => 'payroll', 'month' => '2026-11']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('peopleDashboard.totalObserved', 4)
            ->where('peopleDashboard.activeTotal', 2)
            ->where('peopleDashboard.identityPendingTotal', 1)
            ->where('peopleDashboard.fixedTotal', 1)
            ->where('peopleDashboard.contractedTotal', 1)
            ->where('peopleDashboard.unassignedTotal', 1)
            ->where('peopleDashboard.tenureRanges.1.count', 1)
            ->where('peopleDashboard.tenureRanges.4.count', 1)
            ->where('peopleDashboard.hireDateMissingTotal', 0)
            ->where('peopleDashboard.directions.0.name', 'Dirección Central')
            ->where('peopleDashboard.directions.0.total', 1)
            ->where('peopleDashboard.oldest.0.id', $fixed->id)
            ->where('peopleDashboard.oldest.0.unit', 'Dirección Central')
            ->where('humanResourcesView', 'people')
            ->where('canViewPayroll', false)
            ->has('peopleDashboard')
            ->where('payrollDashboard', null));
});

it('ranks oldest active employees by hire date and name', function (): void {
    $names = collect(range(1, 12))
        ->map(fn (int $number): string => sprintf('Persona %02d', $number))
        ->reverse()
        ->values();

    foreach ($names as $name) {
        PayrollEmployee::factory()->create([
            'name' => $name,
            'employment_status' => 'AC',
            'hire_date' => '2000-01-01',
            'positions' => [],
        ]);
    }

    $dashboard = app(HumanResourcesDashboard::class)->people(config('siga.entity'));

    expect(array_column($dashboard['oldest'], 'name'))
        ->toBe($names->sort()->take(10)->values()->all());
});

it('groups active personnel by direction and expands their position hierarchy without double counting', function (): void {
    $position = function (string $code, string $name, array $path, bool $suspended = false): array {
        return [
            'is_primary' => true,
            'is_suspended' => $suspended,
            'work_location_code' => $code,
            'work_location_name' => $name,
            'work_location_direction_code' => 'TECH',
            'work_location_direction_name' => 'Dirección de Tecnología de Información',
            'work_location_path' => $path,
        ];
    };
    $directionPath = [['code' => 'TECH', 'name' => 'Dirección de Tecnología de Información']];
    $createEmployee = function (array $positions) {
        return PayrollEmployee::factory()->create([
            'employment_status' => 'AC',
            'positions' => $positions,
        ]);
    };

    foreach (range(1, 4) as $index) {
        $createEmployee([$position('TECH', 'Dirección de Tecnología de Información', $directionPath)]);
    }
    foreach (range(1, 5) as $index) {
        $createEmployee([$position('NETWORK', 'Gerencia de Redes y Soporte Técnico', [
            ...$directionPath,
            ['code' => 'NETWORK', 'name' => 'Gerencia de Redes y Soporte Técnico', 'parent_code' => 'TECH'],
        ])]);
    }
    $createEmployee([
        $position('NETWORK', 'Gerencia de Redes y Soporte Técnico', [
            ...$directionPath,
            ['code' => 'NETWORK', 'name' => 'Gerencia de Redes y Soporte Técnico', 'parent_code' => 'TECH'],
        ]),
        $position('SYSTEMS', 'Gerencia de Sistemas', [
            ...$directionPath,
            ['code' => 'SYSTEMS', 'name' => 'Gerencia de Sistemas', 'parent_code' => 'TECH'],
        ], suspended: true),
    ]);
    foreach (range(1, 3) as $index) {
        $createEmployee([$position('SYSTEMS', 'Gerencia de Sistemas', [
            ...$directionPath,
            ['code' => 'SYSTEMS', 'name' => 'Gerencia de Sistemas', 'parent_code' => 'TECH'],
        ])]);
    }
    foreach (range(1, 2) as $index) {
        $createEmployee([$position('CONTROL', 'Gerencia de Control de Gestión', [
            ...$directionPath,
            ['code' => 'CONTROL', 'name' => 'Gerencia de Control de Gestión', 'parent_code' => 'TECH'],
        ])]);
    }

    $dashboard = app(HumanResourcesDashboard::class)->people('0000000001');
    $technology = collect($dashboard['directions'])->sole('key', 'TECH');
    $gerencias = collect($technology['children'])->keyBy('key');

    expect($technology['total'])->toBe(15)
        ->and($technology['directFixed'])->toBe(4)
        ->and($gerencias['NETWORK']['total'])->toBe(6)
        ->and($gerencias['SYSTEMS']['total'])->toBe(3)
        ->and($gerencias['CONTROL']['total'])->toBe(2);
});

it('keeps nested locations visible and leaves conflicting departments pending confirmation', function (): void {
    $direction = [
        ['code' => 'EDU', 'name' => 'Dirección de Educación'],
    ];
    PayrollEmployee::factory()->create([
        'employment_status' => 'AC',
        'positions' => [[
            'is_primary' => true,
            'work_location_direction_code' => 'EDU',
            'work_location_direction_name' => 'Dirección de Educación',
            'work_location_path' => [
                ...$direction,
                ['code' => 'OFFICE', 'name' => 'Despacho', 'parent_code' => 'EDU'],
                ['code' => 'SCHOOL', 'name' => 'Escuela', 'parent_code' => 'OFFICE'],
            ],
        ]],
    ]);
    PayrollEmployee::factory()->create([
        'employment_status' => 'AC',
        'positions' => [
            [
                'is_primary' => true,
                'work_location_direction_code' => 'EDU',
                'work_location_direction_name' => 'Dirección de Educación',
                'work_location_path' => [
                    ...$direction,
                    ['code' => 'OFFICE', 'name' => 'Despacho', 'parent_code' => 'EDU'],
                    ['code' => 'PROGRAMS', 'name' => 'Programas', 'parent_code' => 'OFFICE'],
                ],
            ],
            [
                'is_primary' => true,
                'work_location_direction_code' => 'EDU',
                'work_location_direction_name' => 'Dirección de Educación',
                'work_location_path' => [
                    ...$direction,
                    ['code' => 'OFFICE', 'name' => 'Despacho', 'parent_code' => 'EDU'],
                    ['code' => 'ADMIN', 'name' => 'Administración', 'parent_code' => 'OFFICE'],
                ],
            ],
        ],
    ]);

    $education = collect(app(HumanResourcesDashboard::class)->people('0000000001')['directions'])
        ->sole('key', 'EDU');
    $office = collect($education['children'])->sole('key', 'OFFICE');
    $pending = collect($office['children'])->sole('name', 'Dependencia por confirmar');
    $school = collect($office['children'])->sole('key', 'SCHOOL');

    expect($education['total'])->toBe(2)
        ->and($school['total'])->toBe(1)
        ->and($pending['total'])->toBe(1);
});

test('human resources users with payroll access see only authorized monthly aggregates', function () {
    $this->seed([RolesAndPermissionsSeeder::class, PayrollDemoPermissionsSeeder::class]);
    $user = User::factory()->create()->givePermissionTo([
        'payroll.employees.view',
        'payroll.receipts.view-any',
    ]);
    $employee = PayrollEmployee::factory()->create();

    foreach ([
        ['source_id' => 'receipt-1', 'net_total' => 100],
        ['source_id' => 'receipt-2', 'net_total' => 200],
        ['source_id' => 'receipt-3', 'net_total' => 900, 'source_status' => 2, 'publication_status' => 'pending'],
    ] as $receipt) {
        PayrollReceipt::query()->create([
            'entity_code' => $employee->entity_code,
            'source_id' => $receipt['source_id'],
            'source_payroll_id' => 'payroll-1',
            'payroll_employee_id' => $employee->id,
            'fiscal_year' => 2026,
            'payroll_code' => '100',
            'payroll_name' => 'Nómina mensual',
            'period' => '202611',
            'payment_date' => '2026-11-15',
            'source_status' => $receipt['source_status'] ?? 3,
            'item_count' => 1,
            'net_total' => $receipt['net_total'],
            'publication_status' => $receipt['publication_status'] ?? 'published',
        ]);
    }

    $this->actingAs($user)
        ->get(route('dashboard', ['view' => 'payroll', 'month' => '2026-11']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('canViewPayroll', true)
            ->where('humanResourcesView', 'payroll')
            ->missing('peopleDashboard')
            ->has('payrollMonths')
            ->where('payrollDashboard.month', '2026-11')
            ->where('payrollDashboard.summary.net', 300)
            ->where('payrollDashboard.summary.receiptCount', 2)
            ->where('payrollDashboard.summary.payrollCount', 1)
            ->where('payrollDashboard.types.0.net', 300)
            ->where('payrollDashboard.monthly.11.label', 'NOV. 26')
            ->where('payrollDashboard.topPayrolls.0.net', 300)
            ->where('payrollMonths', ['2026-11'])
            ->reloadOnly('payrollDashboard', fn (Assert $reload) => $reload
                ->missing('peopleDashboard')
                ->missing('payrollMonths')
                ->where('payrollDashboard.month', '2026-11')));
});
