<?php

namespace App\Models;

use Database\Factories\PayrollHistoricalAdmissionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'payroll_employee_id',
    'fiscal_year',
    'reason',
    'authorized_by',
    'executed_by',
    'authorized_at',
    'executed_at',
])]
class PayrollHistoricalAdmission extends Model
{
    /** @use HasFactory<PayrollHistoricalAdmissionFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'fiscal_year' => 'integer',
            'authorized_at' => 'immutable_datetime',
            'executed_at' => 'immutable_datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(PayrollEmployee::class, 'payroll_employee_id');
    }
}
