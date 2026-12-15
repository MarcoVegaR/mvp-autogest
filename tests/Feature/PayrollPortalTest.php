<?php

use App\Models\PayrollArcCertificate;
use App\Models\PayrollArcMonthly;
use App\Models\PayrollDocumentIssuance;
use App\Models\PayrollEmployee;
use App\Models\PayrollReceipt;
use App\Models\PayrollReceiptItem;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Payroll\PayrollDocumentLifecycle;
use Database\Seeders\PayrollDemoPermissionsSeeder;
use Database\Seeders\PayrollDirectoryPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(PayrollDemoPermissionsSeeder::class);
    $this->seed(PayrollDirectoryPermissionsSeeder::class);
    config(['siga.demo_payroll_codes' => null, 'payroll-access.receipt_roles' => ['AC' => 'trabajador']]);
    $worker = Role::findByName('trabajador');
    foreach (['payroll.arc.view-own', 'payroll.certificates.issue-own'] as $name) {
        $worker->givePermissionTo(Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['is_active' => true]));
    }
});

function makePayrollReceiptFor(User $user, array $attributes = []): PayrollReceipt
{
    $employee = PayrollEmployee::query()->updateOrCreate([
        'entity_code' => '0000000001',
        'source_person_id' => 'person-'.$user->id,
    ], [
        'national_id' => sprintf('%08d', 123455 + $user->id),
        'name' => 'Trabajador de prueba',
        'employment_status' => 'AC',
        'hire_date' => '2017-08-12',
        'positions' => [[
            'position_source_id' => 'P-01',
            'position_code' => '001',
            'job_code' => '001',
            'job_title' => 'Analista',
            'organizational_unit_code' => '0000009971',
            'organizational_unit_name' => 'Tecnología',
            'is_primary' => true,
            'position_status' => 'AC',
            'is_suspended' => false,
            'valid_from' => '2020-01-01',
            'valid_until' => null,
        ]],
    ]);

    $employee->link()->updateOrCreate([], [
        'user_id' => $user->id,
        'access_enabled' => true,
    ]);

    return PayrollReceipt::query()->create([
        'entity_code' => $employee->entity_code,
        'source_id' => 'receipt-'.$user->id,
        'source_payroll_id' => 'payroll-1',
        'source_person_id' => $employee->source_person_id,
        'payroll_employee_id' => $employee->id,
        'national_id' => $employee->national_id,
        'employee_name' => $employee->name,
        'position_code' => '001',
        'fiscal_year' => 2026,
        'payroll_code' => '1001',
        'payroll_name' => 'Sueldo ordinario',
        'period' => '2026-01',
        'document_number' => 'DOC-001',
        'payment_date' => '2026-01-15',
        'source_status' => 3,
        'item_count' => 1,
        'assignments_total' => 100,
        'deductions_total' => 10,
        'withholdings_total' => 0,
        'employer_contributions_total' => 8,
        'net_total' => 90,
        'publication_status' => 'published',
        ...$attributes,
    ]);
}

it('shows only the authenticated worker own published complete receipts', function (): void {
    $worker = User::factory()->create();
    $worker->assignRole('trabajador');
    $receipt = makePayrollReceiptFor($worker);
    $unpublishedReceipt = makePayrollReceiptFor($worker, [
        'source_id' => 'receipt-unpublished',
        'source_status' => 2,
        'publication_status' => 'pending',
    ]);
    $incompleteReceipt = makePayrollReceiptFor($worker, [
        'source_id' => 'receipt-incomplete',
        'period' => '2026-02',
        'publication_status' => 'held',
    ]);

    PayrollReceiptItem::query()->create([
        'entity_code' => $receipt->entity_code,
        'source_id' => 'item-1',
        'payroll_receipt_id' => $receipt->id,
        'item_order' => 1,
        'concept_code' => 'SUELDO',
        'description' => 'Sueldo básico',
        'assignment_amount' => 100,
        'deduction_amount' => 10,
        'withholding_amount' => 0,
        'employer_contribution_amount' => 8,
    ]);

    $this->actingAs($worker)
        ->get(route('payroll.receipts.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('payroll/receipts/index')
            ->where('employee.positions.0.title', 'Analista')
            ->has('receipts.data', 1)
            ->where('receipts.data.0.id', $receipt->id));

    $this->actingAs($worker)
        ->get(route('payroll.receipts.show', $unpublishedReceipt))
        ->assertNotFound();

    $this->actingAs($worker)
        ->get(route('payroll.receipts.show', $incompleteReceipt))
        ->assertNotFound();

    $this->actingAs($worker)
        ->get(route('payroll.receipts.show', $receipt))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('payroll/receipts/show')
            ->where('employee.positions.0.title', 'Analista')
            ->where('receipt.id', $receipt->id)
            ->has('receipt.items', 1));
});

it('shows 1002P but hides configured payroll codes from worker self-service', function (): void {
    $worker = User::factory()->create()->assignRole('trabajador');
    $visibleReceipt = makePayrollReceiptFor($worker, [
        'net_total' => 90,
        'payment_date' => '2026-01-15',
    ]);
    $patriaReceipt = makePayrollReceiptFor($worker, [
        'source_id' => 'receipt-patria-hidden',
        'payroll_code' => '1002P',
        'payroll_name' => 'Nómina Alcaldía - Patria',
        'item_count' => 2,
        'net_total' => 200,
        'payment_date' => '2026-02-15',
    ]);
    $excludedReceipts = collect(config('payroll-access.my_receipts_excluded_payroll_codes'))
        ->map(fn (string $code) => makePayrollReceiptFor($worker, [
            'source_id' => 'receipt-excluded-'.$code,
            'payroll_code' => $code,
            'payroll_name' => 'Nómina excluida '.$code,
            'net_total' => 300,
            'payment_date' => '2026-03-15',
        ]));
    foreach ([
        ['D001', 'Seguro Social Obligatorio', 10],
        ['D003', 'Fondo Ahorro Obligatorio Vivienda', 20],
    ] as $index => [$code, $description, $amount]) {
        PayrollReceiptItem::query()->create([
            'entity_code' => $patriaReceipt->entity_code,
            'source_id' => 'patria-deduction-'.$code,
            'payroll_receipt_id' => $patriaReceipt->id,
            'item_order' => $index + 1,
            'concept_code' => $code,
            'description' => $description,
            'withholding_amount' => $amount,
        ]);
    }

    $this->actingAs($worker)
        ->get(route('payroll.receipts.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('receipts.total', 2)
            ->has('receipts.data', 2)
            ->where('receipts.data.0.id', $patriaReceipt->id));

    $this->get(route('payroll.receipts.show', $patriaReceipt))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('receipt.items', 2));

    foreach ($excludedReceipts as $receipt) {
        $this->get(route('payroll.receipts.show', $receipt))->assertNotFound();
    }

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('latestReceipt.id', $patriaReceipt->id)
            ->where('deductionsTotal', 30)
            ->has('deductionConcepts', 2));

    $operator = User::factory()->create()->givePermissionTo('payroll.receipts.view-any');
    $this->actingAs($operator)
        ->get(route('payroll.employees.receipts', $visibleReceipt->employee))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('receipts.total', 11));

    foreach ([$patriaReceipt, ...$excludedReceipts] as $receipt) {
        $this->get(route('payroll.receipts.show-any', $receipt))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('receipt.id', $receipt->id)
                ->where('issuancePreview', false));
    }
});

it('shows status 2 receipts only to authorized HR consultation and does not allow their issuance', function (): void {
    $worker = User::factory()->create()->assignRole('trabajador');
    $receipt = makePayrollReceiptFor($worker, [
        'source_status' => 2,
        'publication_status' => 'pending',
    ]);
    $operator = User::factory()->create()->givePermissionTo([
        'payroll.receipts.view-any',
        'payroll.receipts.issue-any',
    ]);

    $this->actingAs($worker)
        ->get(route('payroll.receipts.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('receipts.total', 0));

    $this->actingAs($operator)
        ->get(route('payroll.employees.receipts', $receipt->employee))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('receipts.total', 1)
            ->where('receipts.data.0.source_status', 2)
            ->where('canIssue', true));

    $this->get(route('payroll.receipts.show-any', $receipt))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('receipt.source_status', 2)
            ->where('canIssue', false));

    $this->post(route('payroll.receipts.issue-any', $receipt), ['reason' => 'Consulta de prueba'])
        ->assertNotFound();
});

it('renders the receipt detail when the source payment date is invalid', function (): void {
    $worker = User::factory()->create();
    $worker->assignRole('trabajador');
    $receipt = makePayrollReceiptFor($worker, ['payment_date' => null]);

    $this->actingAs($worker)
        ->get(route('payroll.receipts.show', $receipt))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('payroll/receipts/show')
            ->where('receipt.payment_date', null));
});

function makeCertificateIssuer(): PayrollEmployee
{
    return PayrollEmployee::factory()->create([
        'entity_code' => config('siga.entity'),
        'name' => 'Dirección de prueba',
        'historical_only' => false,
        'positions' => [[
            'organizational_unit_code' => '0000009970',
            'job_code' => '1000002433',
            'job_title' => 'DIRECTORA DE TALENTO HUMANO',
            'position_status' => 'AC',
            'is_primary' => true,
            'is_suspended' => false,
            'valid_from' => '2020-01-01',
        ]],
    ]);
}

it('issues a printable employment certificate in one request for a linked worker', function (): void {
    $issuer = makeCertificateIssuer();
    $worker = User::factory()->create();
    $worker->assignRole('trabajador');
    makePayrollReceiptFor($worker);

    $this->actingAs($worker)
        ->get(route('payroll.certificate'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('payroll/certificate')
            ->where('employee.name', 'Trabajador de prueba')
            ->where('employee.positions.0.title', 'Analista')
            ->where('isIssued', false)
            ->where('canIssue', true)
            ->where('eligibilityIssue', null)
            ->where('verificationUrl', null));
    expect(PayrollDocumentIssuance::count())->toBe(0);

    $this->post(route('payroll.certificate.issue-own'))
        ->assertRedirect(route('payroll.certificate'));
    expect(PayrollDocumentIssuance::count())->toBe(1);
    $this->get(route('payroll.certificate'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('isIssued', true)
            ->where('canIssue', true)
            ->where('issuerName', $issuer->name)
            ->has('verificationUrl')
            ->has('verificationQrUrl')
            ->where('employee.hire_date', '2017-08-12'));
    expect(PayrollDocumentIssuance::count())->toBe(1);

    $originalIssuance = PayrollDocumentIssuance::sole();
    expect($originalIssuance->template_version)->toBe('certificate-v1');
    $this->post(route('payroll.certificate.issue-own'))
        ->assertRedirect(route('payroll.certificate'));
    expect(PayrollDocumentIssuance::count())->toBe(2)
        ->and(app(PayrollDocumentLifecycle::class)->status($originalIssuance))->toBe('superseded')
        ->and($originalIssuance->events()->sole()->event_type)->toBe('superseded');
    $replacementId = $originalIssuance->events()->sole()->replacement_issuance_id;
    $this->get(route('payroll.certificate'))->assertInertia(fn (Assert $page) => $page
        ->where('verificationQrUrl', fn (string $url): bool => str_contains($url, $replacementId)));
});

it('requires production approval of the active SIGA issuer to emit a certificate', function (bool $isHr): void {
    $this->app->instance('env', 'production');
    $this->withoutMiddleware(PreventRequestForgery::class);
    $issuer = makeCertificateIssuer();
    $worker = User::factory()->create()->assignRole('trabajador');
    $employee = makePayrollReceiptFor($worker)->employee;
    $operator = $isHr ? User::factory()->create()->assignRole('rrhh') : $worker;
    $issueUrl = $isHr ? route('payroll.employees.certificate.issue', $employee) : route('payroll.certificate.issue-own');
    $viewUrl = $isHr ? route('payroll.employees.certificate', $employee) : route('payroll.certificate');
    $this->actingAs($operator);

    config(['payroll-access.approved_certificate_issuer' => null]);
    $this->post($issueUrl)->assertSessionHasErrors('certificate');

    config(['payroll-access.approved_certificate_issuer' => 'Otra persona']);
    $this->post($issueUrl)->assertSessionHasErrors('certificate');
    expect(PayrollDocumentIssuance::count())->toBe(0);

    config(['payroll-access.approved_certificate_issuer' => $issuer->name]);
    $this->post($issueUrl)->assertRedirect($viewUrl)->assertSessionHasNoErrors();
    expect(PayrollDocumentIssuance::sole()->issued_by)->toBe($operator->id);
    $this->get($viewUrl)->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('isIssued', true)
            ->where('issuerName', $issuer->name)
            ->has('verificationUrl')
            ->has('verificationQrUrl'));
})->with(['worker' => false, 'HR' => true]);

it('allows hr to view a selected employee certificate with the shared letterhead', function (): void {
    makeCertificateIssuer();
    $worker = User::factory()->create();
    $worker->assignRole('trabajador');
    $employee = makePayrollReceiptFor($worker)->employee;
    $hr = User::factory()->create();
    $hr->assignRole('rrhh');

    $this->actingAs($hr)
        ->get(route('payroll.employees.certificate', $employee))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('payroll/certificate')
            ->where('isHrView', true)
            ->where('employee.name', 'Trabajador de prueba')
            ->where('employmentType', 'Personal fijo')
            ->where('isIssued', false)
            ->where('canIssue', true)
            ->where('verificationQrUrl', null)
            ->where('issuerName', null));
    expect(PayrollDocumentIssuance::count())->toBe(0);

    $this->post(route('payroll.employees.certificate.issue', $employee), ['certificate' => true])
        ->assertRedirect(route('payroll.employees.certificate', $employee));
    expect(PayrollDocumentIssuance::count())->toBe(1);
    $this->get(route('payroll.employees.certificate', $employee))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('isIssued', true)
            ->where('canIssue', true));
});

it('uses the verified original primary position in the certificate and rejects a tie', function (): void {
    makeCertificateIssuer();
    $worker = User::factory()->create();
    $worker->assignRole('trabajador');
    $employee = makePayrollReceiptFor($worker)->employee;
    $eligible = [
        'is_primary' => true,
        'is_suspended' => false,
        'position_status' => 'AC',
        'valid_from' => '2023-01-01',
        'organizational_unit_code' => '0000009971',
        'organizational_unit_name' => 'Tecnología',
    ];
    $positions = [
        $eligible + ['position_source_id' => '1', 'job_title' => 'Operaciones', 'first_assignment_date' => '2021-01-01', 'first_assignment_position_code' => '0002'],
        $eligible + ['position_source_id' => '2', 'job_title' => 'Supervisor', 'first_assignment_date' => '2020-12-01', 'first_assignment_position_code' => '0001'],
    ];
    $employee->update(['positions' => $positions]);

    $this->actingAs($worker)->get(route('payroll.certificate'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('isIssued', false)->where('eligibilityIssue', null));
    expect(PayrollDocumentIssuance::count())->toBe(0);
    $this->post(route('payroll.certificate.issue-own'))->assertRedirect();
    expect(PayrollDocumentIssuance::sole()->snapshot['positions'][0]['job_title'])->toBe('Supervisor');

    $this->get(route('payroll.certificate'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('employee.positions', 1)->where('employee.positions.0.title', 'Supervisor'));

    $positions[1]['first_assignment_date'] = '2021-01-01';
    $employee->update(['positions' => $positions]);
    $this->post(route('payroll.certificate.issue-own'))
        ->assertSessionHasErrors('certificate');
    expect(PayrollDocumentIssuance::count())->toBe(1);
});

it('verifies certificate content against its registered snapshot from the signed QR URL', function (): void {
    makeCertificateIssuer();
    $worker = User::factory()->create();
    $worker->assignRole('trabajador');
    makePayrollReceiptFor($worker);

    $this->actingAs($worker)
        ->get(route('payroll.certificate'))
        ->assertOk();
    expect(PayrollDocumentIssuance::count())->toBe(0);
    $this->post(route('payroll.certificate.issue-own'))->assertRedirect();
    $this->get(route('payroll.certificate'))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$verificationUrl): void {
            $verificationUrl = $page->toArray()['props']['verificationUrl'];
        });

    $this->get($verificationUrl)
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertInertia(fn (Assert $page) => $page
            ->component('payroll/documents/verify')
            ->where('valid', true)
            ->where('status', 'issued')
            ->where('experimental', false)
            ->where('comparison.holder', 'Trabajador de prueba')
            ->where('comparison.jobTitle', 'Analista')
            ->where('comparison.unit', 'Tecnología')
            ->where('comparison.hireDate', '2017-08-12')
            ->has('comparison.issuer')
            ->has('comparison', 5)
            ->missing('snapshot')
            ->missing('national_id'));

    $issuance = PayrollDocumentIssuance::sole();
    $this->get(route('payroll.documents.verify', $issuance))->assertForbidden();
    $this->get(route('payroll.documents.verify-qr', $issuance))->assertForbidden();
});

it('blocks contracted workers and missing eligibility data without creating certificate issuances', function (): void {
    $worker = User::factory()->create();
    $worker->assignRole('trabajador');
    $receipt = makePayrollReceiptFor($worker);
    $employee = $receipt->employee;
    $employee->update(['employment_status' => 'CT']);

    $this->actingAs($worker)->get(route('payroll.certificate'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('eligibilityIssue', 'No se puede comprobar la vigencia contractual de esta ficha. Talento Humano debe revisarla.'));
    $this->post(route('payroll.certificate.issue-own'))
        ->assertSessionHasErrors('certificate');
    expect(PayrollDocumentIssuance::count())->toBe(0);

    $employee->update(['employment_status' => 'AC', 'hire_date' => null]);
    $this->post(route('payroll.certificate.issue-own'))
        ->assertSessionHasErrors('certificate');
    expect(PayrollDocumentIssuance::count())->toBe(0);
});

it('verifies receipt content against its registered snapshot from the QR URL', function (): void {
    $worker = User::factory()->create();
    $worker->assignRole('trabajador');
    $receipt = makePayrollReceiptFor($worker);

    $this->actingAs($worker)
        ->get(route('payroll.receipts.show', $receipt))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$verificationUrl, &$verificationQrUrl): void {
            $verificationUrl = $page->toArray()['props']['verificationUrl'];
            $verificationQrUrl = $page->toArray()['props']['verificationQrUrl'];
        });

    $issuance = PayrollDocumentIssuance::sole();
    parse_str((string) parse_url($verificationUrl, PHP_URL_QUERY), $query);
    expect($query)->not->toHaveKey('expires');
    parse_str((string) parse_url($verificationQrUrl, PHP_URL_QUERY), $qrQuery);
    expect($qrQuery)->not->toHaveKey('expires');
    $this->get($verificationQrUrl)->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
    $this->get(route('payroll.receipts.show', $receipt))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('verificationUrl', $verificationUrl));
    expect(PayrollDocumentIssuance::count())->toBe(1);

    $this->get($verificationUrl)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('payroll/documents/verify')
            ->where('valid', true)
            ->where('documentType', 'receipt')
            ->where('status', 'issued')
            ->where('experimental', true)
            ->where('period', 'enero de 2026')
            ->where('comparison.holder', 'Trabajador de prueba')
            ->where('comparison.documentNumber', 'DOC-001')
            ->where('comparison.netTotal', 90)
            ->has('comparison', 3)
            ->missing('snapshot')
            ->missing('auth')
            ->missing('errors')
            ->missing('national_id')
            ->missing('net_total'));

    $legacyUrl = URL::temporarySignedRoute(
        'payroll.documents.verify',
        now()->addYears(5),
        ['issuance' => $issuance->id],
    );
    $this->get($legacyUrl)->assertOk();

    Carbon::setTestNow(now()->addYears(6));
    try {
        $this->get($verificationUrl)->assertOk();
        $this->get($legacyUrl)->assertOk();
    } finally {
        Carbon::setTestNow();
    }
});

it('preserves old receipt snapshots and records replacement and confirmed annulment states', function (): void {
    $worker = User::factory()->create()->assignRole('trabajador');
    $receipt = makePayrollReceiptFor($worker);

    $this->actingAs($worker)->get(route('payroll.receipts.show', $receipt))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$verificationUrl): void {
            $verificationUrl = $page->toArray()['props']['verificationUrl'];
        });
    $original = PayrollDocumentIssuance::sole();
    $originalSnapshot = $original->snapshot;

    $receipt->update(['job_title' => 'Cargo corregido']);
    $this->get(route('payroll.receipts.show', $receipt))->assertOk();
    $replacement = PayrollDocumentIssuance::query()->where('id', '<>', $original->id)->sole();
    expect(PayrollDocumentIssuance::count())->toBe(2)
        ->and($original->fresh()->snapshot)->toBe($originalSnapshot)
        ->and(app(PayrollDocumentLifecycle::class)->status($original))->toBe('superseded')
        ->and($original->events()->sole()->replacement_issuance_id)->toBe($replacement->id);
    $this->get($verificationUrl)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('status', 'superseded')
            ->missing('snapshot'));
    $this->get(route('payroll.receipts.show', $receipt))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('verificationUrl', URL::signedRoute('payroll.documents.verify', ['issuance' => $replacement->id])));
    expect(PayrollDocumentIssuance::count())->toBe(2);

    $lifecycle = app(PayrollDocumentLifecycle::class);
    $lifecycle->recordConfirmedAnnulment(
        $replacement,
        'Anulación confirmada por Nómina',
        'Acta SIGA 42',
        'siga-event-42',
    );
    $lifecycle->recordConfirmedAnnulment(
        $replacement,
        'Anulación confirmada por Nómina',
        'Acta SIGA 42',
        'siga-event-42',
    );
    expect($replacement->events()->where('event_type', 'annulled')->count())->toBe(1);

    $this->get(route('payroll.documents.verify', $replacement))
        ->assertForbidden();
    $signedVerificationUrl = URL::signedRoute('payroll.documents.verify', ['issuance' => $replacement->id]);
    $this->get($signedVerificationUrl)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('valid', true)
            ->where('status', 'annulled')
            ->missing('snapshot')
            ->missing('evidence_reference'));
});

it('does not expose any snapshot fields when an issuance hash no longer matches', function (): void {
    $worker = User::factory()->create()->assignRole('trabajador');
    $receipt = makePayrollReceiptFor($worker);
    $this->actingAs($worker)->get(route('payroll.receipts.show', $receipt))
        ->assertOk()->assertInertia(function (Assert $page) use (&$verificationUrl): void {
            $verificationUrl = $page->toArray()['props']['verificationUrl'];
        });

    $issuance = PayrollDocumentIssuance::sole();
    DB::table('payroll_document_issuances')->where('id', $issuance->id)
        ->update(['snapshot' => json_encode(['employee_name' => 'Changed', 'net_total' => '100'])]);

    $this->get($verificationUrl)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('valid', false)
            ->where('period', null)
            ->where('comparison', null)
            ->missing('snapshot')
            ->missing('employee_name')
            ->missing('net_total'));
});

it('shows an annual arc without creating a verification QR during consultation', function (): void {
    $worker = User::factory()->create();
    $worker->assignRole('trabajador');
    $employee = makePayrollReceiptFor($worker)->employee;
    $certificate = PayrollArcCertificate::query()->create([
        'entity_code' => $employee->entity_code,
        'payroll_employee_id' => $employee->id,
        'source_person_id' => $employee->source_person_id,
        'source_document_key' => '2025:1001:'.$employee->national_id,
        'national_id' => $employee->national_id,
        'tax_year' => 2025,
        'data_status' => 'CALCULADO_DESDE_NOMINA_VALIDAR',
        'annual_listed_remuneration' => 14732.76,
        'annual_income_tax_withheld' => 160.99,
        'source_data' => [
            'beneficiary_name' => 'Nombre oficial SIGA',
            'withholding_agent_name' => 'Alcaldía del Municipio Chacao',
            'authorized_official_name' => 'Firmante SIGA',
            'authorized_official_national_id' => '6282718',
        ],
    ]);
    PayrollArcMonthly::query()->create([
        'payroll_arc_certificate_id' => $certificate->id,
        'payment_month' => 1,
        'source_order' => 1,
        'listed_remuneration' => 771.40,
        'income_tax_withheld' => 25.59,
        'source_data' => ['payment_month' => 1],
    ]);
    PayrollEmployee::factory()->create([
        'name' => 'ROBZENAY SOTO SANCHEZ',
        'national_id' => '6282718',
        'presence_status' => 'observed',
        'positions' => [[
            'job_title' => 'DIRECTOR DE TALENTO HUMANO',
            'organizational_unit_code' => '0000009970',
            'job_code' => '1000002433',
            'position_status' => 'AC',
            'is_primary' => true,
            'is_suspended' => false,
            'valid_from' => now()->subYear()->toDateString(),
            'valid_until' => null,
        ]],
    ]);
    $hr = User::factory()->create();
    $hr->assignRole('rrhh');

    $this->actingAs($hr)
        ->get(route('payroll.employees.arc.show', [$employee, $certificate]))
        ->assertOk()
        ->assertInertia(function (Assert $page): void {
            $page->component('payroll/arc/show')
                ->where('certificate.tax_year', 2025)
                ->where('employee.name', 'Nombre oficial SIGA')
                ->has('monthlies', 1)
                ->where('certificate.source_data.authorized_official_name', 'Firmante SIGA')
                ->where('certificate.source_data.authorized_official_national_id', '6282718');
        });

    expect(PayrollDocumentIssuance::query()->where('document_type', 'arc')->count())->toBe(0);
});

it('allows a worker to see only their own annual arc certificates', function (): void {
    $worker = User::factory()->create();
    $worker->assignRole('trabajador');
    $employee = makePayrollReceiptFor($worker)->employee;
    $certificate = PayrollArcCertificate::query()->create([
        'entity_code' => $employee->entity_code,
        'payroll_employee_id' => $employee->id,
        'source_person_id' => $employee->source_person_id,
        'source_document_key' => '2025:1001:'.$employee->national_id,
        'national_id' => $employee->national_id,
        'tax_year' => 2025,
        'data_status' => 'CALCULADO_DESDE_NOMINA_VALIDAR',
        'annual_listed_remuneration' => 14732.76,
        'annual_income_tax_withheld' => 160.99,
        'source_data' => [],
    ]);
    PayrollArcMonthly::query()->create([
        'payroll_arc_certificate_id' => $certificate->id,
        'payment_month' => 1,
        'source_order' => 1,
        'listed_remuneration' => 771.40,
        'income_tax_withheld' => 25.59,
        'source_data' => [],
    ]);

    $this->actingAs($worker)
        ->get(route('payroll.arc.own'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('payroll/arc/index')
            ->where('isOwnerView', true)
            ->where('certificates.0.tax_year', 2025));

    $this->actingAs($worker)
        ->get(route('payroll.arc.own.show', $certificate))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('payroll/arc/show')
            ->where('isHrView', false)
            ->where('certificate.tax_year', 2025));
    expect(PayrollDocumentIssuance::query()->where('document_type', 'arc')->count())->toBe(0);

    $otherWorker = User::factory()->create();
    $otherWorker->assignRole('trabajador');
    $otherEmployee = makePayrollReceiptFor($otherWorker, ['source_id' => 'receipt-other-arc'])->employee;
    PayrollArcCertificate::query()->create([
        'entity_code' => $otherEmployee->entity_code,
        'payroll_employee_id' => $otherEmployee->id,
        'source_person_id' => $otherEmployee->source_person_id,
        'source_document_key' => '2026:1001:'.$otherEmployee->national_id,
        'national_id' => $otherEmployee->national_id,
        'tax_year' => 2026,
        'data_status' => 'CALCULADO_DESDE_NOMINA_VALIDAR',
        'source_data' => [],
    ]);

    $this->actingAs($worker)
        ->get(route('payroll.arc.own.show', 999999))
        ->assertNotFound();
});

it('authorizes own arc consultation independently from receipt consultation', function (): void {
    $worker = User::factory()->create()->givePermissionTo('payroll.arc.view-own');
    $employee = makePayrollReceiptFor($worker)->employee;
    PayrollArcCertificate::query()->create([
        'entity_code' => $employee->entity_code,
        'payroll_employee_id' => $employee->id,
        'source_person_id' => $employee->source_person_id,
        'source_document_key' => '2025:1001:'.$employee->national_id,
        'national_id' => $employee->national_id,
        'tax_year' => 2025,
        'data_status' => 'CALCULADO_DESDE_NOMINA_VALIDAR',
        'source_data' => [],
    ]);

    $this->actingAs($worker)
        ->get(route('payroll.arc.own'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('certificates.0.tax_year', 2025));
    $this->get(route('payroll.receipts.index'))->assertForbidden();
});

it('does not show an employment certificate to an unlinked account', function (): void {
    $worker = User::factory()->create();
    $worker->assignRole('trabajador');

    $this->actingAs($worker)
        ->get(route('payroll.certificate'))
        ->assertForbidden();
});

it('does not disclose another workers receipt or a receipt under identity review', function (): void {
    $firstWorker = User::factory()->create();
    $firstWorker->assignRole('trabajador');
    $secondWorker = User::factory()->create();
    $secondWorker->assignRole('trabajador');

    $firstReceipt = makePayrollReceiptFor($firstWorker);
    $secondReceipt = makePayrollReceiptFor($secondWorker, [
        'source_id' => 'receipt-second',
        'publication_status' => 'held',
    ]);

    $this->actingAs($firstWorker)
        ->get(route('payroll.receipts.show', $secondReceipt))
        ->assertNotFound();

    $this->actingAs($firstWorker)
        ->get(route('payroll.receipts.show', $firstReceipt))
        ->assertOk();
});

it('does not disclose a published receipt owned by another worker through the personal URL', function (): void {
    $firstWorker = User::factory()->create()->assignRole('trabajador');
    $secondWorker = User::factory()->create()->assignRole('trabajador');
    makePayrollReceiptFor($firstWorker);
    $otherReceipt = makePayrollReceiptFor($secondWorker);

    $this->actingAs($firstWorker)
        ->get(route('payroll.receipts.show', $otherReceipt))
        ->assertNotFound();

    expect(PayrollDocumentIssuance::query()
        ->where('payroll_receipt_id', $otherReceipt->id)
        ->exists())->toBeFalse();
});

it('shows the latest worker payment and groups matching deduction concepts across SIGA codes', function (): void {
    $worker = User::factory()->create()->assignRole('trabajador');
    $receipt = makePayrollReceiptFor($worker, [
        'period' => '202611',
        'period_start' => '2026-11-01',
        'period_end' => '2026-11-30',
        'payment_date' => '2026-11-30',
        'net_total' => 4250.75,
    ]);
    PayrollReceiptItem::query()->create([
        'entity_code' => $receipt->entity_code,
        'source_id' => 'dashboard-deduction-a',
        'payroll_receipt_id' => $receipt->id,
        'item_order' => 1,
        'concept_code' => 'D099',
        'description' => 'Caja de ahorro.',
        'deduction_amount' => 50,
    ]);
    PayrollReceiptItem::query()->create([
        'entity_code' => $receipt->entity_code,
        'source_id' => 'dashboard-deduction-b',
        'payroll_receipt_id' => $receipt->id,
        'item_order' => 2,
        'concept_code' => 'D001',
        'description' => 'Caja de ahorro',
        'withholding_amount' => 25,
    ]);
    $secondReceipt = makePayrollReceiptFor($worker, [
        'source_id' => 'receipt-'.$worker->id.'-second',
        'period' => '202612',
        'payment_date' => '2026-11-29',
        'net_total' => 0,
    ]);
    PayrollReceiptItem::query()->create([
        'entity_code' => $secondReceipt->entity_code,
        'source_id' => 'dashboard-deduction-c',
        'payroll_receipt_id' => $secondReceipt->id,
        'item_order' => 1,
        'concept_code' => 'D001',
        'description' => 'Caja de ahorro',
        'withholding_amount' => 10,
    ]);

    $this->actingAs($worker)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('audience', 'worker')
            ->where('workerName', 'Trabajador de prueba')
            ->where('latestReceipt.id', $receipt->id)
            ->where('latestReceipt.net_total', 4250.75)
            ->where('monthlyNet.10.net', 4250.75)
            ->where('deductionsTotal', 85)
            ->where('deductionConcepts.0.concept', 'Caja de ahorro')
            ->where('deductionConcepts.0.amount', 85)
            ->where('deductionConcepts.0.receiptCount', 2));
});

it('shows every deduction concept on the worker dashboard', function (): void {
    $worker = User::factory()->create()->assignRole('trabajador');
    $receipt = makePayrollReceiptFor($worker, [
        'period' => '202611',
        'period_start' => '2026-11-01',
        'period_end' => '2026-11-30',
        'payment_date' => '2026-11-30',
    ]);

    foreach (range(1, 10) as $number) {
        PayrollReceiptItem::query()->create([
            'entity_code' => $receipt->entity_code,
            'source_id' => 'dashboard-deduction-'.$number,
            'payroll_receipt_id' => $receipt->id,
            'item_order' => $number,
            'concept_code' => 'D'.str_pad((string) $number, 3, '0', STR_PAD_LEFT),
            'description' => 'Deducción '.$number,
            'deduction_amount' => $number,
        ]);
    }

    $this->actingAs($worker)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('deductionConcepts', 10)
            ->where('deductionsTotal', 55));
});

it('blocks a worker whose module access has been suspended', function (): void {
    $worker = User::factory()->create();
    $worker->assignRole('trabajador');
    makePayrollReceiptFor($worker);

    $worker->payrollEmployeeLink()->update(['access_enabled' => false]);

    $this->actingAs($worker)
        ->get(route('payroll.receipts.index'))
        ->assertForbidden();
});

it('allows hr to search employees and view any published receipt only with explicit permissions', function (): void {
    $firstWorker = User::factory()->create();
    $firstWorker->assignRole('trabajador');
    $receipt = makePayrollReceiptFor($firstWorker);
    $hr = User::factory()->create();
    $hr->assignRole('rrhh');
    $adminWithoutHrPermission = User::factory()->create();

    $this->actingAs($hr)
        ->get(route('payroll.employees.index', ['search' => 'Trabajador', 'outside' => 1]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('payroll/directory/index')
            ->where('employees.data.0.national_id', $receipt->national_id)
            ->missing('receiptEmployees'));

    $this->actingAs($hr)
        ->get(route('payroll.employees.receipts', $receipt->employee))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('payroll/receipts/index')
            ->where('isHrView', true)
            ->where('receipts.data.0.id', $receipt->id));

    $this->actingAs($adminWithoutHrPermission)
        ->get(route('payroll.receipts.show-any', $receipt))
        ->assertForbidden();
});

it('searches the employee directory by first or last name', function (): void {
    $worker = User::factory()->create();
    $worker->assignRole('trabajador');
    $receipt = makePayrollReceiptFor($worker);
    $receipt->employee->update(['name' => 'María Fernanda Gómez Pérez']);
    $hr = User::factory()->create();
    $hr->assignRole('rrhh');

    $this->actingAs($hr)
        ->get(route('payroll.employees.index', ['search' => 'fernanda', 'outside' => 1]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('employees.data.0.name', 'María Fernanda Gómez Pérez'));

    $this->actingAs($hr)
        ->get(route('payroll.employees.index', ['search' => 'Pérez', 'outside' => 1]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('employees.data.0.name', 'María Fernanda Gómez Pérez'));
});

it('opens HR receipts and AR-C in production with the corresponding permissions', function (): void {
    $employee = makePayrollReceiptFor(User::factory()->create())->employee;
    $outsideChacao = PayrollEmployee::factory()->create(['entity_code' => '0000000002']);
    $operator = User::factory()->create()->givePermissionTo('payroll.employees.view');
    $directory = route('payroll.employees.index');
    $receipts = route('payroll.employees.receipts', $employee, absolute: false);
    $certificate = route('payroll.employees.certificate', $employee, absolute: false);
    $arc = route('payroll.employees.arc', $employee, absolute: false);

    $this->actingAs($operator)->get($directory)->assertInertia(fn (Assert $page) => $page
        ->has('employees.data.0.actions', 0));
    foreach ([$receipts, $certificate, $arc] as $url) {
        $this->get($url)->assertForbidden();
    }

    $operator->givePermissionTo('payroll.receipts.view-any');
    $this->get($directory)->assertInertia(fn (Assert $page) => $page
        ->where('employees.data.0.actions', [['label' => 'Ver recibos', 'href' => $receipts]]));
    $this->get($receipts)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('payroll/receipts/index')->has('receipts.data', 1));

    $operator->givePermissionTo('payroll.certificates.view-any');
    $this->get($arc)->assertForbidden();
    $operator->givePermissionTo('payroll.arc.view-any');
    $actions = [
        ['label' => 'Ver recibos', 'href' => $receipts],
        ['label' => 'Consultar constancia de trabajo', 'href' => $certificate],
        ['label' => 'Ver AR-C', 'href' => $arc],
    ];
    $this->get($directory)->assertInertia(fn (Assert $page) => $page
        ->where('employees.data.0.actions', $actions));
    $this->get(route('payroll.employees.show', $employee))->assertInertia(fn (Assert $page) => $page
        ->where('employee.actions', $actions));
    $this->get($certificate)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('payroll/certificate')->where('isIssued', false)->where('canIssue', false));
    $this->assertDatabaseMissing('payroll_document_issuances', [
        'document_type' => 'certificate',
        'payroll_employee_id' => $employee->id,
    ]);
    $this->get($arc)->assertOk()->assertInertia(fn (Assert $page) => $page->component('payroll/arc/index'));
    $this->get(route('payroll.employees.arc', $outsideChacao))->assertNotFound();

    $this->app->instance('env', 'production');
    $this->get($directory)->assertInertia(fn (Assert $page) => $page
        ->where('employees.data.0.actions', [$actions[0], $actions[2]]));
    $this->get($receipts)->assertOk();
    $this->get($arc)->assertOk();
    $this->get($certificate)->assertNotFound();
    $this->get(route('payroll.employees.arc', $outsideChacao))->assertNotFound();
    $operator->revokePermissionTo('payroll.arc.view-any');
    $this->get($arc)->assertForbidden();
});

it('allows production self-service receipts and AR-C with permissions and an active employee link', function (): void {
    $worker = User::factory()->create()->assignRole('trabajador');
    $receipt = makePayrollReceiptFor($worker);
    $other = User::factory()->create();
    $otherReceipt = makePayrollReceiptFor($other);
    $receipts = route('payroll.receipts.index');
    $arc = route('payroll.arc.own');

    $this->app->instance('env', 'production');

    $this->actingAs($other)->get($receipts)->assertForbidden();
    $this->get($arc)->assertForbidden();
    $other->givePermissionTo('payroll.receipts.view-own', 'payroll.arc.view-own');
    $this->get($receipts)->assertOk();
    $this->get($arc)->assertOk();
    $this->actingAs($worker)->get($receipts)->assertOk();
    $this->get($arc)->assertOk();
    $this->get(route('payroll.receipts.show', $receipt))->assertOk();
    $this->get(route('payroll.receipts.show', $otherReceipt))->assertNotFound();

    $receipt->employee->link()->update(['access_enabled' => false]);
    $this->get($receipts)->assertForbidden();
    $this->get($arc)->assertForbidden();
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('latestReceipt', null)->has('monthlyNet', 0)->has('deductionConcepts', 0));
});

it('separates HR receipt consultation from issuance and audits each consultation once', function (): void {
    $worker = User::factory()->create();
    $receipt = makePayrollReceiptFor($worker);
    $worker->update(['is_active' => false]);
    $receipt->employee->link()->update(['access_enabled' => false]);
    $operator = User::factory()->create()->givePermissionTo('payroll.receipts.view-any');
    $listUrl = route('payroll.employees.receipts', $receipt->employee);

    $this->actingAs($operator)->get($listUrl)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('isHrView', true)
            ->where('canIssue', false)
            ->where('receipts.total', 1));
    $this->get($listUrl.'?year=2026&month=1&page=1')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('receipts.total', 1));
    $this->get($listUrl.'?filtering=1')->assertOk();
    $this->get(route('payroll.receipts.show-any', $receipt))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('isHrView', true)
            ->where('issuancePreview', false)
            ->missing('verificationCode')
            ->where('receipt.id', $receipt->id));

    expect(PayrollDocumentIssuance::count())->toBe(0)
        ->and(DB::table('security_audit_log')->where('event_type', 'payroll_receipt_list_viewed')->count())->toBe(1)
        ->and(DB::table('security_audit_log')->where('event_type', 'payroll_receipt_viewed')->count())->toBe(1);

    $unprivileged = User::factory()->create()->givePermissionTo('payroll.employees.view');
    $this->actingAs($unprivileged)->get(route('payroll.receipts.show-any', $receipt))->assertForbidden();
    $this->post(route('payroll.receipts.issue-any', $receipt), ['reason' => 'Trámite 123'])->assertForbidden();
    expect(PayrollDocumentIssuance::count())->toBe(0);
});

it('requires an approved issue permission and a reason before creating an HR receipt issuance', function (): void {
    $worker = User::factory()->create();
    $receipt = makePayrollReceiptFor($worker);
    $operator = User::factory()->create()->givePermissionTo('payroll.receipts.view-any');
    $issueUrl = route('payroll.receipts.issue-any', $receipt);

    $this->actingAs($operator)->post($issueUrl, ['reason' => 'Trámite 456'])->assertForbidden();
    expect(PayrollDocumentIssuance::count())->toBe(0);

    Permission::firstOrCreate(
        ['name' => 'payroll.receipts.issue-any', 'guard_name' => 'web'],
        ['is_active' => true, 'display_name' => 'Emitir comprobantes'],
    );
    $operator->givePermissionTo('payroll.receipts.issue-any');
    $this->post($issueUrl)->assertSessionHasErrors('reason');
    expect(PayrollDocumentIssuance::count())->toBe(0);

    $response = $this->post($issueUrl, ['reason' => 'Trámite 456']);
    $response->assertRedirect();
    $this->get($response->headers->get('Location'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('issuancePreview', true)
            ->has('verificationQrUrl')
            ->where('canIssue', true));

    $issuance = PayrollDocumentIssuance::sole();
    $audit = DB::table('security_audit_log')->where('event_type', 'payroll_receipt_issued')->sole();
    expect($audit->user_id)->toBe($operator->id)
        ->and(json_decode($audit->metadata, true))->toMatchArray([
            'payroll_employee_id' => $receipt->payroll_employee_id,
            'payroll_receipt_id' => $receipt->id,
            'issuance_id' => $issuance->id,
            'reason' => 'Trámite 456',
        ]);
    expect(DB::table('security_audit_log')->where('event_type', 'payroll_receipt_viewed')->count())->toBe(0);

    Permission::firstOrCreate(
        ['name' => 'system.audit.view', 'guard_name' => 'web'],
        ['is_active' => true, 'display_name' => 'Ver auditoría'],
    );
    $auditViewer = User::factory()->create()->givePermissionTo('system.audit.view');
    $this->actingAs($auditViewer)
        ->get(route('system.audit.index', ['source' => 'security', 'event' => 'payroll_receipt_issued']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('events.data.0.event_label', 'Emisión de comprobante de recibo'));

    $reissueResponse = $this->actingAs($operator)->post($issueUrl, ['reason' => 'Nueva copia']);
    $reissueResponse->assertRedirect();
    $replacement = PayrollDocumentIssuance::query()
        ->where('id', '<>', $issuance->id)
        ->sole();
    expect(PayrollDocumentIssuance::count())->toBe(2)
        ->and(app(PayrollDocumentLifecycle::class)->status($issuance))->toBe('superseded')
        ->and($issuance->events()->sole()->replacement_issuance_id)->toBe($replacement->id);
});

it('grants payroll directory permissions to the seeded super administrator', function (): void {
    $this->seed(DatabaseSeeder::class);
    $admin = User::query()->where('email', 'test@mailinator.com')->firstOrFail();

    expect($admin->can('payroll.employees.view'))->toBeTrue()
        ->and($admin->can('payroll.employees.link-user'))->toBeTrue()
        ->and($admin->can('payroll.receipts.view-any'))->toBeTrue()
        ->and($admin->can('payroll.receipts.issue-any'))->toBeFalse();
});

it('formats numeric payroll periods as Spanish month and year', function (): void {
    $worker = User::factory()->create();
    $worker->assignRole('trabajador');
    makePayrollReceiptFor($worker, ['period' => '202604']);

    $this->actingAs($worker)
        ->get(route('payroll.receipts.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('periods.0.value', '202604')
            ->where('periods.0.label', 'abril de 2026'));
});

it('filters separate payroll runs by month and exposes only the bank account suffix in the preview', function (): void {
    $worker = User::factory()->create()->assignRole('trabajador');
    $receipt = makePayrollReceiptFor($worker, [
        'period' => '202614', 'period_start' => '2026-07-16', 'period_end' => '2026-07-31',
        'payment_date' => '2026-08-01', 'bank_account_masked' => '1234************0087',
    ]);
    makePayrollReceiptFor($worker, [
        'source_id' => 'special', 'period' => '202625', 'period_start' => '2026-07-20', 'period_end' => '2026-07-25',
        'payroll_name' => 'Nómina especial',
    ]);
    $this->actingAs($worker)->get(route('payroll.receipts.index', ['year' => 2026, 'month' => 7]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('receipts.total', 2)->missing('receipts.data.0.bank_account_masked'));
    $this->get(route('payroll.receipts.index', ['year' => 2026, 'month' => 8]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('receipts.total', 0));
    expect(PayrollDocumentIssuance::count())->toBe(0);
    $preview = $this->get(route('payroll.receipts.show', $receipt))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('receipt.period', '202614')
        ->where('receipt.period_label', '16 al 31 de julio de 2026')
        ->where('bankAccountLastFour', '0087')
        ->missing('receipt.bank_account_masked'));
    $issue = PayrollDocumentIssuance::sole();
    expect($issue->snapshot)->toHaveKey('bank_account_last_four', '0087')
        ->not->toHaveKey('bank_account_masked');
    $this->get($preview->inertiaProps('verificationUrl'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('valid', true)->missing('snapshot.bank_account_last_four'));

    $receipt->update(['job_title' => 'Cargo histórico corregido']);
    $this->get(route('payroll.receipts.show', $receipt))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('receipt.job_title', 'Cargo histórico corregido'));
    expect($issue->fresh()->snapshot)->toBe($issue->snapshot);
    $receipt->update(['publication_status' => 'withdrawn']);
    $this->get(route('payroll.receipts.show', $receipt))->assertNotFound();
    expect(PayrollDocumentIssuance::count())->toBe(2);
});

it('prevents linking a payroll employee without a national id', function (): void {
    $hr = User::factory()->create();
    $hr->assignRole('rrhh');
    $hr->givePermissionTo('payroll.links.create');
    $employee = PayrollEmployee::factory()->create(['national_id' => null]);
    $account = User::factory()->create();

    $this->actingAs($hr)
        ->patchJson(route('payroll.employees.link', $employee), [
            'action' => 'link', 'user_id' => $account->id, 'verified_email' => $account->email,
            'reason' => 'Vinculación inicial', 'evidence' => 'Acta institucional',
        ])
        ->assertUnprocessable();

    expect($employee->link()->exists())->toBeFalse();
});
