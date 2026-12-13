<?php

namespace App\Services\Payroll;

use App\Models\PayrollEmployee;
use App\Models\PayrollSyncRun;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class HumanResourcesDashboard
{
    public function people(string $entity): array
    {
        $latestSync = PayrollSyncRun::latestApplied($entity, 'employees')
            ->first(['finished_at', 'scope']);
        $employees = PayrollEmployee::query()
            ->where('entity_code', $entity)
            ->where('historical_only', false)
            ->where('presence_status', 'observed')
            ->get(['id', 'source_person_id', 'national_id', 'name', 'employment_status', 'hire_date', 'positions']);

        $statusLabels = [
            'AC' => 'Personal fijo',
            'CT' => 'Contratado',
            'JU' => 'Jubilado',
            'PE' => 'Pensionado',
            'PS' => 'Sobreviviente',
        ];
        $statusCounts = $employees->countBy('employment_status');
        $categories = collect($statusLabels)
            ->map(fn (string $label, string $status): array => [
                'status' => $status,
                'label' => $label,
                'count' => $statusCounts->get($status, 0),
            ])
            ->values();
        $activeObserved = $employees->whereIn('employment_status', ['AC', 'CT']);
        $ambiguousOwners = $latestSync?->scope['ambiguous_owners'] ?? [];
        $active = $activeObserved->filter(fn (PayrollEmployee $employee): bool => filled($employee->national_id)
            && filled($employee->source_person_id)
            && ! in_array($employee->source_person_id, $ambiguousOwners, true));
        $directions = [];
        $unassigned = 0;
        $tenureRanges = [
            ['key' => 'under-one', 'label' => 'Menos de 1 año', 'count' => 0],
            ['key' => 'one-to-four', 'label' => '1–4 años', 'count' => 0],
            ['key' => 'five-to-nine', 'label' => '5–9 años', 'count' => 0],
            ['key' => 'ten-to-nineteen', 'label' => '10–19 años', 'count' => 0],
            ['key' => 'twenty-plus', 'label' => '20 años o más', 'count' => 0],
        ];
        $hireDateMissingTotal = 0;

        foreach ($active as $employee) {
            if ($employee->hire_date === null) {
                $hireDateMissingTotal++;
            } else {
                $years = $this->completedServiceYears($employee->hire_date);
                $rangeIndex = match (true) {
                    $years < 1 => 0,
                    $years < 5 => 1,
                    $years < 10 => 2,
                    $years < 20 => 3,
                    default => 4,
                };
                $tenureRanges[$rangeIndex]['count']++;
            }

            $primary = collect($employee->positions ?? [])
                ->filter(fn (array $position): bool => ($position['is_primary'] ?? false) === true);

            if ($primary->isEmpty()) {
                $unassigned++;

                continue;
            }

            $activePositions = $primary
                ->reject(fn (array $position): bool => ($position['is_suspended'] ?? false) === true)
                ->values();
            $positions = $activePositions->isEmpty() ? $primary->values() : $activePositions;
            $directionCodes = $positions->pluck('work_location_direction_code')->filter()->unique()->values();

            if ($directionCodes->count() !== 1) {
                $unassigned++;

                continue;
            }

            $directionCode = $directionCodes->first();
            $directionName = $positions->first()['work_location_direction_name'] ?? null;

            if (blank($directionName)) {
                $unassigned++;

                continue;
            }

            $directions[$directionCode] ??= [
                'key' => $directionCode,
                'code' => $directionCode,
                'name' => $directionName,
                'directFixed' => 0,
                'directContracted' => 0,
                'children' => [],
            ];
            $paths = $positions->map(function (array $position) use ($directionCode): ?array {
                $path = array_values(array_filter(
                    $position['work_location_path'] ?? [],
                    fn (array $node): bool => filled($node['code'] ?? null),
                ));
                $directionIndex = array_search($directionCode, array_column($path, 'code'), true);

                return $directionIndex === false ? null : array_slice($path, $directionIndex + 1);
            });

            if ($paths->contains(fn (?array $path): bool => $path === null)) {
                $unassigned++;

                continue;
            }

            $candidatePaths = $paths->all();
            $sharedPath = $this->sharedLocationPath($candidatePaths);
            $hasUnsharedChildren = collect($candidatePaths)
                ->contains(fn (array $path): bool => count($path) > count($sharedPath));
            $status = $employee->employment_status === 'AC' ? 'fixed' : 'contracted';

            if ($hasUnsharedChildren) {
                $parentCode = $sharedPath === []
                    ? 'root'
                    : $sharedPath[array_key_last($sharedPath)]['code'];
                $sharedPath[] = [
                    'code' => 'unconfirmed:'.$directionCode.':'.$parentCode,
                    'name' => 'Dependencia por confirmar',
                ];
            }

            if ($sharedPath === []) {
                $directions[$directionCode]['direct'.ucfirst($status)]++;

                continue;
            }

            $this->addLocationAssignment($directions[$directionCode]['children'], $sharedPath, $status);
        }

        $directions = collect($directions)
            ->map(fn (array $direction): array => $this->summarizeDirection($direction))
            ->sortByDesc('total')
            ->values();
        $datedActive = $active->filter(fn (PayrollEmployee $employee): bool => $employee->hire_date !== null);
        $oldest = $datedActive->sortBy(fn (PayrollEmployee $employee): array => [
            $employee->getRawOriginal('hire_date'),
            $employee->name,
        ])->take(10);
        $newest = $datedActive->sortByDesc(fn (PayrollEmployee $employee): string => $employee->getRawOriginal('hire_date'));

        return [
            'totalObserved' => $employees->count(),
            'activeTotal' => $active->count(),
            'identityPendingTotal' => $activeObserved->count() - $active->count(),
            'categories' => $categories->all(),
            'otherStatuses' => $statusCounts->except(array_keys($statusLabels))->sum(),
            'fixedTotal' => $active->where('employment_status', 'AC')->count(),
            'contractedTotal' => $active->where('employment_status', 'CT')->count(),
            'unassignedTotal' => $unassigned,
            'hireDateMissingTotal' => $hireDateMissingTotal,
            'tenureRanges' => $tenureRanges,
            'directions' => $directions->all(),
            'directionCount' => $directions->count(),
            'oldest' => $oldest
                ->map(fn (PayrollEmployee $employee): array => $this->employeeSummary($employee))->values()->all(),
            'newest' => $newest->take(10)
                ->map(fn (PayrollEmployee $employee): array => $this->employeeSummary($employee))->values()->all(),
            'lastSync' => $latestSync?->finished_at?->toIso8601String(),
        ];
    }

    private function completedServiceYears(DateTimeInterface $hireDate): int
    {
        $today = Carbon::today();
        $years = $today->year - $hireDate->year;
        $anniversary = Carbon::instance($hireDate)->year($today->year);

        if ($anniversary->greaterThan($today)) {
            $years--;
        }

        return max($years, 0);
    }

    public function payroll(string $entity, ?string $requestedMonth): array
    {
        $today = now()->toDateString();
        $latestCompleteMonth = now()->startOfMonth()->subMonth();
        $selectedMonth = $requestedMonth === null
            ? $latestCompleteMonth
            : Carbon::createFromFormat('!Y-m', $requestedMonth);
        $selectedMonth ??= $latestCompleteMonth;
        $monthStart = $selectedMonth->copy()->startOfMonth();
        $monthEnd = $selectedMonth->copy()->endOfMonth()->min(now());
        $base = DB::table('payroll_receipts')
            ->where('entity_code', $entity)
            ->where('publication_status', 'published')
            ->where('source_status', 3)
            ->whereNotNull('payroll_employee_id')
            ->whereNotNull('payment_date')
            ->where('payment_date', '<=', $today);
        $driver = DB::connection()->getDriverName();
        $monthExpression = $driver === 'pgsql'
            ? "to_char(date_trunc('month', payment_date), 'YYYY-MM')"
            : "strftime('%Y-%m', payment_date)";
        $monthlyTotals = (clone $base)
            ->whereBetween('payment_date', [
                $monthStart->copy()->subMonths(11)->startOfMonth()->toDateString(),
                $monthEnd->toDateString(),
            ])
            ->selectRaw("{$monthExpression} AS month_key, SUM(net_total) AS net_total")
            ->groupByRaw($monthExpression)
            ->pluck('net_total', 'month_key');
        $monthly = collect(range(0, 11))
            ->map(function (int $offset) use ($monthStart, $monthlyTotals): array {
                $month = $monthStart->copy()->subMonths(11 - $offset);

                return [
                    'key' => $month->format('Y-m'),
                    'label' => mb_strtoupper($month->locale('es')->translatedFormat('M y')),
                    'net' => (float) $monthlyTotals->get($month->format('Y-m'), 0),
                ];
            });
        $periodReceipts = (clone $base)->whereBetween('payment_date', [
            $monthStart->toDateString(),
            $monthEnd->toDateString(),
        ]);
        $summary = (clone $periodReceipts)
            ->selectRaw('COUNT(*) AS receipt_count, COUNT(DISTINCT source_payroll_id) AS payroll_count, SUM(net_total) AS net_total')
            ->first();
        $types = (clone $periodReceipts)
            ->selectRaw('payroll_code, MAX(payroll_name) AS name, COUNT(*) AS receipt_count, SUM(net_total) AS net_total')
            ->groupBy('payroll_code')
            ->orderByDesc('net_total')
            ->limit(8)
            ->get()
            ->map(fn (object $row): array => [
                'code' => $row->payroll_code,
                'name' => $row->name ?: 'Tipo sin nombre',
                'receiptCount' => (int) $row->receipt_count,
                'net' => (float) $row->net_total,
            ]);
        $topPayrolls = (clone $periodReceipts)
            ->selectRaw('source_payroll_id, MAX(payroll_code) AS code, MAX(payroll_name) AS name, MIN(payment_date) AS payment_date, COUNT(*) AS receipt_count, SUM(net_total) AS net_total')
            ->groupBy('source_payroll_id')
            ->orderByDesc('net_total')
            ->limit(10)
            ->get()
            ->map(fn (object $row): array => [
                'id' => $row->source_payroll_id,
                'code' => $row->code,
                'name' => $row->name ?: 'Nómina sin nombre',
                'paymentDate' => $row->payment_date,
                'receiptCount' => (int) $row->receipt_count,
                'net' => (float) $row->net_total,
            ]);
        $lastSync = PayrollSyncRun::latestApplied($entity, 'receipts')->first(['finished_at']);

        return [
            'month' => $selectedMonth->format('Y-m'),
            'monthly' => $monthly->all(),
            'summary' => [
                'net' => (float) ($summary->net_total ?? 0),
                'receiptCount' => (int) ($summary->receipt_count ?? 0),
                'payrollCount' => (int) ($summary->payroll_count ?? 0),
            ],
            'types' => $types->all(),
            'topPayrolls' => $topPayrolls->all(),
            'lastSync' => $lastSync?->finished_at?->toIso8601String(),
        ];
    }

    public function payrollMonths(string $entity): array
    {
        $driver = DB::connection()->getDriverName();
        $monthExpression = $driver === 'pgsql'
            ? "date_trunc('month', payment_date)::date"
            : "date(payment_date, 'start of month')";

        return DB::table('payroll_receipts')
            ->where('entity_code', $entity)
            ->where('publication_status', 'published')
            ->where('source_status', 3)
            ->whereNotNull('payroll_employee_id')
            ->whereNotNull('payment_date')
            ->where('payment_date', '<=', now()->toDateString())
            ->where('payment_date', '<', now()->startOfMonth()->toDateString())
            ->selectRaw("DISTINCT {$monthExpression} AS month_key")
            ->orderByDesc('month_key')
            ->pluck('month_key')
            ->map(fn (string $month): string => substr($month, 0, 7))
            ->all();
    }

    private function sharedLocationPath(array $paths): array
    {
        if ($paths === []) {
            return [];
        }

        $shared = [];
        $first = $paths[0];
        foreach ($first as $index => $node) {
            foreach (array_slice($paths, 1) as $path) {
                if (($path[$index]['code'] ?? null) !== ($node['code'] ?? null)) {
                    return $shared;
                }
            }

            $shared[] = $node;
        }

        return $shared;
    }

    private function addLocationAssignment(array &$nodes, array $path, string $status): void
    {
        $node = array_shift($path);
        $code = (string) $node['code'];
        $nodes[$code] ??= [
            'key' => $code,
            'name' => $node['name'] ?? 'Dependencia sin nombre',
            'directFixed' => 0,
            'directContracted' => 0,
            'children' => [],
        ];

        if ($path === []) {
            $nodes[$code]['direct'.ucfirst($status)]++;

            return;
        }

        $this->addLocationAssignment($nodes[$code]['children'], $path, $status);
    }

    private function summarizeDirection(array $direction): array
    {
        $children = collect($direction['children'])
            ->map(fn (array $node): array => $this->summarizeLocationNode($node))
            ->sortByDesc('total')
            ->values();
        $fixed = $direction['directFixed'] + $children->sum('fixed');
        $contracted = $direction['directContracted'] + $children->sum('contracted');

        return [
            'key' => $direction['key'],
            'code' => $direction['code'],
            'name' => $direction['name'],
            'fixed' => $fixed,
            'contracted' => $contracted,
            'total' => $fixed + $contracted,
            'directFixed' => $direction['directFixed'],
            'directContracted' => $direction['directContracted'],
            'children' => $children->all(),
        ];
    }

    private function summarizeLocationNode(array $node): array
    {
        $children = collect($node['children'])
            ->map(fn (array $child): array => $this->summarizeLocationNode($child))
            ->sortByDesc('total')
            ->values();
        $fixed = $node['directFixed'] + $children->sum('fixed');
        $contracted = $node['directContracted'] + $children->sum('contracted');

        return [
            'key' => $node['key'],
            'code' => str_starts_with($node['key'], 'unconfirmed:') ? null : $node['key'],
            'name' => $node['name'],
            'fixed' => $fixed,
            'contracted' => $contracted,
            'total' => $fixed + $contracted,
            'directFixed' => $node['directFixed'],
            'directContracted' => $node['directContracted'],
            'children' => $children->all(),
        ];
    }

    private function employeeSummary(PayrollEmployee $employee): array
    {
        $primary = collect($employee->positions ?? [])
            ->filter(fn (array $position): bool => ($position['is_primary'] ?? false) === true);

        return [
            'id' => $employee->id,
            'name' => $employee->name ?: 'Nombre no disponible',
            'hireDate' => $employee->hire_date?->toDateString(),
            'unit' => $primary->count() === 1 ? $primary->first()['organizational_unit_name'] ?? null : null,
        ];
    }
}
