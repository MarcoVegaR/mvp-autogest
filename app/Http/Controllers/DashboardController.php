<?php

namespace App\Http\Controllers;

use App\Models\PayrollReceipt;
use App\Models\PayrollReceiptItem;
use App\Services\Payroll\EmployeeAccess;
use App\Services\Payroll\HumanResourcesDashboard;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, HumanResourcesDashboard $humanResourcesDashboard): Response
    {
        $user = $request->user();

        if ($user->hasRole('trabajador')) {
            $employee = $user->payrollEmployeeLink()
                ->where('access_enabled', true)
                ->whereHas('employee', fn ($query) => $query
                    ->where('entity_code', config('siga.entity'))
                    ->where('historical_only', false))
                ->first()?->employee;

            $payrollEmployee = $employee !== null && $user->is_active
                && EmployeeAccess::canAccessPilotDocuments($user) && $user->can('payroll.receipts.view-own')
                ? $employee
                : null;
            $periodStart = now()->startOfMonth()->subMonths(11)->toDateString();
            $periodEnd = now()->toDateString();
            $deductions = $payrollEmployee === null
                ? ['total' => 0.0, 'concepts' => []]
                : $this->deductionSummary($payrollEmployee->id, $periodStart, $periodEnd);
            $latestReceipt = $payrollEmployee?->receipts()
                ->published()
                ->whereIn('source_status', config('payroll-access.my_receipts_payroll_statuses', [3]))
                ->whereNotIn('payroll_code', config('payroll-access.my_receipts_excluded_payroll_codes', []))
                ->whereNotNull('payment_date')
                ->when(config('siga.demo_payroll_codes') !== null, fn ($query) => $query->whereIn('payroll_code', config('siga.demo_payroll_codes')))
                ->orderByDesc('payment_date')
                ->orderByDesc('id')
                ->first(['id', 'payroll_name', 'net_total', 'payment_date', 'period', 'fiscal_year']);

            return Inertia::render('dashboard', [
                'audience' => 'worker',
                'workerName' => $employee?->name ?? $user->name,
                'employee' => $employee === null ? null : [
                    'name' => $employee->name,
                    'national_id' => $employee->national_id,
                    'hire_date' => $employee->hire_date?->toDateString(),
                    'employment_status' => $employee->employment_status,
                    'positions' => $employee->positions ?? [],
                ],
                'monthlyNet' => $payrollEmployee === null ? [] : $this->monthlyNet($payrollEmployee->id),
                'deductionsTotal' => $deductions['total'],
                'deductionConcepts' => $deductions['concepts'],
                'latestReceipt' => $latestReceipt === null ? null : [
                    'id' => $latestReceipt->id,
                    'payroll_name' => $latestReceipt->payroll_name,
                    'net_total' => $latestReceipt->net_total,
                    'payment_date' => $latestReceipt->payment_date?->toDateString(),
                    'period_label' => $latestReceipt->period_label,
                    'fiscal_year' => $latestReceipt->fiscal_year,
                ],
            ]);
        }

        if (! $user->hasRole('super-admin') && $user->can('payroll.employees.view')) {
            $canViewPayroll = $user->is_active && EmployeeAccess::canAccessPilotDocuments($user)
                && $user->can('payroll.receipts.view-any');
            $view = $request->query('view') === 'payroll' && $canViewPayroll ? 'payroll' : 'people';
            $month = $request->validate([
                'month' => ['nullable', 'date_format:Y-m'],
            ])['month'] ?? null;

            return Inertia::render('dashboard', [
                'audience' => 'human-resources',
                'humanResourcesView' => $view,
                'canViewPayroll' => $canViewPayroll,
                ...($view === 'people' ? [
                    'peopleDashboard' => fn (): array => $humanResourcesDashboard->people(config('siga.entity')),
                ] : []),
                ...($view === 'payroll' && $canViewPayroll ? [
                    'payrollMonths' => fn (): array => $humanResourcesDashboard->payrollMonths(config('siga.entity')),
                ] : []),
                'payrollDashboard' => fn (): ?array => $view === 'payroll' && $canViewPayroll
                    ? $humanResourcesDashboard->payroll(config('siga.entity'), $month)
                    : null,
            ]);
        }

        return Inertia::render('dashboard', ['audience' => 'administrator']);
    }

    /**
     * @return list<array{month: string, net: float}>
     */
    private function monthlyNet(int $employeeId): array
    {
        $start = now()->startOfMonth()->subMonths(11);
        $receipts = PayrollReceipt::query()
            ->published()
            ->whereIn('source_status', config('payroll-access.my_receipts_payroll_statuses', [3]))
            ->where('payroll_employee_id', $employeeId)
            ->whereNotIn('payroll_code', config('payroll-access.my_receipts_excluded_payroll_codes', []))
            ->when(config('siga.demo_payroll_codes') !== null, fn ($query) => $query->whereIn('payroll_code', config('siga.demo_payroll_codes')))
            ->whereBetween('payment_date', [$start->toDateString(), now()->toDateString()])
            ->get(['payment_date', 'net_total'])
            ->groupBy(fn (PayrollReceipt $receipt): string => $receipt->payment_date->format('Y-m'));

        return collect(range(0, 11))->map(function (int $offset) use ($start, $receipts): array {
            $month = $start->copy()->addMonths($offset);

            return [
                'month' => $month->locale('es')->translatedFormat('M y'),
                'net' => (float) $receipts->get($month->format('Y-m'), collect())->sum('net_total'),
            ];
        })->all();
    }

    /**
     * @return array{total: float, concepts: list<array{concept: string, amount: float, receiptCount: int}>}
     */
    private function deductionSummary(int $employeeId, string $periodStart, string $periodEnd): array
    {
        $amounts = PayrollReceiptItem::query()
            ->whereHas('receipt', fn ($query) => $query
                ->published()
                ->whereIn('source_status', config('payroll-access.my_receipts_payroll_statuses', [3]))
                ->where('payroll_employee_id', $employeeId)
                ->whereNotIn('payroll_code', config('payroll-access.my_receipts_excluded_payroll_codes', []))
                ->when(config('siga.demo_payroll_codes') !== null, fn ($query) => $query->whereIn('payroll_code', config('siga.demo_payroll_codes')))
                ->whereBetween('payment_date', [$periodStart, $periodEnd]))
            ->where(function ($query): void {
                $query->where('deduction_amount', '>', 0)
                    ->orWhere('withholding_amount', '>', 0);
            })
            ->get(['concept_code', 'description', 'deduction_amount', 'withholding_amount', 'payroll_receipt_id'])
            ->groupBy(fn (PayrollReceiptItem $item): string => preg_replace(
                '/[^\p{L}\p{N}]/u',
                '',
                mb_strtoupper($item->description ?: $item->concept_code ?: 'Concepto sin descripción'),
            ) ?? '')
            ->map(fn ($items): array => [
                'concept' => $items->pluck('description')->filter()->sort()->first()
                    ?: ($items->first()->concept_code ?: 'Concepto sin descripción'),
                'amount' => (float) $items->sum(fn (PayrollReceiptItem $item): float => (float) $item->deduction_amount + (float) $item->withholding_amount),
                'receiptCount' => $items->pluck('payroll_receipt_id')->unique()->count(),
            ])
            ->sortByDesc('amount')
            ->values();

        return [
            'total' => (float) $amounts->sum('amount'),
            'concepts' => $amounts->values()->all(),
        ];
    }
}
