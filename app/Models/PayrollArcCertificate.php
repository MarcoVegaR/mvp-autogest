<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'entity_code',
    'payroll_employee_id',
    'sync_run_id',
    'source_person_id',
    'source_document_key',
    'national_id',
    'tax_year',
    'data_status',
    'annual_listed_remuneration',
    'annual_income_tax_withheld',
    'source_data',
    'held',
])]
class PayrollArcCertificate extends Model
{
    protected function casts(): array
    {
        return [
            'annual_listed_remuneration' => 'decimal:2',
            'annual_income_tax_withheld' => 'decimal:2',
            'source_data' => 'array',
            'tax_year' => 'integer',
            'held' => 'boolean',
        ];
    }

    #[Scope]
    protected function available(Builder $query): void
    {
        $query->where('held', false);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(PayrollEmployee::class, 'payroll_employee_id');
    }

    public function monthlies(): HasMany
    {
        return $this->hasMany(PayrollArcMonthly::class)->orderBy('source_order');
    }

    public function syncRun(): BelongsTo
    {
        return $this->belongsTo(PayrollSyncRun::class);
    }
}
