<?php

namespace App\Models;

use Database\Factories\PayrollChangeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'sync_run_id',
    'payroll_employee_id',
    'payroll_receipt_id',
    'payroll_arc_certificate_id',
    'kind',
    'code',
    'event_key',
    'subject_key',
    'resolved_at',
    'source_reference',
    'before_values',
    'after_values',
    'effective_on',
    'detected_at',
])]
class PayrollChange extends Model
{
    /** @use HasFactory<PayrollChangeFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'source_reference' => 'array',
            'before_values' => 'array',
            'after_values' => 'array',
            'effective_on' => 'immutable_date',
            'detected_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
        ];
    }

    public function syncRun(): BelongsTo
    {
        return $this->belongsTo(PayrollSyncRun::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(PayrollEmployee::class, 'payroll_employee_id');
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(PayrollReceipt::class, 'payroll_receipt_id');
    }

    public function arcCertificate(): BelongsTo
    {
        return $this->belongsTo(PayrollArcCertificate::class, 'payroll_arc_certificate_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(PayrollChangeReview::class);
    }
}
