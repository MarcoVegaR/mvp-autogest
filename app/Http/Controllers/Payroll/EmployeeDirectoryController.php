<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payroll\EmployeeDirectoryRequest;
use App\Models\PayrollEmployee;
use App\Services\Payroll\EmployeeAccess;
use App\Services\Payroll\EmployeeDirectory;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

class EmployeeDirectoryController extends Controller
{
    private const LINK = 'link.user:id,is_active';

    private const ACTIONS = [
        'receipts' => ['payroll.receipts.view-any', 'Ver recibos'],
        'certificate' => ['payroll.certificates.view-any', 'Consultar constancia de trabajo'],
        'arc' => ['payroll.arc.view-any', 'Ver AR-C'],
        'alerts' => ['payroll.alerts.view', 'Revisar alertas'],
    ];

    public function index(EmployeeDirectoryRequest $request, EmployeeDirectory $directory): Response
    {
        $filters = array_filter($request->validated(), filled(...));
        $scope = $filters['scope'] ?? 'all';
        $query = $directory->employees($scope);
        $optionsQuery = clone $query;
        $summaryQuery = clone $query;
        $directory->filter($query, $filters);
        $actions = $this->availableActions($request);

        return Inertia::render('payroll/directory/index', [
            'employees' => $query->with(self::LINK)->orderBy('name')->orderBy('id')->paginate(25)->appends(Arr::except($filters, 'page'))
                ->through(fn (PayrollEmployee $employee): array => $directory->row($employee) + ['actions' => $this->links($actions, $employee)]),
            'canManageLink' => $request->user()->canAny(EmployeeAccess::PERMISSIONS),
            'filters' => $filters,
            'options' => fn (): array => $directory->options($optionsQuery),
            'summary' => fn (): array => $directory->summary($summaryQuery),
            'lastApplied' => $directory->latest?->finished_at?->toIso8601String(),
        ]);
    }

    public function show(EmployeeDirectoryRequest $request, EmployeeDirectory $directory, int $employee): Response
    {
        $record = $directory->employees()->with(self::LINK, 'lastSeenSyncRun:id,finished_at')->findOrFail($employee);

        return Inertia::render('payroll/directory/show', [
            'employee' => $directory->row($record) + [
                'employee_number' => $record->employee_number,
                'positions' => array_map(fn (array $position): array => Arr::only($position, [
                    'position_source_id', 'position_code', 'job_title', 'organizational_unit_name', 'is_primary', 'valid_from', 'valid_until',
                ]), $record->positions ?? []),
                'last_seen' => $record->lastSeenSyncRun?->finished_at?->toIso8601String(),
                'actions' => $this->links($this->availableActions($request), $record),
            ],
            'filters' => array_filter($request->validated(), filled(...)),
            'canManageLink' => $request->user()->canAny(EmployeeAccess::PERMISSIONS),
            'lastApplied' => $directory->latest?->finished_at?->toIso8601String(),
        ]);
    }

    private function availableActions(EmployeeDirectoryRequest $request): array
    {
        $actions = [];
        $demoRoutes = app()->environment('local', 'testing') ? config('payroll-directory.demo_routes') : [];

        foreach (self::ACTIONS as $action => [$permission, $label]) {
            $name = config("payroll-directory.routes.{$action}");
            if (! $name && isset($demoRoutes[$action])) {
                $name = $demoRoutes[$action];
                if ($action === 'certificate') {
                    $permission = 'payroll.certificates.view-any';
                }
            }

            $route = $name ? Route::getRoutes()->getByName($name) : null;
            if ($route && in_array('GET', $route->methods(), true) && $route->parameterNames() === ['employee']
                && $request->user()->can($permission)) {
                $actions[$name] = $label;
            }
        }

        return $actions;
    }

    private function links(array $actions, PayrollEmployee $employee): array
    {
        return array_map(
            fn (string $name, string $label): array => ['label' => $label, 'href' => route($name, ['employee' => $employee->id], absolute: false)],
            array_keys($actions),
            $actions,
        );
    }
}
