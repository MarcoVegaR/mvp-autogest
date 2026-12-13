<?php

namespace App\Services\Payroll;

use App\Models\PayrollEmployee;
use App\Models\PayrollSyncRun;
use DomainException;
use Illuminate\Support\Arr;

final class SigaPayrollImport
{
    public function employees(PayrollSyncRun $run, SyncChanges $changes, iterable $rows): array
    {
        $employees = PayrollEmployee::query()->where('entity_code', $run->entity_code)->get()->keyBy('source_person_id');
        $byNationalId = $employees->whereNotNull('national_id')->keyBy('national_id');
        $snapshot = [];
        $identityCounts = [];
        foreach ($rows as $row) {
            $id = SigaRows::key($row['person_source_id']);
            if (isset($snapshot[$id]) || $row['entity_code'] !== $run->entity_code) {
                throw new DomainException('invalid_employee_key');
            }
            $snapshot[$id] = $row;
            if ($row['national_id'] !== null && $row['national_id'] !== '') {
                $identityCounts[$row['national_id']] = ($identityCounts[$row['national_id']] ?? 0) + 1;
            }
        }
        $changes->counts['read'] = count($snapshot);
        if ($snapshot === [] && $employees->contains(fn (PayrollEmployee $employee): bool => ! $employee->historical_only)) {
            throw new DomainException('empty_employee_roster');
        }

        $excluded = [];
        $ambiguous = [];
        $observed = [];
        foreach ($snapshot as $id => $row) {
            $id = (string) $id;
            $employee = $employees->get($id);
            $reference = ['person_source_id' => $id];
            $nationalId = $row['national_id'];
            $other = $nationalId === null ? null : $byNationalId->get($nationalId);
            $links = ['payroll_employee_id' => $employee?->id];

            if (($identityCounts[$nationalId] ?? 0) > 1 || ($other !== null && $other->source_person_id !== $id)) {
                $ambiguous[] = $id;
                if ($other !== null) {
                    $ambiguous[] = $other->source_person_id;
                }
                $changes->observe('identity:'.$id, $reference, 'employee_identity_conflict', $links);
                $changes->counts['held']++;

                continue;
            }

            if ($employee === null && $row['employment_status'] === 'EG') {
                $excluded[] = hash('sha256', $id);
                $changes->counts['excluded']++;

                continue;
            }
            $changes->observe('identity:'.$id, $reference, $nationalId === null || $nationalId === '' ? 'employee_identity_incomplete' : null, $links);
            if ($employee?->presence_status === 'transferred') {
                $changes->counts['excluded']++;

                continue;
            }

            $values = Arr::only($row, ['national_id', 'name', 'employment_status']) + ['presence_status' => 'observed'];
            $values['national_id'] = $nationalId === '' ? null : $nationalId;
            if (! $employee?->historical_only) {
                $positions = json_decode($row['positions_json'] ?? 'null', true, flags: JSON_THROW_ON_ERROR);
                if (! is_array($positions) || ! array_is_list($positions)) {
                    throw new DomainException('invalid_employee_positions');
                }
                $primary = array_filter($positions, fn (array $position): bool => ($position['is_primary'] ?? false) === true);
                $changes->observe('position:'.$id, $reference, count($primary) > 1 ? 'employee_primary_position_ambiguous' : null, $links);
                $values += Arr::only($row, ['employee_number', 'hire_date']) + ['positions' => SigaRows::canonical($positions)];
            }
            $changes->counts['accepted']++;

            if ($employee === null) {
                PayrollEmployee::query()->create($values + [
                    'entity_code' => $run->entity_code, 'source_person_id' => $id, 'last_seen_sync_run_id' => $run->id,
                ]);

                continue;
            }

            $previous = $employee->getAttributes();
            $previous['positions'] = SigaRows::canonical($employee->positions);
            $previous['hire_date'] = $employee->hire_date?->toDateString();
            $changed = array_diff_key($values, array_filter($values, fn ($value, $key): bool => $value === $previous[$key], ARRAY_FILTER_USE_BOTH));
            if ($changed !== []) {
                $employee->update($changed + ['last_seen_sync_run_id' => $run->id]);
                $changes->counts['changed']++;

                $code = 'employee_changed';
                if (! $employee->historical_only && isset($changed['employment_status'])) {
                    $code = match (true) {
                        $changed['employment_status'] === 'EG' => 'employee_exit',
                        $previous['employment_status'] === 'EG' => 'employee_return',
                        default => $code,
                    };
                }
                $changes->record($code === 'employee_changed' ? 'change' : 'movement', $code, $reference, $links + [
                    'before_values' => array_intersect_key($previous, $changed), 'after_values' => $changed,
                ]);
            } else {
                $observed[] = $employee->id;
            }
            $changes->observe('absence:'.$id, $reference, null);
        }

        foreach (array_chunk($observed, 1000) as $ids) {
            PayrollEmployee::query()->whereIn('id', $ids)->toBase()->update(['last_seen_sync_run_id' => $run->id]);
        }
        foreach ($employees as $employee) {
            $id = $employee->source_person_id;
            if ($employee->presence_status === 'transferred') {
                $changes->observe('absence:'.$id, ['person_source_id' => $id], null);
            }
            if (isset($snapshot[$id]) || $employee->historical_only || $employee->presence_status === 'transferred') {
                continue;
            }
            if ($employee->presence_status !== 'unconfirmed_absence') {
                $employee->update(['presence_status' => 'unconfirmed_absence']);
                $changes->counts['changed']++;
            }
            $changes->observe('absence:'.$id, ['person_source_id' => $id], 'employee_absence_unconfirmed', ['payroll_employee_id' => $employee->id]);
        }

        return ['excluded_eg' => $excluded, 'ambiguous_owners' => array_values(array_unique($ambiguous))];
    }
}
