<?php

namespace App\Services\Payroll;

use App\Models\PayrollArcCertificate;
use App\Models\PayrollArcMonthly;
use App\Models\PayrollEmployee;
use App\Models\PayrollReceipt;
use App\Models\PayrollReceiptItem;
use App\Models\PayrollSyncRun;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\LazyCollection;

final class SigaDocumentImport
{
    private const string AcceptedEmployerDifference = 'accepted_employer_difference';

    private const RECEIPT_FIELDS = [
        'receipt_source_id' => 'source_id', 'payroll_source_id' => 'source_payroll_id',
        'person_source_id' => 'source_person_id',
        'exercise' => 'fiscal_year', 'payroll_status' => 'source_status',
        'total_assignments' => 'assignments_total', 'total_deductions' => 'deductions_total',
        'total_employee_withholdings' => 'withholdings_total',
        'total_employer_contributions' => 'employer_contributions_total', 'net_pay' => 'net_total',
    ];

    private const ITEM_FIELDS = [
        'item_source_id' => 'source_id', 'concept_name' => 'description',
        'employee_withholding_amount' => 'withholding_amount',
    ];

    private const RECEIPT_PARENT = [
        'entity_code', 'receipt_source_id', 'payroll_source_id', 'person_source_id', 'national_id',
        'position_code', 'exercise', 'payroll_code', 'period', 'payroll_status', 'item_count',
    ];

    public function apply(PayrollSyncRun $run, SyncChanges $changes, PayrollSyncRun $roster, array $views): array
    {
        $receipts = $run->dataset === 'receipts';
        $payrollRunStatus = [];
        if ($receipts) {
            foreach (SigaRows::read($views['payroll_runs'], 'payroll_runs', 'payroll_source_id') as $payrollRun) {
                $payrollRunStatus[SigaRows::key($payrollRun['payroll_source_id'])] = $payrollRun;
            }
            $scope = $this->applyPayrollRunStatuses($run, $changes, $payrollRunStatus);
            $documents = SigaRows::documents(
                SigaRows::read($views['receipts'], 'receipts', 'receipt_source_id'),
                SigaRows::read($views['receipt_items'], 'receipt_items', 'receipt_source_id', 'item_order'),
                fn (array $row): string => SigaRows::key($row['receipt_source_id']),
            );
        } else {
            $documents = SigaRows::arcReportDocuments(
                SigaRows::read($views['arc_report'], 'arc_report', 'source_document_key', 'source_row_order'),
            );
        }
        $employees = PayrollEmployee::query()->where('entity_code', $run->entity_code)
            ->with('historicalAdmissions:id,payroll_employee_id,fiscal_year')
            ->get(['id', 'source_person_id', 'national_id', 'presence_status', 'historical_only'])->keyBy('source_person_id');
        $eg = array_fill_keys($roster->scope['excluded_eg'] ?? [], true);
        $ambiguous = array_fill_keys($roster->scope['ambiguous_owners'] ?? [], true);
        $seenItems = [];

        foreach (LazyCollection::make(fn () => $documents)->chunk($receipts ? 350 : 80) as $batch) {
            $existing = $receipts
                ? PayrollReceipt::query()->where('entity_code', $run->entity_code)->whereIn('source_id', $batch->keys()->all())->with('items')->get()->keyBy('source_id')
                : collect();
            if (! $receipts) {
                $existing = PayrollArcCertificate::query()->where('entity_code', $run->entity_code)
                    ->whereIn('source_document_key', $batch->keys()->all())
                    ->with('monthlies')->get()->keyBy('source_document_key');
            }

            $newDetails = [];
            $removeDetails = [];
            $newDocuments = [];
            foreach ($batch as $id => [$header, $details]) {
                $changes->counts['read'] += (int) ($header !== null);
                $changes->counts['details_read'] += count($details);
                foreach ($receipts ? $details : [] as $line) {
                    $item = SigaRows::key($line['item_source_id']);
                    if (isset($seenItems[$item])) {
                        throw new DomainException('duplicate_receipt_item_key');
                    }
                    $seenItems[$item] = true;
                }

                $row = $header ?? $details[0];
                $person = $row['person_source_id'];
                $employee = $employees->get($person);
                $year = $receipts ? $row['exercise'] : $row['tax_year'];
                $reference = $receipts
                    ? ['receipt_source_id' => (string) $id]
                    : ['source_document_key' => (string) $id, 'person_source_id' => $person, 'tax_year' => $year];
                $document = $existing->get($id);
                $ownerConflict = $document?->source_person_id !== null && $document->source_person_id !== $person;
                $links = ['payroll_employee_id' => $document?->payroll_employee_id ?? $employee?->id] + ($receipts
                    ? ['payroll_receipt_id' => $document?->id] : ['payroll_arc_certificate_id' => $document?->id]);
                $subject = 'document:'.$id;
                $scopeIssue = $this->scopeIssue($row, $run->entity_code, $receipts, $year);
                if ($scopeIssue === null && ! $ownerConflict && ($employee?->presence_status === 'transferred'
                    || ($employee === null && isset($eg[hash('sha256', (string) $person)]))
                    || ($employee?->historical_only && ! $employee->historicalAdmissions->contains('fiscal_year', (int) $year))
                    || ($document instanceof PayrollReceipt && $document->publication_status === 'withdrawn'))) {
                    $changes->counts['excluded']++;
                    $changes->observe($subject, $reference, null);

                    continue;
                }

                $issue = $scopeIssue ?? match (true) {
                    $ownerConflict, isset($ambiguous[$person]), $document?->payroll_employee_id !== null
                        && $employee !== null && $document->payroll_employee_id !== $employee->id => 'document_identity_conflict',
                    $employee === null, $employee->national_id === null, $employee->national_id === '',
                    $row['national_id'] !== $employee->national_id => 'document_employee_pending',
                    $header === null => 'document_orphan_details',
                    default => $receipts
                        ? $this->receiptIssue($header, $details, (int) $row['payroll_status'] === 3, (int) $row['payroll_status'] === 2)
                        : $this->arcIssue($header, $details),
                };
                $acceptedDifference = $issue === self::AcceptedEmployerDifference;
                $incident = $acceptedDifference ? 'receipt_employer_contribution_mismatch' : $issue;
                $incidentReference = $reference;
                if (str_starts_with($incident ?? '', 'receipt_') && $header !== null) {
                    $incidentReference['receipt_context'] = SigaRows::receiptContext($header);
                }
                $changes->observe($subject, $incidentReference, $incident, $links);
                if ($issue !== null && ! $acceptedDifference) {
                    $changes->counts[$issue === 'document_employee_pending' ? 'pending' : 'held']++;
                    if ($document instanceof PayrollReceipt && in_array($document->publication_status, ['published', 'pending'], true)) {
                        $document->update(['publication_status' => 'held']);
                        $changes->counts['changed']++;
                    } elseif ($document instanceof PayrollArcCertificate && ! $document->held) {
                        $document->update(['held' => true]);
                        $changes->counts['changed']++;
                    }

                    continue;
                }

                $changes->counts['accepted']++;
                if ($receipts) {
                    $values = $this->rename($header, self::RECEIPT_FIELDS);
                    $values['fiscal_year'] = (int) $values['fiscal_year'];
                    $values['publication_status'] = (int) $values['source_status'] === 3 ? 'published' : 'pending';
                    $lines = array_map(fn (array $line): array => $this->rename(
                        Arr::except($line, array_diff(self::RECEIPT_PARENT, ['entity_code'])), self::ITEM_FIELDS,
                    ), $details);
                } else {
                    $values = Arr::only($header, ['entity_code', 'national_id', 'annual_listed_remuneration', 'annual_income_tax_withheld']) + [
                        'source_person_id' => $person,
                        'source_document_key' => $id,
                        'tax_year' => (int) $year,
                        'data_status' => 'SIGA_OPCION_40',
                        'held' => false, 'source_data' => SigaRows::canonical($header),
                    ];
                    $lines = array_map(fn (array $line): array => [
                        'payment_month' => (int) $line['payment_month'],
                        'source_order' => (int) $line['source_row_order'],
                        'first_payment_date' => null,
                        'last_payment_date' => null,
                        'listed_remuneration' => $line['listed_remuneration'],
                        'income_tax_withheld' => $line['income_tax_withheld'],
                        'source_data' => SigaRows::canonical($line),
                    ], $details);
                }
                $values['payroll_employee_id'] = $employee->id;
                if ($document === null) {
                    $newDocuments[] = [$values, $lines];

                    continue;
                }
                $this->update($document, $values, $lines, $receipts ? 'items' : 'monthlies', $receipts ? 'payroll_receipt_id' : 'payroll_arc_certificate_id',
                    $run, $changes, $reference, $newDetails, $removeDetails);
            }

            if ($newDocuments !== []) {
                $this->insert($newDocuments, $run, $receipts, $newDetails);
            }
            $model = $receipts ? PayrollReceiptItem::class : PayrollArcMonthly::class;
            foreach (array_chunk($removeDetails, 800) as $ids) {
                $model::query()->whereIn('id', $ids)->delete();
            }
            foreach (array_chunk($newDetails, 75) as $rows) {
                $model::query()->insert($rows);
            }
        }

        return $scope ?? [];
    }

    private function scopeIssue(array $row, string $entity, bool $receipts, ?string $year): ?string
    {
        if ($row['entity_code'] !== $entity) {
            return 'document_entity_conflict';
        }
        if (! preg_match('/^20\d{2}$/D', (string) $year) || (int) $year < ($receipts ? 2026 : 2025)
            || ($receipts && ! in_array((int) $row['payroll_status'], [2, 3], true))
            || (! $receipts && $row['administrative_unit_code'] !== '0000001800')) {
            return 'document_scope_conflict';
        }

        return null;
    }

    private function receiptIssue(array $header, array $details, bool $validateTotals = true, bool $allowIncompleteDetails = false): ?string
    {
        if ($header['payroll_source_id'] === null || $header['payroll_code'] === null || $header['period'] === null
            || $header['period_start'] === null || $header['period_end'] === null || $header['period_start'] > $header['period_end']
            || ($header['bank_account_masked'] !== null && ! preg_match('/^.{4}\*{12}.{4}$/uD', $header['bank_account_masked']))) {
            return 'receipt_invalid_header';
        }
        if ((! $allowIncompleteDetails && $details === [])
            || (! $allowIncompleteDetails && count($details) !== (int) $header['item_count'])) {
            return 'receipt_item_count';
        }
        $orders = [];
        foreach ($details as $line) {
            foreach (self::RECEIPT_PARENT as $field) {
                if ($line[$field] !== $header[$field]) {
                    return 'receipt_detail_parent_conflict';
                }
            }
            $order = (int) $line['item_order'];
            if ($order < 1 || $order > count($details) || isset($orders[$order])) {
                return 'receipt_item_order';
            }
            $orders[$order] = true;
        }
        if (! $validateTotals) {
            return null;
        }

        $amounts = [
            'total_assignments' => 'assignment_amount', 'total_deductions' => 'deduction_amount',
            'total_employee_withholdings' => 'employee_withholding_amount', 'total_employer_contributions' => 'employer_contribution_amount',
        ];
        $acceptedEmployerDifference = false;
        foreach ($amounts as $headerField => $lineField) {
            $values = array_column($details, $lineField);
            $employer = $headerField === 'total_employer_contributions';
            $code = $employer ? 'receipt_employer_contribution_mismatch' : 'receipt_amount_mismatch';
            if (! $this->finite($header[$headerField]) || ! array_all($values, $this->finite(...))) {
                return $code;
            }

            $total = array_sum($values);
            if (round((float) $header[$headerField], 2) !== round($total, 2)) {
                if (! $employer || abs(round((float) $header[$headerField] * 100) - round($total * 100)) !== 1.0) {
                    return $code;
                }

                $acceptedEmployerDifference = true;
            }
        }
        $net = (float) $header['total_assignments'] - (float) $header['total_deductions'] - (float) $header['total_employee_withholdings'];
        if ($header['net_pay'] === null || ! $this->finite($header['net_pay']) || round($net, 2) !== round((float) $header['net_pay'], 2)) {
            return 'receipt_net_mismatch';
        }

        return $acceptedEmployerDifference ? self::AcceptedEmployerDifference : null;
    }

    /**
     * @param  array<string, array<string, mixed>>  $payrollRuns
     */
    private function applyPayrollRunStatuses(PayrollSyncRun $run, SyncChanges $changes, array $payrollRuns): array
    {
        $hiddenRuns = [];
        foreach ($payrollRuns as $payrollSourceId => $payrollRun) {
            $reference = [
                'payroll_source_id' => $payrollSourceId,
                'payroll_code' => $payrollRun['payroll_code'],
                'period' => $payrollRun['period'],
                'exercise' => $payrollRun['exercise'],
                'payroll_status' => (int) $payrollRun['payroll_status'],
                'receipt_count' => (int) $payrollRun['receipt_count'],
            ];
            $subject = 'payroll-regression:'.$payrollSourceId;
            $receipts = PayrollReceipt::query()
                ->where('entity_code', $run->entity_code)
                ->where('source_payroll_id', $payrollSourceId)
                ->where('publication_status', 'published');
            $wasPublished = (clone $receipts)->where('source_status', 3)->exists();

            if ((int) $payrollRun['payroll_status'] === 1) {
                if ($wasPublished) {
                    $receipts->update([
                        'publication_status' => 'held',
                        'source_status' => 1,
                        'sync_run_id' => $run->id,
                        'updated_at' => now(),
                    ]);
                    $changes->observe($subject, $reference, 'receipt_payroll_regressed');
                }

                continue;
            }

            $changes->observe($subject, $reference, null);
            if ((int) $payrollRun['payroll_status'] === 2) {
                $hiddenRuns[] = $reference;
            }
        }

        $changes->counts['not_visible_to_workers'] = array_sum(array_column($hiddenRuns, 'receipt_count'));

        return ['not_visible_to_workers' => $hiddenRuns];
    }

    private function finite(mixed $value): bool
    {
        return $value === null || (is_numeric($value) && is_finite((float) $value));
    }

    private function arcIssue(array $header, array $details): ?string
    {
        if ($details === [] || $header['source_document_key'] !== implode(':', [
            $header['tax_year'], $header['payroll_code'], trim($header['national_id']),
        ])) {
            return 'arc_report_identity';
        }

        $seenOrders = [];
        foreach ($details as $line) {
            foreach ([
                'source_document_key', 'entity_code', 'administrative_unit_code',
                'person_source_id', 'national_id', 'tax_year', 'payroll_code',
            ] as $field) {
                if ($line[$field] !== $header[$field]) {
                    return 'arc_month_conflict';
                }
            }

            foreach (['annual_listed_remuneration', 'annual_income_tax_withheld'] as $field) {
                if ($line[$field] !== $header[$field]) {
                    return 'arc_report_total_conflict';
                }
            }

            $month = (int) $line['payment_month'];
            $order = (int) $line['source_row_order'];
            if ($month < 1 || $month > 12 || isset($seenOrders[$order]) || $order < 1) {
                return 'arc_month_conflict';
            }

            $seenOrders[$order] = true;
        }

        foreach (['listed_remuneration', 'income_tax_withheld', 'withholding_rate_or_quantity'] as $field) {
            if (! array_all(array_column($details, $field), fn ($value): bool => $value === null || $this->isCents((string) $value))) {
                return 'arc_invalid_report_amount';
            }
        }
        foreach (['annual_listed_remuneration', 'annual_income_tax_withheld'] as $field) {
            if ($header[$field] !== null && ! $this->isCents((string) $header[$field])) {
                return 'arc_invalid_report_total';
            }
        }

        return null;
    }

    private function isCents(string $value): bool
    {
        return preg_match('/^-?\d{1,14}(\.\d{1,2})?$/D', $value) === 1;
    }

    private function cents(string $value): int
    {
        [$integer, $fraction] = array_pad(explode('.', ltrim($value, '-')), 2, '');

        return ((int) $integer * 100 + (int) str_pad($fraction, 2, '0')) * (str_starts_with($value, '-') ? -1 : 1);
    }

    private function rename(array $attributes, array $fields): array
    {
        $renamed = [];
        foreach ($attributes as $key => $value) {
            $renamed[$fields[$key] ?? $key] = $value;
        }

        return $renamed;
    }

    private function insert(array $documents, PayrollSyncRun $run, bool $receipts, array &$details): void
    {
        $model = $receipts ? PayrollReceipt::class : PayrollArcCertificate::class;
        $now = now();
        $headers = [];
        foreach ($documents as [$header]) {
            $headers[] = $this->bindings($header) + ['sync_run_id' => $run->id, 'created_at' => $now, 'updated_at' => $now];
        }
        foreach (array_chunk($headers, 100) as $rows) {
            $model::query()->insert($rows);
        }
        $created = $model::query()->where('entity_code', $run->entity_code)->where('sync_run_id', $run->id);
        $key = $receipts ? 'source_id' : 'source_document_key';
        $ids = $created->whereIn($key, array_column($headers, $key))
            ->get(['id', $key])
            ->keyBy($key);
        $foreignKey = $receipts ? 'payroll_receipt_id' : 'payroll_arc_certificate_id';
        foreach ($documents as [$header, $lines]) {
            $id = $ids[$header[$key]]->id;
            foreach ($lines as $line) {
                $details[] = $this->bindings($line) + [$foreignKey => $id, 'created_at' => $now, 'updated_at' => $now];
            }
        }
    }

    private function update(
        Model $document, array $values, array $lines, string $relation, string $foreignKey,
        PayrollSyncRun $run, SyncChanges $changes, array $reference, array &$insert, array &$delete,
    ): void {
        $before = [];
        $after = [];
        foreach ($values as $field => $value) {
            $original = $this->original($document, $field, $value);
            if ($original !== $value) {
                $before[$field] = $original;
                $after[$field] = $value;
            }
        }
        $oldLines = $document->getRelation($relation);
        $order = $relation === 'items' ? 'item_order' : 'source_order';
        $referenceFields = $relation === 'items'
            ? [$order, 'source_id', 'concept_code']
            : [$order, 'payment_month'];
        $remaining = $oldLines->keyBy($order);
        $added = [];
        $removed = [];
        $beforeLines = [];
        $afterLines = [];
        foreach ($lines as $line) {
            $lineOrder = $line[$order];
            $old = $remaining->pull($lineOrder);
            $edited = $old ? array_filter($line, fn ($value, $field): bool => $this->original($old, $field, $value) !== $value, ARRAY_FILTER_USE_BOTH) : $line;
            if ($edited === []) {
                continue;
            }
            if ($old) {
                $removed[] = $old->id;
                $previous = [];
                foreach (array_keys(Arr::except($edited, ['source_data', 'entity_code'])) as $field) {
                    $previous[$field] = $this->original($old, $field, $edited[$field]);
                }
                $beforeLines[] = $previous + Arr::only($old->getRawOriginal(), $referenceFields);
            }
            $afterLines[] = ($old ? Arr::except($edited, ['source_data', 'entity_code']) : []) + Arr::only($line, $referenceFields);
            $added[] = $line;
        }
        foreach ($remaining as $old) {
            $beforeLines[] = Arr::only($old->getRawOriginal(), $referenceFields);
        }
        $removed = array_merge($removed, $remaining->pluck('id')->all());
        if ($after === [] && $added === [] && $removed === []) {
            return;
        }

        $receipt = $document instanceof PayrollReceipt;
        $wasPublished = $receipt && in_array($document->publication_status, ['published', 'held'], true);
        $document->fill($this->bindings($after, encodeJson: false) + ['sync_run_id' => $run->id])->save();
        $now = now();
        foreach ($added as $line) {
            $insert[] = $this->bindings($line) + [$foreignKey => $document->id, 'created_at' => $now, 'updated_at' => $now];
        }
        array_push($delete, ...$removed);

        $changes->counts['changed']++;
        $links = ['payroll_employee_id' => $document->payroll_employee_id, $foreignKey => $document->id];
        if ($added !== [] || $removed !== []) {
            $before[$relation] = $beforeLines;
            $after[$relation] = $afterLines;
        }
        if (isset($after['source_data'])) {
            $after['source_fields'] = array_keys(array_diff_key($after['source_data'], array_filter(
                $after['source_data'], fn ($value, $key): bool => array_key_exists($key, $before['source_data'] ?? []) && $value === $before['source_data'][$key], ARRAY_FILTER_USE_BOTH,
            )));
        }
        unset($before['source_data'], $after['source_data']);
        if (array_key_exists('bank_account_masked', $after)) {
            unset($before['bank_account_masked']);
            $after['bank_account_masked'] = 'updated';
        }
        $businessFields = Arr::except($after, ['publication_status', 'payroll_employee_id']);
        $code = $receipt ? ($wasPublished && $businessFields !== [] ? 'published_receipt_corrected' : 'receipt_changed') : 'arc_report_changed';
        $changes->record('change', $code, $reference, $links + ['before_values' => $before, 'after_values' => $after]);
    }

    private function bindings(array $values, bool $encodeJson = true): array
    {
        return array_map(
            fn ($value) => is_float($value) || ($encodeJson && is_array($value)) ? json_encode($value, JSON_THROW_ON_ERROR) : $value,
            $values,
        );
    }

    private function original(Model $model, string $field, mixed $incoming): mixed
    {
        if ($field === 'source_data') {
            return SigaRows::canonical($model->source_data ?? []);
        }
        $value = $model->getRawOriginal($field);
        if ($value === null) {
            return null;
        }
        if (in_array($field, ['period_start', 'period_end', 'payment_date', 'first_payment_date', 'last_payment_date'], true)) {
            return substr((string) $value, 0, 10);
        }
        if (is_float($incoming)) {
            return (float) $value;
        }
        if (is_int($incoming)) {
            return (int) $value;
        }
        if (is_bool($incoming)) {
            return (bool) $value;
        }
        if (in_array($field, ['annual_listed_remuneration', 'annual_income_tax_withheld', 'listed_remuneration', 'income_tax_withheld'], true)) {
            return $incoming !== null && $this->cents((string) $value) === $this->cents($incoming) ? $incoming : (string) $value;
        }

        return $value;
    }
}
