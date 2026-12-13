<?php

namespace App\Services\Payroll;

use App\Enums\SigaDataset;
use App\Models\PayrollEmployee;
use App\Models\PayrollSyncRun;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class EmployeeDirectory
{
    public const TYPES = [
        'fixed' => 'Personal Fijo',
        'contracted' => 'Contratado',
        'pensioner' => 'Pensionado',
        'retired' => 'Jubilado',
        'survivor' => 'Sobreviviente',
    ];

    private const POSITIONS = [
        'unit' => ['organizational_unit_code', 'organizational_unit_name'],
    ];

    private readonly array $categories;

    public readonly ?PayrollSyncRun $latest;

    public function __construct()
    {
        $this->categories = array_filter(config('payroll-directory.categories'), fn (array $category): bool => isset(self::TYPES[$category['type'] ?? '']));
        $this->latest = PayrollSyncRun::latestApplied(config('siga.entity'), SigaDataset::Employees->value)->first(['id', 'finished_at', 'scope']);
    }

    /** @return Builder<PayrollEmployee> */
    public function employees(string $scope = 'all'): Builder
    {
        $query = PayrollEmployee::query()
            ->where('entity_code', config('siga.entity'))
            ->whereIn('employment_status', array_keys($this->categories));
        if ($scope === 'all') {
            return $query;
        }

        $query->where('historical_only', false)->where('presence_status', 'observed');

        if ($scope === 'observed') {
            return $query;
        }

        $query->whereNotNull('national_id')->where('national_id', '<>', '')->where('source_person_id', '<>', '')
            ->whereNotIn('source_person_id', $this->latest?->scope['ambiguous_owners'] ?? []);

        if ($scope === 'active') {
            return $query->whereIn('employment_status', ['AC', 'CT']);
        }

        $operational = array_filter($this->categories, fn (array $category): bool => ($category['operational'] ?? false) === true);

        return $query->whereIn('employment_status', array_diff(array_keys($operational), ['EG']))
            ->whereHas('receipts', fn (Builder $receipts) => $receipts->published());
    }

    /** @param Builder<PayrollEmployee> $query */
    public function filter(Builder $query, array $filters): void
    {
        $postgres = $query->getModel()->getConnection()->getDriverName() === 'pgsql';
        $positions = $postgres ? 'jsonb_array_elements(positions) AS position' : 'json_each(positions) AS position';
        $primary = $postgres ? "position.value -> 'is_primary' = 'true'::jsonb" : "json_type(position.value, '$.is_primary') = 'true'";
        $notSuspended = $postgres
            ? "position.value -> 'is_suspended' IS DISTINCT FROM 'true'::jsonb"
            : "COALESCE(json_type(position.value, '$.is_suspended'), '') <> 'true'";
        $hasActivePrimary = "EXISTS (SELECT 1 FROM {$positions} WHERE {$primary} AND {$notSuspended})";
        $candidate = "{$primary} AND (NOT {$hasActivePrimary} OR {$notSuspended})";

        if (filled($filters['search'] ?? null)) {
            $search = $filters['search'];
            $pattern = '%'.strtr(Str::lower($search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(function (Builder $query) use ($search, $pattern, $postgres): void {
                $name = $postgres ? 'unaccent(lower(name)) LIKE unaccent(?)' : 'lower(name) LIKE ?';
                $query->where('national_id', $search)
                    ->orWhereRaw("{$name} ESCAPE '!'", [$pattern])
                    ->orWhereRaw("lower(employee_number) LIKE ? ESCAPE '!'", [$pattern]);
            });
        }
        if (filled($filters['type'] ?? null)) {
            $mapped = array_filter($this->categories, fn (array $category): bool => in_array($category['type'], $filters['type'], true));
            $query->whereIn('employment_status', array_keys($mapped));
        }
        if (filled($filters['status'] ?? null)) {
            $query->whereIn('employment_status', $filters['status']);
        }

        if (filled($filters['location_direction'] ?? null)) {
            $direction = $postgres
                ? "position.value ->> 'work_location_direction_code'"
                : "json_extract(position.value, '$.work_location_direction_code')";
            $query->whereRaw(
                "EXISTS (SELECT 1 FROM {$positions} WHERE {$candidate} AND {$direction} = ?)",
                [$filters['location_direction']],
            );
        }

        if (filled($filters['location_node'] ?? null)) {
            $locationPath = $postgres
                ? "CROSS JOIN LATERAL jsonb_array_elements(position.value -> 'work_location_path') AS location_node"
                : "JOIN json_each(json_extract(position.value, '$.work_location_path')) AS location_node ON true";
            $code = $postgres
                ? "location_node.value ->> 'code'"
                : "json_extract(location_node.value, '$.code')";
            $directionCondition = '';
            $bindings = [$filters['location_node']];
            $directCondition = '';

            if (filled($filters['location_direction'] ?? null)) {
                $direction = $postgres
                    ? "position.value ->> 'work_location_direction_code'"
                    : "json_extract(position.value, '$.work_location_direction_code')";
                $directionCondition = " AND {$direction} = ?";
                $bindings[] = $filters['location_direction'];
            }

            if (($filters['location_direct'] ?? false) === true || ($filters['location_direct'] ?? null) === '1') {
                $workLocation = $postgres
                    ? "position.value ->> 'work_location_code'"
                    : "json_extract(position.value, '$.work_location_code')";
                $directCondition = " AND {$workLocation} = ?";
                $bindings[] = $filters['location_node'];
            }

            $query->whereRaw(
                "EXISTS (SELECT 1 FROM {$positions} {$locationPath} WHERE {$candidate} AND {$code} = ?{$directionCondition}{$directCondition})",
                $bindings,
            );
        }

        if (($filters['location_unconfirmed'] ?? false) === true || ($filters['location_unconfirmed'] ?? null) === '1') {
            $isSuspended = $postgres
                ? "position.value -> 'is_suspended' = 'true'::jsonb"
                : "json_type(position.value, '$.is_suspended') = 'true'";
            $directionCode = $postgres
                ? "NULLIF(position.value ->> 'work_location_direction_code', '')"
                : "NULLIF(json_extract(position.value, '$.work_location_direction_code'), '')";
            $directionName = $postgres
                ? "NULLIF(position.value ->> 'work_location_direction_name', '')"
                : "NULLIF(json_extract(position.value, '$.work_location_direction_name'), '')";
            $locationPath = $postgres
                ? "CROSS JOIN LATERAL jsonb_array_elements(CASE WHEN jsonb_typeof(position.value -> 'work_location_path') = 'array' THEN position.value -> 'work_location_path' ELSE '[]'::jsonb END) AS location_node"
                : "JOIN json_each(CASE WHEN json_type(position.value, '$.work_location_path') = 'array' THEN json_extract(position.value, '$.work_location_path') ELSE '[]' END) AS location_node ON true";
            $pathCode = $postgres
                ? "location_node.value ->> 'code'"
                : "json_extract(location_node.value, '$.code')";
            $query->whereRaw(
                "(NOT EXISTS (SELECT 1 FROM {$positions} WHERE {$primary})"
                    ." OR (SELECT COUNT(DISTINCT {$directionCode}) FROM {$positions} WHERE {$candidate}) <> 1"
                    ." OR EXISTS (SELECT 1 FROM {$positions} WHERE {$candidate} AND ({$directionCode} IS NULL OR {$directionName} IS NULL"
                    ." OR NOT EXISTS (SELECT 1 FROM {$positions} {$locationPath} WHERE {$primary} AND {$pathCode} = {$directionCode}))))",
            );
        }

        $positionFilters = Arr::only(array_filter($filters), array_keys(self::POSITIONS));
        if ($positionFilters === []) {
            return;
        }

        $expression = fn (string $field): string => $postgres ? "(position.value ->> '{$field}')" : "json_extract(position.value, '$.{$field}')";
        $predicates = [];
        $values = [];
        foreach ($positionFilters as $filter => $value) {
            [$code, $name] = array_map($expression, self::POSITIONS[$filter]);
            $placeholders = implode(', ', array_fill(0, count($value), '?'));
            $predicates[] = "(CASE WHEN NULLIF({$code}, '') IS NULL THEN 'name:' || {$name} ELSE 'code:' || {$code} END) IN ({$placeholders})";
            array_push($values, ...$value);
        }
        $conditions = implode(' AND ', $predicates);

        $query->whereRaw("(SELECT COUNT(*) FROM {$positions} WHERE {$primary}) = 1")
            ->whereRaw("EXISTS (SELECT 1 FROM {$positions} WHERE {$primary} AND {$conditions})", $values);
    }

    /** @param Builder<PayrollEmployee> $query */
    public function options(Builder $query): array
    {
        $options = ['unit' => [], 'type' => []];
        foreach ($this->categories as $category) {
            $type = $category['type'];
            $options['type'][$type] = self::TYPES[$type];
        }

        foreach ($query->select('positions')->toBase()->cursor() as $employee) {
            $positions = is_array($employee->positions)
                ? $employee->positions
                : json_decode((string) ($employee->positions ?? '[]'), true);
            $positions = array_values(array_filter(
                is_array($positions) ? $positions : [],
                fn (array $position): bool => ($position['is_primary'] ?? false) === true,
            ));
            if (count($positions) !== 1) {
                continue;
            }
            $position = $positions[0];
            foreach (self::POSITIONS as $filter => [$code, $name]) {
                if (filled($position[$name] ?? null)) {
                    $key = filled($position[$code] ?? null) ? 'code:'.$position[$code] : 'name:'.$position[$name];
                    $options[$filter][$key] = $position[$name];
                }
            }
        }

        foreach ($options as &$group) {
            asort($group, SORT_NATURAL | SORT_FLAG_CASE);
            $group = $this->choices($group);
        }

        return $options;
    }

    /** @param Builder<PayrollEmployee> $query
     * @return array{total: int, fixed: int, contracted: int, other: int}
     */
    public function summary(Builder $query): array
    {
        $counts = $query->selectRaw(
            'COUNT(*) AS total, '
                .'SUM(CASE WHEN employment_status = ? THEN 1 ELSE 0 END) AS fixed, '
                .'SUM(CASE WHEN employment_status = ? THEN 1 ELSE 0 END) AS contracted, '
                .'SUM(CASE WHEN employment_status NOT IN (?, ?) THEN 1 ELSE 0 END) AS other',
            ['AC', 'CT', 'AC', 'CT'],
        )->first();

        return [
            'total' => (int) ($counts->total ?? 0),
            'fixed' => (int) ($counts->fixed ?? 0),
            'contracted' => (int) ($counts->contracted ?? 0),
            'other' => (int) ($counts->other ?? 0),
        ];
    }

    public function row(PayrollEmployee $employee): array
    {
        $primary = $this->primary($employee);
        $position = count($primary) === 1 ? $primary[0] : [];
        $type = $this->categories[$employee->employment_status]['type'] ?? null;
        $ambiguousIdentity = in_array($employee->source_person_id, $this->latest?->scope['ambiguous_owners'] ?? [], true);

        return [
            ...$employee->only(['id', 'name', 'national_id', 'employment_status', 'historical_only']),
            'hire_date' => $employee->hire_date?->toDateString(),
            'employee_type' => $type === null ? null : self::TYPES[$type],
            'contract_unconfirmed' => $employee->employment_status === 'CT',
            'presence' => $employee->presence_status === 'observed' && $ambiguousIdentity ? 'unconfirmed_identity' : $employee->presence_status,
            'unit' => $position['organizational_unit_name'] ?? null,
            'location' => $position['work_location_name'] ?? null,
            'job' => $position['job_title'] ?? null,
            'ambiguous_position' => count($primary) > 1,
            'link' => $employee->link === null ? null : [
                'active_account' => $employee->link->user?->is_active,
                'access_enabled' => $employee->link->access_enabled,
            ],
        ];
    }

    private function primary(PayrollEmployee $employee): array
    {
        return array_values(array_filter($employee->positions ?? [], fn (array $position): bool => ($position['is_primary'] ?? false) === true));
    }

    private function choices(array $labels): array
    {
        return array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label], array_keys($labels), $labels);
    }
}
