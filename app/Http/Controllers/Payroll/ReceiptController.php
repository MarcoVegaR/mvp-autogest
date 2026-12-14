<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payroll\IssueEmployeeReceiptRequest;
use App\Http\Requests\Payroll\IssueEmploymentCertificateRequest;
use App\Models\PayrollArcCertificate;
use App\Models\PayrollDocumentIssuance;
use App\Models\PayrollEmployee;
use App\Models\PayrollReceipt;
use App\Services\Payroll\EmployeeAccess;
use App\Services\Payroll\PayrollDocumentLifecycle;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class ReceiptController extends Controller
{
    private const string CERTIFICATE_TEMPLATE = 'certificate-v1';

    private const string CERTIFICATE_ISSUER_UNAVAILABLE = 'La emisión no está disponible. Talento Humano debe confirmar la persona responsable de emitir la constancia.';

    public function index(Request $request): Response
    {
        abort_unless(EmployeeAccess::canViewReceipts($request->user()), 403);

        $employee = $this->authorizedEmployee($request);
        $filters = $request->validate([
            'year' => ['nullable', 'integer', 'min:2026', 'max:2100'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'period' => ['nullable', 'string', 'max:80'],
        ]);
        $publishedReceipts = $this->publishedReceipts($employee, ownReceipts: true);

        return Inertia::render('payroll/receipts/index', [
            'employee' => $this->employeeProps($employee),
            'receipts' => (clone $publishedReceipts)
                ->when($filters['year'] ?? null, fn ($query, $year) => $query->where('fiscal_year', $year))
                ->when($filters['month'] ?? null, fn ($query, $month) => $query->whereMonth(DB::raw('coalesce(period_end, period_start, payment_date)'), $month))
                ->when($filters['period'] ?? null, fn ($query, $period) => $query->where('period', $period))
                ->orderByRaw('CASE WHEN payment_date IS NULL THEN 1 ELSE 0 END')
                ->orderByDesc('payment_date')
                ->orderByDesc('fiscal_year')
                ->orderByDesc('period_end')
                ->orderByDesc('period')
                ->orderBy('payroll_name')
                ->orderByDesc('id')
                ->paginate(20)
                ->through(fn (PayrollReceipt $receipt): PayrollReceipt => $receipt->makeHidden('bank_account_masked')->append('period_label'))
                ->withQueryString(),
            'filters' => $filters,
            'years' => (clone $publishedReceipts)->distinct()->orderByDesc('fiscal_year')->pluck('fiscal_year'),
            'periods' => (clone $publishedReceipts)
                ->where('fiscal_year', $filters['year'] ?? now()->year)
                ->distinct()
                ->orderByDesc('period')
                ->get(['period', 'fiscal_year'])
                ->map(fn (PayrollReceipt $receipt): array => [
                    'value' => $receipt->period,
                    'label' => $this->periodLabel($receipt->period, $receipt->fiscal_year),
                ])->unique('value')->sortBy('label')->values(),
        ]);
    }

    public function show(Request $request, PayrollReceipt $receipt): Response
    {
        abort_unless(EmployeeAccess::canViewReceipts($request->user()), 403);

        $employee = $this->authorizedEmployee($request);

        abort_unless(
            $this->publishedReceipts($employee, ownReceipts: true)->whereKey($receipt->id)->exists(),
            404,
        );

        return $this->receiptPreview($employee, $receipt->id);
    }

    public function employmentCertificate(Request $request): Response
    {
        Gate::authorize('payroll.certificates.view-own');

        $employee = $this->authorizedEmployee($request);

        return $this->certificateResponse($employee, false);
    }

    public function employeeCertificate(Request $request, PayrollEmployee $employee): Response
    {
        $this->authorizeEmployeeDocument($request, $employee, 'payroll.certificates.view-any');
        abort_unless(app()->environment('local', 'testing') || filled(config('payroll-access.approved_certificate_issuer')), 404);
        $this->auditReceiptLookup($request, $employee);

        return $this->certificateResponse($employee, true);
    }

    public function issueEmploymentCertificate(IssueEmploymentCertificateRequest $request): RedirectResponse
    {
        $employee = $this->authorizedEmployee($request);
        if ($issueError = $this->issueCertificate($request, $employee)) {
            return back()->withErrors(['certificate' => $issueError]);
        }

        return to_route('payroll.certificate');
    }

    public function issueEmployeeCertificate(
        IssueEmploymentCertificateRequest $request,
        PayrollEmployee $employee,
    ): RedirectResponse {
        $this->authorizeEmployeeDocument($request, $employee, 'payroll.certificates.view-any');
        if ($issueError = $this->issueCertificate($request, $employee)) {
            return back()->withErrors(['certificate' => $issueError]);
        }

        return to_route('payroll.employees.certificate', $employee);
    }

    public function myArcCertificates(Request $request): Response
    {
        Gate::authorize('payroll.arc.view-own');
        $employee = $this->authorizedEmployee($request);

        return Inertia::render('payroll/arc/index', [
            'employee' => $this->employeeProps($employee),
            'certificates' => $employee->arcCertificates()->available()->orderByDesc('tax_year')->get(),
            'isOwnerView' => true,
        ]);
    }

    public function myArcCertificate(Request $request, PayrollArcCertificate $certificate): Response
    {
        Gate::authorize('payroll.arc.view-own');
        $employee = $this->authorizedEmployee($request);

        abort_unless($certificate->payroll_employee_id === $employee->id, 404);

        return $this->renderArcCertificate($request, $employee, $certificate, false);
    }

    public function arcCertificates(Request $request, PayrollEmployee $employee): Response
    {
        $this->authorizeEmployeeDocument($request, $employee, 'payroll.arc.view-any');
        $this->auditReceiptLookup($request, $employee);

        return Inertia::render('payroll/arc/index', [
            'employee' => $this->employeeProps($employee),
            'certificates' => $employee->arcCertificates()->available()
                ->with('monthlies')
                ->orderByDesc('tax_year')
                ->orderBy('source_document_key')
                ->get(),
        ]);
    }

    public function arcCertificate(Request $request, PayrollEmployee $employee, PayrollArcCertificate $certificate): Response
    {
        $this->authorizeEmployeeDocument($request, $employee, 'payroll.arc.view-any');

        abort_unless($certificate->payroll_employee_id === $employee->id, 404);

        return $this->renderArcCertificate($request, $employee, $certificate, true);
    }

    private function renderArcCertificate(Request $request, PayrollEmployee $employee, PayrollArcCertificate $certificate, bool $isHrView): Response
    {
        $certificate = $employee->arcCertificates()->available()->with('monthlies')->whereKey($certificate->id)->firstOrFail();
        if ($isHrView) {
            $this->auditReceiptLookup($request, $employee);
        }

        $currentSnapshot = [
            'employee_name' => data_get($certificate->source_data, 'beneficiary_name'),
            'national_id' => $certificate->national_id,
            'tax_year' => $certificate->tax_year,
            'data_status' => $certificate->data_status,
            'annual_listed_remuneration' => $certificate->annual_listed_remuneration,
            'annual_income_tax_withheld' => $certificate->annual_income_tax_withheld,
            'annual_source_data' => $certificate->source_data,
            'monthlies' => $certificate->monthlies->map(fn ($monthly): array => [
                'payment_month' => $monthly->payment_month,
                'source_order' => $monthly->source_order,
                'first_payment_date' => $monthly->first_payment_date?->toDateString(),
                'last_payment_date' => $monthly->last_payment_date?->toDateString(),
                'listed_remuneration' => $monthly->listed_remuneration,
                'income_tax_withheld' => $monthly->income_tax_withheld,
                'source_data' => $monthly->source_data,
            ])->all(),
        ];

        return Inertia::render('payroll/arc/show', [
            'employee' => [
                ...$this->employeeProps($employee),
                'name' => $currentSnapshot['employee_name'],
                'national_id' => $currentSnapshot['national_id'],
            ],
            'certificate' => [
                'tax_year' => $currentSnapshot['tax_year'],
                'data_status' => $currentSnapshot['data_status'],
                'annual_listed_remuneration' => $currentSnapshot['annual_listed_remuneration'],
                'annual_income_tax_withheld' => $currentSnapshot['annual_income_tax_withheld'],
                'source_data' => $currentSnapshot['annual_source_data'],
            ],
            'monthlies' => $currentSnapshot['monthlies'],
            'isHrView' => $isHrView,
        ]);
    }

    private function certificateResponse(PayrollEmployee $employee, bool $isHrView): Response
    {
        $issuance = PayrollDocumentIssuance::query()
            ->where('document_type', 'certificate')
            ->where('template_version', self::CERTIFICATE_TEMPLATE)
            ->where('payroll_employee_id', $employee->id)
            ->whereDoesntHave('events', fn ($query) => $query->whereIn('event_type', ['superseded', 'annulled']))
            ->latest('issued_at')
            ->first();
        $eligibility = $this->certificateEligibility($employee, now());
        $snapshot = $issuance?->snapshot;
        $position = $snapshot['positions'][0] ?? $eligibility['position'];
        $certificateEmployee = $snapshot === null
            ? $this->employeeProps($employee, $position === null ? [] : [$position])
            : [
                'id' => $employee->id,
                'name' => $snapshot['employee_name'],
                'national_id' => $snapshot['national_id'],
                'hire_date' => $snapshot['hire_date'],
                'positions' => $this->certificatePositionProps($position),
            ];
        $verification = $issuance === null ? [] : $this->verificationProps($issuance);

        return Inertia::render('payroll/certificate', [
            'employee' => $certificateEmployee,
            'issuedOn' => $snapshot['issued_on'] ?? now()->toDateString(),
            'verificationCode' => $verification['verificationCode'] ?? null,
            'verificationUrl' => $verification['verificationUrl'] ?? null,
            'verificationQrUrl' => $verification['verificationQrUrl'] ?? null,
            'issuerName' => $snapshot['issuer_name'] ?? null,
            'employmentType' => match ($snapshot['employment_status'] ?? $employee->employment_status) {
                'AC' => 'Personal fijo',
                'CT' => 'Personal contratado',
                default => 'Categoría laboral no certificable',
            },
            'isHrView' => $isHrView,
            'isIssued' => $issuance !== null,
            'canIssue' => auth()->user()?->can($isHrView
                ? 'payroll.certificates.issue-any'
                : 'payroll.certificates.issue-own') ?? false,
            'eligibilityIssue' => $eligibility['reason'] ?? ($this->certificateIssuer() === null
                ? self::CERTIFICATE_ISSUER_UNAVAILABLE
                : null),
        ]);
    }

    public function verifyDocument(Request $request, PayrollDocumentIssuance $issuance): HttpResponse
    {
        abort_unless($this->hasValidDocumentSignature($request), 403);

        $snapshot = $issuance->snapshot;
        $calculatedHash = $this->snapshotHash($snapshot);
        $valid = hash_equals($issuance->content_hash, $calculatedHash);
        $status = app(PayrollDocumentLifecycle::class)->status($issuance);
        $period = $valid ? match ($issuance->document_type) {
            'receipt' => $snapshot['period'] ?? null,
            'arc' => isset($snapshot['tax_year']) ? 'Ejercicio fiscal '.$snapshot['tax_year'] : null,
            default => null,
        } : null;
        $comparison = $valid && $status === 'issued' ? match ($issuance->document_type) {
            'certificate' => [
                'holder' => $snapshot['employee_name'] ?? null,
                'jobTitle' => $snapshot['positions'][0]['job_title'] ?? null,
                'unit' => $snapshot['positions'][0]['organizational_unit_name'] ?? null,
                'hireDate' => $snapshot['hire_date'] ?? null,
                'issuer' => $snapshot['issuer_name'] ?? null,
            ],
            'receipt' => [
                'holder' => $snapshot['employee_name'] ?? null,
                'documentNumber' => $snapshot['document_number'] ?? null,
                'netTotal' => isset($snapshot['net_total']) ? (float) $snapshot['net_total'] : null,
            ],
            default => null,
        } : null;

        return Inertia::render('payroll/documents/verify', [
            'valid' => $valid,
            'documentType' => $issuance->document_type,
            'reference' => strtoupper(substr(str_replace('-', '', $issuance->id), 0, 12)),
            'issuedAt' => $issuance->issued_at->toIso8601String(),
            'status' => $status,
            'experimental' => $issuance->document_type !== 'certificate' || $issuance->template_version !== self::CERTIFICATE_TEMPLATE,
            'period' => $period,
            'comparison' => $comparison,
        ])->toResponse($request)->withHeaders([
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    public function verificationQr(Request $request, PayrollDocumentIssuance $issuance): HttpResponse
    {
        abort_unless($this->hasValidDocumentSignature($request), 403);

        $verificationUrl = URL::signedRoute(
            'payroll.documents.verify',
            ['issuance' => $issuance->id],
        );
        $renderer = new ImageRenderer(new RendererStyle(360), new SvgImageBackEnd);
        $svg = (new Writer($renderer))->writeString($verificationUrl);

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    private function issueReceiptDocument(PayrollReceipt $receipt, PayrollEmployee $employee, bool $forceNew = false): PayrollDocumentIssuance
    {
        $snapshot = [
            'employee_name' => $receipt->employee_name,
            'national_id' => $receipt->national_id,
            'payroll_name' => $receipt->payroll_name,
            'fiscal_year' => $receipt->fiscal_year,
            'period' => $receipt->period_label,
            'period_code' => $receipt->period,
            'document_number' => $receipt->document_number,
            'period_start' => $receipt->period_start?->toDateString(),
            'period_end' => $receipt->period_end?->toDateString(),
            'payment_date' => $receipt->payment_date?->toDateString(),
            'job_title' => $receipt->job_title,
            'assigned_unit_name' => $receipt->assigned_unit_name,
            'work_location_name' => $receipt->work_location_name,
            'payroll_group_name' => $receipt->payroll_group_name,
            'work_schedule_name' => $receipt->work_schedule_name,
            'employment_condition_name' => $receipt->employment_condition_name,
            'payment_method' => $receipt->payment_method,
            'bank_account_last_four' => $this->bankAccountLastFour($receipt),
            'assignments_total' => $receipt->assignments_total,
            'deductions_total' => $receipt->deductions_total,
            'withholdings_total' => $receipt->withholdings_total,
            'employer_contributions_total' => $receipt->employer_contributions_total,
            'net_total' => $receipt->net_total,
            'items' => $receipt->items->map(fn ($item) => $item->only([
                'concept_code', 'description', 'concept_type', 'assignment_amount',
                'deduction_amount', 'withholding_amount', 'employer_contribution_amount', 'item_order',
            ]))->all(),
        ];
        $contentHash = $this->snapshotHash($snapshot);
        $latestIssuance = PayrollDocumentIssuance::query()
            ->where('document_type', 'receipt')
            ->where('payroll_employee_id', $employee->id)
            ->where('payroll_receipt_id', $receipt->id)
            ->latest('issued_at')
            ->first();

        if (! $forceNew && $latestIssuance !== null && hash_equals($latestIssuance->content_hash, $contentHash)) {
            return $latestIssuance;
        }

        $issuance = PayrollDocumentIssuance::query()->create([
            'id' => (string) Str::uuid(),
            'document_type' => 'receipt',
            'payroll_employee_id' => $employee->id,
            'payroll_receipt_id' => $receipt->id,
            'issued_by' => auth()->id(),
            'template_version' => 'recibo-v2',
            'snapshot' => $snapshot,
            'content_hash' => $contentHash,
            'issued_at' => now(),
        ]);

        app(PayrollDocumentLifecycle::class)->recordReplacement($issuance);

        return $issuance;
    }

    /**
     * @return array{verificationCode: string, verificationUrl: string, verificationQrUrl: string}
     */
    private function verificationProps(PayrollDocumentIssuance $issuance): array
    {
        return [
            'verificationCode' => strtoupper(substr(str_replace('-', '', $issuance->id), 0, 12)),
            'verificationUrl' => URL::signedRoute(
                'payroll.documents.verify',
                ['issuance' => $issuance->id],
            ),
            'verificationQrUrl' => URL::signedRoute(
                'payroll.documents.verify-qr',
                ['issuance' => $issuance->id],
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private function snapshotHash(array $snapshot): string
    {
        return hash('sha256', json_encode(
            $this->canonicalizeSnapshot($snapshot),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        ));
    }

    private function hasValidDocumentSignature(Request $request): bool
    {
        return $request->hasValidSignature()
            || ($request->query->has('expires') && URL::hasCorrectSignature($request));
    }

    private function canonicalizeSnapshot(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        foreach ($value as $key => $item) {
            $value[$key] = $this->canonicalizeSnapshot($item);
        }

        return $value;
    }

    /**
     * @return array{position: array<string, mixed>|null, reason: string|null}
     */
    private function certificateEligibility(PayrollEmployee $employee, CarbonInterface $issuedAt): array
    {
        if ($employee->employment_status === 'CT') {
            return ['position' => null, 'reason' => 'No se puede comprobar la vigencia contractual de esta ficha. Talento Humano debe revisarla.'];
        }

        if ($employee->employment_status !== 'AC') {
            return ['position' => null, 'reason' => 'La constancia vigente solo está disponible para personal fijo certificable.'];
        }

        if (blank($employee->name) || blank($employee->national_id)) {
            return ['position' => null, 'reason' => 'Falta el nombre o la cédula de la ficha SIGA. Talento Humano debe revisarla.'];
        }

        if ($employee->hire_date === null) {
            return ['position' => null, 'reason' => 'Falta la fecha de ingreso a la Alcaldía en SIGA. Talento Humano debe revisarla.'];
        }

        $primaryPositions = $employee->primaryPositions();
        $position = count($primaryPositions) === 1
            ? $primaryPositions[0]
            : $employee->originalPrimaryPosition();

        if ($position === null) {
            return [
                'position' => null,
                'reason' => count($primaryPositions) > 1
                    ? 'No se pudo confirmar un Cargo original sin empate y con historial completo. Talento Humano debe revisarlo.'
                    : 'No hay un puesto principal certificable. Talento Humano debe revisarlo.',
            ];
        }

        $date = $issuedAt->toDateString();
        if (! filled($position['job_title'] ?? null) || ctype_digit(trim($position['job_title']))
            || ! filled($position['organizational_unit_code'] ?? null)
            || ! filled($position['organizational_unit_name'] ?? null)) {
            return ['position' => null, 'reason' => 'El cargo o la unidad de adscripción no son legibles en SIGA. Talento Humano debe revisarlos.'];
        }

        if (! in_array($position['position_status'] ?? null, ['AC', 'CT'], true)
            || ($position['is_suspended'] ?? null) !== false
            || blank($position['valid_from'] ?? null)
            || $position['valid_from'] > $date
            || (($position['valid_until'] ?? null) !== null && $position['valid_until'] < $date)) {
            return ['position' => null, 'reason' => 'El puesto principal no está vigente y activo a la fecha de emisión. Talento Humano debe revisarlo.'];
        }

        return ['position' => $position, 'reason' => null];
    }

    private function issueCertificate(
        IssueEmploymentCertificateRequest $request,
        PayrollEmployee $employee,
    ): ?string {
        return DB::transaction(function () use ($request, $employee): ?string {
            $employee = PayrollEmployee::query()->lockForUpdate()->findOrFail($employee->id);
            $issuedAt = now();
            $eligibility = $this->certificateEligibility($employee, $issuedAt);

            if ($eligibility['reason'] !== null) {
                return $eligibility['reason'];
            }

            $issuer = $this->certificateIssuer();
            if ($issuer === null) {
                return self::CERTIFICATE_ISSUER_UNAVAILABLE;
            }

            $snapshot = $this->certificateSnapshot($employee, $issuedAt, $eligibility['position'], $issuer);
            $issuance = PayrollDocumentIssuance::query()->create([
                'id' => (string) Str::uuid(),
                'document_type' => 'certificate',
                'payroll_employee_id' => $employee->id,
                'issued_by' => $request->user()->id,
                'template_version' => self::CERTIFICATE_TEMPLATE,
                'snapshot' => $snapshot,
                'content_hash' => $this->snapshotHash($snapshot),
                'issued_at' => $issuedAt,
            ]);
            app(PayrollDocumentLifecycle::class)->recordReplacement($issuance);

            DB::table('security_audit_log')->insert([
                'event_type' => 'payroll_certificate_issued',
                'user_id' => $request->user()->id,
                'ip_address' => $request->ip(),
                'metadata' => json_encode([
                    'payroll_employee_id' => $employee->id,
                    'issuance_id' => $issuance->id,
                    'template_version' => $issuance->template_version,
                ], JSON_THROW_ON_ERROR),
                'occurred_at' => $issuedAt,
            ]);

            return null;
        });
    }

    /**
     * @param  array<string, mixed>  $position
     * @return array<string, mixed>
     */
    private function certificateSnapshot(PayrollEmployee $employee, CarbonInterface $issuedAt, array $position, string $issuer): array
    {
        return [
            'employee_name' => $employee->name,
            'national_id' => $employee->national_id,
            'hire_date' => $employee->hire_date?->toDateString(),
            'employment_status' => $employee->employment_status,
            'positions' => [$position],
            'issued_on' => $issuedAt->toDateString(),
            'issuer_name' => $issuer,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $position
     * @return array<int, array<string, mixed>>
     */
    private function certificatePositionProps(?array $position): array
    {
        if ($position === null) {
            return [];
        }

        return [[
            'id' => $position['position_source_id'],
            'title' => $position['job_title'],
            'unit' => $position['organizational_unit_name'],
            'is_primary' => true,
            'is_active' => true,
        ]];
    }

    /** @return array{name: string, national_id: string}|null */
    private function talentDirector(): ?array
    {
        $employees = PayrollEmployee::query()
            ->where('entity_code', config('siga.entity'))
            ->where('historical_only', false)
            ->where('presence_status', 'observed')
            ->get(['name', 'national_id', 'positions']);
        $today = now()->toDateString();
        $matches = $employees->filter(function (PayrollEmployee $employee) use ($today): bool {
            foreach ($employee->positions ?? [] as $position) {
                $text = Str::upper($position['job_title'] ?? '');
                if (($position['organizational_unit_code'] ?? null) === '0000009970'
                    && ($position['job_code'] ?? null) === '1000002433'
                    && ($position['position_status'] ?? null) === 'AC'
                    && ($position['is_primary'] ?? null) === true
                    && ($position['is_suspended'] ?? null) === false
                    && filled($position['valid_from'] ?? null)
                    && $position['valid_from'] <= $today
                    && (($position['valid_until'] ?? null) === null || $position['valid_until'] >= $today)
                    && preg_match('/^DIRECTOR(?:A)? DE TALENTO HUMANO$/u', $text) === 1) {
                    return true;
                }
            }

            return false;
        })->values();

        if ($matches->count() !== 1) {
            return null;
        }

        $director = $matches->first();

        return ['name' => $director->name, 'national_id' => $director->national_id];
    }

    private function talentDirectorName(): ?string
    {
        return $this->talentDirector()['name'] ?? null;
    }

    private function certificateIssuer(): ?string
    {
        $approvedIssuer = config('payroll-access.approved_certificate_issuer');
        if (blank($approvedIssuer) && ! app()->environment('local', 'testing')) {
            return null;
        }

        $issuer = $this->talentDirectorName();

        return blank($approvedIssuer) || $issuer === $approvedIssuer ? $issuer : null;
    }

    public function employees(Request $request): Response
    {
        abort_unless(app()->environment('local', 'testing'), 404);
        Gate::authorize('payroll.employees.view');

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'receipt_search' => ['nullable', 'string', 'max:120'],
        ]);
        $employeeSearch = PayrollEmployee::query()
            ->where('historical_only', false)
            ->with('link.user:id,name,email')
            ->when($filters['search'] ?? null, fn ($query, string $search) => $query
                ->where(function ($query) use ($search): void {
                    $this->applyEmployeeSearch($query, $search);
                })
            )
            ->orderBy('name');
        $employees = $employeeSearch->paginate(25, ['*'], 'employees_page')
            ->through(fn (PayrollEmployee $employee): array => [
                ...$employee->only(['id', 'name', 'national_id', 'employee_number', 'employment_status']),
                'user' => $employee->link?->user,
                'access_enabled' => $employee->link?->access_enabled ?? false,
            ])->withQueryString();
        $receiptEmployees = collect();

        if (filled($filters['receipt_search'] ?? null)) {
            $search = $filters['receipt_search'];
            $receiptEmployees = PayrollEmployee::query()
                ->whereHas('receipts', fn ($query) => $query->published())
                ->where(function ($query) use ($search): void {
                    $this->applyEmployeeSearch($query, $search);
                })
                ->withCount(['receipts as published_receipts_count' => fn ($query) => $query->published()])
                ->orderBy('name')
                ->limit(20)
                ->get();
        }

        return Inertia::render('payroll/employees/index', [
            'employees' => $employees,
            'filters' => $filters,
            'receiptEmployees' => $receiptEmployees,
            'canViewAnyReceipts' => $request->user()?->can('payroll.receipts.view-any') ?? false,
            'canViewAnyCertificates' => $request->user()?->can('payroll.certificates.view-any') ?? false,
        ]);
    }

    public function employeeReceipts(Request $request, PayrollEmployee $employee): Response
    {
        $this->authorizeEmployeeDocument($request, $employee, 'payroll.receipts.view-any');

        $filters = $request->validate([
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'period' => ['nullable', 'string', 'max:80'],
        ]);
        if (! $request->boolean('filtering') && ! $request->filled('page')) {
            $this->auditPayrollReceiptEvent($request, 'payroll_receipt_list_viewed', $employee);
        }
        $receipts = $this->consultableReceipts($employee);
        $years = (clone $receipts)->distinct()->orderByDesc('fiscal_year')->pluck('fiscal_year');

        return Inertia::render('payroll/receipts/index', [
            'employee' => $this->employeeProps($employee),
            'receipts' => (clone $receipts)
                ->when($filters['year'] ?? null, fn ($query, $year) => $query->where('fiscal_year', $year))
                ->when($filters['month'] ?? null, fn ($query, $month) => $query->whereMonth(DB::raw('coalesce(period_end, period_start, payment_date)'), $month))
                ->when($filters['period'] ?? null, fn ($query, $period) => $query->where('period', $period))
                ->orderByRaw('CASE WHEN payment_date IS NULL THEN 1 ELSE 0 END')
                ->orderByDesc('payment_date')->orderByDesc('fiscal_year')->orderByDesc('period_end')->orderByDesc('period')->orderByDesc('id')->paginate(20)
                ->through(fn (PayrollReceipt $receipt): PayrollReceipt => $receipt->makeHidden('bank_account_masked')->append('period_label'))
                ->withQueryString(),
            'filters' => $filters,
            'years' => $years,
            'periods' => (clone $receipts)->where('fiscal_year', $filters['year'] ?? now()->year)
                ->distinct()->orderByDesc('period')->get(['period', 'fiscal_year'])
                ->map(fn (PayrollReceipt $receipt): array => [
                    'value' => $receipt->period,
                    'label' => $this->periodLabel($receipt->period, $receipt->fiscal_year),
                ])->unique('value')->sortBy('label')->values(),
            'isHrView' => true,
            'canIssue' => app()->environment('local', 'testing') && $request->user()->can('payroll.receipts.issue-any'),
        ]);
    }

    public function showAny(Request $request, PayrollReceipt $receipt): Response
    {
        $employee = $receipt->employee;
        $this->authorizeEmployeeDocument($request, $employee, 'payroll.receipts.view-any');
        $receipt = $this->consultableReceipts($employee)->with('items')->findOrFail($receipt->id);
        $issuance = null;
        if (filled($request->query('issuance'))) {
            abort_unless($receipt->source_status === 3 && $receipt->publication_status === 'published', 404);
            $issuance = PayrollDocumentIssuance::query()
                ->where('id', $request->query('issuance'))
                ->where('document_type', 'receipt')
                ->where('payroll_employee_id', $employee->id)
                ->where('payroll_receipt_id', $receipt->id)
                ->where('issued_by', $request->user()->id)
                ->firstOrFail();
        } else {
            $this->auditPayrollReceiptEvent($request, 'payroll_receipt_viewed', $employee, $receipt);
        }

        return Inertia::render('payroll/receipts/show', [
            'employee' => $this->employeeProps($employee),
            'receipt' => $receipt->makeHidden('bank_account_masked')->append('period_label'),
            'bankAccountLastFour' => $this->bankAccountLastFour($receipt),
            'isHrView' => true,
            'canIssue' => app()->environment('local', 'testing')
                && $request->user()->can('payroll.receipts.issue-any') && $receipt->source_status === 3,
            'issuancePreview' => $issuance !== null,
            ...($issuance ? $this->verificationProps($issuance) : []),
        ]);
    }

    public function issueAny(IssueEmployeeReceiptRequest $request, PayrollReceipt $receipt): RedirectResponse
    {
        abort_unless(app()->environment('local', 'testing'), 404);
        $employee = $receipt->employee;
        $this->authorizeEmployeeDocument($request, $employee, 'payroll.receipts.view-any');
        $issuance = DB::transaction(function () use ($request, $employee, $receipt): PayrollDocumentIssuance {
            $publishedReceipt = $this->publishedReceipts($employee)
                ->with('items')->lockForUpdate()->findOrFail($receipt->id);
            $issuance = $this->issueReceiptDocument($publishedReceipt, $employee, forceNew: true);
            $this->auditPayrollReceiptEvent($request, 'payroll_receipt_issued', $employee, $publishedReceipt, [
                'issuance_id' => $issuance->id,
                'reason' => trim($request->validated('reason')),
            ]);

            return $issuance;
        });

        return to_route('payroll.receipts.show-any', [
            'receipt' => $receipt->id,
            'issuance' => $issuance->id,
        ]);
    }

    private function receiptPreview(PayrollEmployee $employee, int $receiptId, ?Request $hrRequest = null): Response
    {
        return DB::transaction(function () use ($employee, $receiptId, $hrRequest): Response {
            $receipt = $this->publishedReceipts($employee)->lockForUpdate()->findOrFail($receiptId)->load('items');
            if ($hrRequest !== null) {
                $this->auditReceiptLookup($hrRequest, $employee);
            }
            $issuance = $this->issueReceiptDocument($receipt, $employee);

            return Inertia::render('payroll/receipts/show', [
                'employee' => $this->employeeProps($employee),
                'receipt' => $receipt->makeHidden('bank_account_masked')->append('period_label'),
                'bankAccountLastFour' => $this->bankAccountLastFour($receipt),
                'isHrView' => $hrRequest !== null,
                ...$this->verificationProps($issuance),
            ]);
        });
    }

    private function bankAccountLastFour(PayrollReceipt $receipt): ?string
    {
        return preg_match('/^.{4}\*{12}([0-9]{4})$/uD', $receipt->bank_account_masked ?? '', $parts) === 1
            ? $parts[1]
            : null;
    }

    private function authorizeEmployeeDocument(Request $request, ?PayrollEmployee $employee, string $permission): void
    {
        abort_unless($request->user()?->is_active === true, 403);
        Gate::authorize($permission);
        abort_unless($employee?->entity_code === config('siga.entity'), 404);
    }

    private function publishedReceipts(PayrollEmployee $employee, bool $ownReceipts = false): HasMany
    {
        $query = $employee->receipts();
        $query->published();

        if ($ownReceipts && config('payroll-access.my_receipts_excluded_payroll_codes') !== []) {
            $query->whereNotIn(
                'payroll_code',
                config('payroll-access.my_receipts_excluded_payroll_codes', []),
            );
        }

        if ($ownReceipts) {
            $query->whereIn('source_status', config('payroll-access.my_receipts_payroll_statuses', [3]));
        }

        if (config('siga.demo_payroll_codes') !== null) {
            $query->whereIn('payroll_code', config('siga.demo_payroll_codes'));
        }

        return $query;
    }

    private function consultableReceipts(PayrollEmployee $employee): HasMany
    {
        $query = $employee->receipts()
            ->whereIn('publication_status', ['pending', 'published'])
            ->whereIn('source_status', [2, 3])
            ->where('fiscal_year', '>=', 2026);

        if (config('siga.demo_payroll_codes') !== null) {
            $query->whereIn('payroll_code', config('siga.demo_payroll_codes'));
        }

        return $query;
    }

    private function auditReceiptLookup(Request $request, PayrollEmployee $employee): void
    {
        DB::table('security_audit_log')->insert([
            'event_type' => 'payroll_employee_document_viewed',
            'user_id' => $request->user()?->id,
            'ip_address' => $request->ip(),
            'metadata' => json_encode(['payroll_employee_id' => $employee->id], JSON_THROW_ON_ERROR),
            'occurred_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function auditPayrollReceiptEvent(
        Request $request,
        string $eventType,
        PayrollEmployee $employee,
        ?PayrollReceipt $receipt = null,
        array $context = [],
    ): void {
        DB::table('security_audit_log')->insert([
            'event_type' => $eventType,
            'user_id' => $request->user()->id,
            'ip_address' => $request->ip(),
            'metadata' => json_encode([
                'payroll_employee_id' => $employee->id,
                ...($receipt ? ['payroll_receipt_id' => $receipt->id] : []),
                ...$context,
            ], JSON_THROW_ON_ERROR),
            'occurred_at' => now(),
        ]);
    }

    private function applyEmployeeSearch(Builder $query, string $search): void
    {
        $driver = DB::connection()->getDriverName();
        $namePattern = '%'.mb_strtolower($search).'%';
        $idPattern = '%'.preg_replace('/\D+/', '', $search).'%';

        $query->where(function ($query) use ($driver, $namePattern, $idPattern): void {
            if ($driver === 'pgsql') {
                $query->whereRaw('unaccent(LOWER(name)) LIKE unaccent(?)', [$namePattern]);
            } else {
                $query->whereRaw('LOWER(name) LIKE ?', [$namePattern]);
            }

            $query->orWhere('national_id', 'like', $idPattern)
                ->orWhere('employee_number', 'like', $idPattern);
        });
    }

    private function periodLabel(string $period, int $year): string
    {
        if (preg_match('/^(\d{4})(0[1-9]|1[0-2])$/', $period, $matches) === 1) {
            return Carbon::create((int) $matches[1], (int) $matches[2], 1)
                ->locale('es')
                ->translatedFormat('F \d\e Y');
        }

        if (preg_match('/^(0?[1-9]|1[0-2])$/', $period, $matches) === 1) {
            return Carbon::create($year, (int) $matches[1], 1)
                ->locale('es')
                ->translatedFormat('F \d\e Y');
        }

        if (preg_match('~^(\d{4})[-/](0[1-9]|1[0-2])$~', $period, $matches) === 1) {
            return Carbon::create((int) $matches[1], (int) $matches[2], 1)
                ->locale('es')
                ->translatedFormat('F \d\e Y');
        }

        return 'Período no disponible';
    }

    /**
     * @return array<string, mixed>
     */
    private function employeeProps(PayrollEmployee $employee, ?array $positions = null): array
    {
        return [
            ...$employee->only(['id', 'national_id', 'name', 'employee_number', 'employment_status']),
            'positions' => array_map(fn (array $position): array => [
                'id' => $position['position_source_id'],
                'title' => $position['job_title'] ?? $position['position_code'],
                'unit' => $position['organizational_unit_name'] ?? null,
                'is_primary' => $position['is_primary'],
                'is_active' => true,
            ], $positions ?? $employee->positions ?? []),
            'hire_date' => $employee->hire_date?->toDateString(),
        ];
    }

    private function authorizedEmployee(Request $request): PayrollEmployee
    {
        abort_unless($request->user()?->is_active, 403);

        $employee = $request->user()->payrollEmployeeLink()
            ->where('access_enabled', true)
            ->whereHas('employee', fn ($query) => $query
                ->where('entity_code', config('siga.entity'))
                ->where('historical_only', false))
            ->first()?->employee;

        abort_unless($employee !== null, 403);

        return $employee;
    }
}
