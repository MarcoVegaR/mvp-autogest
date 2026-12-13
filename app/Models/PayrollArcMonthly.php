<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'payroll_arc_certificate_id',
    'payment_month',
    'source_order',
    'first_payment_date',
    'last_payment_date',
    'listed_remuneration',
    'income_tax_withheld',
    'source_data',
])]
class PayrollArcMonthly extends Model
{
    protected function casts(): array
    {
        return [
            'payment_month' => 'integer',
            'source_order' => 'integer',
            'first_payment_date' => 'date',
            'last_payment_date' => 'date',
            'source_data' => 'array',
        ];
    }

    public function certificate(): BelongsTo
    {
        return $this->belongsTo(PayrollArcCertificate::class, 'payroll_arc_certificate_id');
    }
}
