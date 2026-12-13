<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class PayrollDocumentIssuanceEvent extends Model
{
    protected $fillable = [
        'payroll_document_issuance_id',
        'event_type',
        'replacement_issuance_id',
        'actor_user_id',
        'reason',
        'evidence_reference',
        'source_event_reference',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return ['occurred_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('El historial de emisiones es inmutable.');
        });

        static::deleting(function (): never {
            throw new LogicException('El historial de emisiones es inmutable.');
        });
    }

    public function issuance(): BelongsTo
    {
        return $this->belongsTo(PayrollDocumentIssuance::class, 'payroll_document_issuance_id');
    }

    public function replacementIssuance(): BelongsTo
    {
        return $this->belongsTo(PayrollDocumentIssuance::class, 'replacement_issuance_id');
    }
}
