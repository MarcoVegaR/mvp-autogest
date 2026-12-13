<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

#[Fillable([
    'id',
    'document_type',
    'payroll_employee_id',
    'payroll_receipt_id',
    'payroll_arc_certificate_id',
    'issued_by',
    'template_version',
    'snapshot',
    'content_hash',
    'issued_at',
])]
class PayrollDocumentIssuance extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected static function booted(): void
    {
        static::updating(function (self $issuance): void {
            if ($issuance->isDirty($issuance->getFillable())) {
                throw new LogicException('Los datos de una emisión de nómina son inmutables.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
            'issued_at' => 'immutable_datetime',
        ];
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

    public function events(): HasMany
    {
        return $this->hasMany(PayrollDocumentIssuanceEvent::class, 'payroll_document_issuance_id');
    }
}
