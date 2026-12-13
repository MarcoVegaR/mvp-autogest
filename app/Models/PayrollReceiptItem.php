<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'entity_code',
    'source_id',
    'payroll_receipt_id',
    'item_order',
    'concept_code',
    'description',
    'concept_type',
    'assignment_amount',
    'deduction_amount',
    'withholding_amount',
    'employer_contribution_amount',
])]
class PayrollReceiptItem extends Model
{
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(PayrollReceipt::class, 'payroll_receipt_id');
    }
}
