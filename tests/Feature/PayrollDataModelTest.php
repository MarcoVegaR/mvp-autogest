<?php

use App\Models\PayrollArcCertificate;
use App\Models\PayrollChange;
use App\Models\PayrollChangeReview;
use App\Models\PayrollEmployee;
use App\Models\PayrollEmployeeLink;
use App\Models\PayrollHistoricalAdmission;
use App\Models\PayrollReceipt;
use App\Models\PayrollSyncRun;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function createStoredReceipt(PayrollEmployee $employee, array $attributes = []): PayrollReceipt
{
    return PayrollReceipt::query()->create([
        'entity_code' => $employee->entity_code,
        'payroll_employee_id' => $employee->id,
        'source_id' => 'receipt-0001',
        'source_payroll_id' => 'payroll-001',
        'source_person_id' => $employee->source_person_id,
        'national_id' => $employee->national_id,
        'fiscal_year' => 2026,
        'payroll_code' => '1001P',
        'period' => '202613',
        'source_status' => 3,
        'item_count' => 2,
        ...$attributes,
    ]);
}

it('keeps a stable scoped identity and an independent one-to-one account link', function (): void {
    $employee = PayrollEmployee::factory()->create(['national_id' => '00123456']);
    $otherEmployee = PayrollEmployee::factory()->create([
        'entity_code' => '0000000002',
        'source_person_id' => $employee->source_person_id,
        'national_id' => $employee->national_id,
    ]);
    $link = PayrollEmployeeLink::factory()->for($employee, 'employee')->create(['access_enabled' => true]);

    expect($employee->refresh()->national_id)->toBe('00123456')
        ->and($otherEmployee->id)->not->toBe($employee->id);

    $employee->update(['national_id' => '00123457', 'employment_status' => 'EG']);

    expect($link->user->payrollEmployeeLink->employee->id)->toBe($employee->id)
        ->and($link->refresh()->access_enabled)->toBeTrue();

    expect(fn () => DB::transaction(fn () => PayrollEmployee::factory()->create([
        'entity_code' => $employee->entity_code,
        'national_id' => $employee->national_id,
    ])))->toThrow(QueryException::class);

    expect(fn () => DB::transaction(fn () => PayrollEmployeeLink::factory()->create([
        'payroll_employee_id' => $otherEmployee->id,
        'user_id' => $link->user_id,
    ])))->toThrow(QueryException::class);

    expect(fn () => DB::transaction(fn () => PayrollEmployeeLink::factory()->for($employee, 'employee')->create()))
        ->toThrow(QueryException::class);
});

it('stores historical printing fields, original precision and ordered nullable concepts', function (): void {
    $employee = PayrollEmployee::factory()->create();
    $receipt = createStoredReceipt($employee, [
        'period_start' => '2026-07-01',
        'period_end' => '2026-07-15',
        'job_title' => 'Cargo histórico',
        'assigned_unit_name' => 'Unidad histórica',
        'bank_account_masked' => '0001************0020',
        'net_total' => 103.1297,
        'deductions_total' => null,
    ]);
    $receipt->items()->create([
        'entity_code' => $receipt->entity_code,
        'source_id' => '002',
        'item_order' => 2,
        'deduction_amount' => -1.0219,
    ]);
    $receipt->items()->create([
        'entity_code' => $receipt->entity_code,
        'source_id' => '001',
        'item_order' => 1,
        'assignment_amount' => 102.1078,
        'withholding_amount' => null,
    ]);

    $receipt->refresh()->load('items');

    expect((float) $receipt->net_total)->toBe(103.1297)
        ->and($receipt->deductions_total)->toBeNull()
        ->and($receipt->period_start->toDateString())->toBe('2026-07-01')
        ->and($receipt->period_end->toDateString())->toBe('2026-07-15')
        ->and($receipt->job_title)->toBe('Cargo histórico')
        ->and($receipt->bank_account_masked)->toBe('0001************0020')
        ->and($receipt->items->pluck('source_id')->all())->toBe(['001', '002'])
        ->and($receipt->items[0]->withholding_amount)->toBeNull()
        ->and((float) $receipt->items[1]->deduction_amount)->toBe(-1.0219)
        ->and($employee->receipts()->published()->exists())->toBeFalse();
});

it('refuses publication without a verified local holder and stores only masked bank data on PostgreSQL', function (): void {
    $employee = PayrollEmployee::factory()->create();

    expect(fn () => DB::transaction(fn () => createStoredReceipt($employee, [
        'bank_account_masked' => '00010000000000000020',
    ])))->toThrow(QueryException::class);

    expect(fn () => DB::transaction(fn () => createStoredReceipt($employee, [
        'payroll_employee_id' => null,
        'publication_status' => 'published',
    ])))->toThrow(QueryException::class);
})->skip(fn (): bool => DB::getDriverName() !== 'pgsql', 'Requires PostgreSQL CHECK constraints');

it('identifies the last applied synchronization independently for each set', function (): void {
    $group = (string) Str::uuid();
    $employeeRun = PayrollSyncRun::factory()->create([
        'operation_id' => $group,
        'status' => 'applied',
        'finished_at' => '2026-12-06 08:00:00',
    ]);
    $receiptRun = PayrollSyncRun::factory()->create([
        'dataset' => 'receipts',
        'status' => 'applied',
        'finished_at' => '2026-12-06 07:00:00',
    ]);
    PayrollSyncRun::factory()->create([
        'operation_id' => $group,
        'dataset' => 'receipts',
        'status' => 'failed',
        'failure_code' => 'source_timeout',
        'finished_at' => '2026-12-06 08:05:00',
    ]);
    $arcRun = PayrollSyncRun::factory()->create([
        'operation_id' => $group,
        'dataset' => 'arc',
        'status' => 'applied',
        'finished_at' => '2026-12-06 08:10:00',
    ]);

    expect(PayrollSyncRun::latestApplied('0000000001', 'employees')->first()->id)->toBe($employeeRun->id)
        ->and(PayrollSyncRun::latestApplied('0000000001', 'receipts')->first()->id)->toBe($receiptRun->id)
        ->and(PayrollSyncRun::latestApplied('0000000001', 'arc')->first()->id)->toBe($arcRun->id)
        ->and(PayrollSyncRun::query()->where('operation_id', $group)->count())->toBe(3);
});

it('records an idempotency key and preserves authorization actors and the review trail', function (): void {
    $reviewer = User::factory()->create();
    $admission = PayrollHistoricalAdmission::factory()->create(['authorized_by' => $reviewer->id]);
    $event = PayrollChange::factory()->create([
        'payroll_employee_id' => $admission->payroll_employee_id,
        'kind' => 'movement',
        'code' => 'employment_exit',
        'before_values' => ['employment_status' => 'CT'],
        'after_values' => ['employment_status' => 'EG'],
    ]);
    $firstReview = PayrollChangeReview::factory()->for($event, 'change')->create(['reviewed_by' => $reviewer->id]);
    PayrollChangeReview::factory()->for($event, 'change')->create();
    $reviewerId = $reviewer->id;
    $reviewer->delete();

    expect($event->syncRun->changes()->count())->toBe(1)
        ->and($event->reviews()->count())->toBe(2)
        ->and($event->effective_on)->toBeNull()
        ->and($firstReview->fresh()->reviewed_by)->toBe($reviewerId)
        ->and($admission->employee->historical_only)->toBeTrue()
        ->and($admission->fresh()->authorized_by)->toBe($reviewerId)
        ->and($admission->employee->historicalAdmissions()->pluck('fiscal_year')->all())->toBe([2026])
        ->and($admission->employee->link()->exists())->toBeFalse();

    expect(fn () => DB::transaction(fn () => PayrollChange::factory()->create([
        'event_key' => $event->event_key,
    ])))->toThrow(QueryException::class);

    expect(fn () => DB::transaction(fn () => PayrollHistoricalAdmission::factory()->create([
        'payroll_employee_id' => $admission->payroll_employee_id,
        'fiscal_year' => 2026,
    ])))->toThrow(QueryException::class);
});

it('records an immutable issuance while updating the operative document', function (): void {
    $employee = PayrollEmployee::factory()->create();
    $actor = User::factory()->create();
    $receipt = createStoredReceipt($employee, ['net_total' => 99.125, 'publication_status' => 'published']);
    $issuance = $receipt->documentIssuances()->create([
        'id' => (string) Str::uuid(),
        'document_type' => 'receipt',
        'payroll_employee_id' => $employee->id,
        'issued_by' => $actor->id,
        'template_version' => 'recibo-v1',
        'snapshot' => ['net_total' => 99.125],
        'content_hash' => hash('sha256', '{"net_total":99.125}'),
        'issued_at' => now(),
    ]);

    $receipt->update(['net_total' => 100.025]);
    $issuance->refresh();

    expect((float) $issuance->receipt->net_total)->toBe(100.025)
        ->and($issuance->snapshot)->toBe(['net_total' => 99.125])
        ->and($issuance->template_version)->toBe('recibo-v1')
        ->and($employee->receipts()->published()->count())->toBe(1);

    expect(fn () => $issuance->update(['snapshot' => ['net_total' => 100.025]]))->toThrow(LogicException::class);
});

it('stores multiple SIGA AR-C reports for one holder and fiscal year', function (): void {
    $employee = PayrollEmployee::factory()->create(['national_id' => '00009999']);
    $arc = $employee->arcCertificates()->create([
        'entity_code' => $employee->entity_code,
        'source_person_id' => $employee->source_person_id,
        'source_document_key' => '2025:1001:'.$employee->national_id,
        'national_id' => $employee->national_id,
        'tax_year' => 2025,
        'data_status' => 'REVISAR_MULTIPLICIDAD_ARC40',
        'source_data' => ['report_position_count' => 2],
    ]);
    $arc->monthlies()->create([
        'payment_month' => 2,
        'source_order' => 1,
        'source_data' => ['withholding_rate_or_quantity' => '0'],
    ]);
    $secondArc = $employee->arcCertificates()->create([
        'entity_code' => $employee->entity_code,
        'source_person_id' => $employee->source_person_id,
        'source_document_key' => '2025:1002:'.$employee->national_id,
        'national_id' => $employee->national_id,
        'tax_year' => 2025,
        'data_status' => 'SIGA_OPCION_40',
        'source_data' => [],
    ]);

    expect(fn () => DB::transaction(fn () => PayrollArcCertificate::query()->create([
        'entity_code' => $employee->entity_code,
        'payroll_employee_id' => $employee->id,
        'source_person_id' => $employee->source_person_id,
        'source_document_key' => '2025:1001:'.$employee->national_id,
        'national_id' => '00009999',
        'tax_year' => 2025,
        'data_status' => 'CALCULADO_DESDE_NOMINA_VALIDAR',
        'source_data' => [],
    ])))->toThrow(QueryException::class);

    expect($employee->arcCertificates()->count())->toBe(2)
        ->and($secondArc->tax_year)->toBe($arc->tax_year);
});
