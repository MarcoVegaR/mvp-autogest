<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

#[Fillable([
    'entity_code',
    'source_id',
    'source_payroll_id',
    'payroll_employee_id',
    'sync_run_id',
    'source_person_id',
    'national_id',
    'position_code',
    'fiscal_year',
    'payroll_code',
    'payroll_name',
    'period',
    'period_start',
    'period_end',
    'document_number',
    'payment_date',
    'source_status',
    'item_count',
    'assignments_total',
    'deductions_total',
    'withholdings_total',
    'employer_contributions_total',
    'net_total',
    'employee_name',
    'job_code',
    'job_title',
    'assigned_unit_name',
    'work_location_name',
    'work_schedule_name',
    'employment_condition_name',
    'payroll_group_code',
    'payroll_group_name',
    'payment_method_code',
    'payment_method',
    'bank_account_masked',
    'publication_status',
])]
class PayrollReceipt extends Model
{
    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'payment_date' => 'date',
            'fiscal_year' => 'integer',
            'source_status' => 'integer',
            'item_count' => 'integer',
        ];
    }

    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('publication_status', 'published')
            ->where('source_status', 3)
            ->where('fiscal_year', '>=', 2026)
            ->whereNotNull('payroll_employee_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(PayrollEmployee::class, 'payroll_employee_id');
    }

    public function syncRun(): BelongsTo
    {
        return $this->belongsTo(PayrollSyncRun::class);
    }

    public function getPeriodLabelAttribute(): string
    {
        if ($this->period_start !== null && $this->period_end !== null) {
            $start = $this->period_start->locale('es');
            $end = $this->period_end->locale('es');

            return $start->translatedFormat($start->isSameMonth($end) ? 'j' : 'j \d\e F \d\e Y')
                .' al '.$end->translatedFormat('j \d\e F \d\e Y');
        }

        $period = (string) $this->period;
        $year = (int) $this->fiscal_year;

        if (preg_match('/^(\d{4})(0[1-9]|1[0-2])$/', $period, $matches) === 1
            || preg_match('~^(\d{4})[-/](0[1-9]|1[0-2])$~', $period, $matches) === 1) {
            $year = (int) $matches[1];
            $month = (int) $matches[2];
        } elseif (preg_match('/^(0?[1-9]|1[0-2])$/', $period, $matches) === 1) {
            $month = (int) $matches[1];
        } else {
            return 'Período no disponible';
        }

        return Carbon::create($year, $month, 1)->locale('es')->translatedFormat('F \d\e Y');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PayrollReceiptItem::class)->orderBy('item_order');
    }

    public function documentIssuances(): HasMany
    {
        return $this->hasMany(PayrollDocumentIssuance::class);
    }
}
